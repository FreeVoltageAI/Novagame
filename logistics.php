<?php
// logistics.php - Katlanarak Artan Ayrı Hammadde Depoları ve Otomatik Konvoy Ekranı
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/core/LogisticsEngine.php';

$logisticsEngine = new LogisticsEngine($pdo, $economyEngine, $fleetEngine, $techShipEngine);
$logisticsEngine->tickUserLogistics((int)$userId);
$planet = $economyEngine->syncPlanetResources((int)$planetId) ?? $planet;

$msg     = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');

    if ($act === 'build_or_upgrade') {
        $stmtChk = $pdo->prepare("SELECT id, building_level FROM planet_logistics WHERE planet_id = ? AND user_id = ?");
        $stmtChk->execute([$planetId, $userId]);
        $row = $stmtChk->fetch();

        $nextLv = $row ? ((int)$row['building_level'] + 1) : 1;
        $cM = $nextLv * 5000;
        $cC = $nextLv * 3000;
        $cS = $nextLv * 2000;

        if ((float)$planet['metal'] < $cM || (float)$planet['carbon'] < $cC || (float)$planet['silicon'] < $cS) {
            $msg     = "Sv.{$nextLv} için kaynak yetersiz (" . number_format($cM) . " M, " . number_format($cC) . " K, " . number_format($cS) . " S).";
            $msgType = 'error';
        } else {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE planets SET metal = metal - ?, carbon = carbon - ?, silicon = silicon - ? WHERE id = ?")
                ->execute([$cM, $cC, $cS, $planetId]);

            if ($row) {
                $pdo->prepare("UPDATE planet_logistics SET building_level = ?, updated_at = ? WHERE id = ?")
                    ->execute([$nextLv, time(), (int)$row['id']]);
            } else {
                $pdo->prepare("
                    INSERT INTO planet_logistics (planet_id, user_id, building_level, is_auto_enabled, auto_pull_enabled, updated_at)
                    VALUES (?, ?, 1, 1, 1, ?)
                ")->execute([$planetId, $userId, time()]);
            }
            $pdo->commit();

            $logisticsEngine->tickUserLogistics((int)$userId);
            $planet  = $economyEngine->syncPlanetResources((int)$planetId) ?? $planet;
            $msg     = "Lojistik Merkezi Sv.{$nextLv} kuruldu (Her hammadde deposu: " . number_format($logisticsEngine->getResourceCapacity($nextLv)) . ").";
            $msgType = 'success';
        }
    } elseif ($act === 'save_settings') {
        $targetPid  = (int)($_POST['target_planet_id'] ?? 0);
        $autoActive = isset($_POST['is_auto_enabled']) ? 1 : 0;
        $autoPull   = isset($_POST['auto_pull_enabled']) ? 1 : 0;
        $setHub     = isset($_POST['set_as_main_hub']) ? 1 : 0;

        if ($setHub === 1) {
            $pdo->prepare("UPDATE planet_logistics SET is_main_hub = 0 WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("UPDATE planet_logistics SET is_main_hub = 1, suboptimal_efficiency = 0, efficiency_note = '' WHERE planet_id = ? AND user_id = ?")
                ->execute([$planetId, $userId]);
        } else {
            $pdo->prepare("UPDATE planet_logistics SET is_main_hub = 0 WHERE planet_id = ? AND user_id = ?")
                ->execute([$planetId, $userId]);
        }

        $validTarget = ($targetPid > 0 && $targetPid !== (int)$planetId) ? $targetPid : null;

        $pdo->prepare("
            UPDATE planet_logistics
            SET target_planet_id = ?, is_auto_enabled = ?, auto_pull_enabled = ?, updated_at = ?
            WHERE planet_id = ? AND user_id = ?
        ")->execute([$validTarget, $autoActive, $autoPull, time(), $planetId, $userId]);

        $logisticsEngine->tickUserLogistics((int)$userId);
        $planet  = $economyEngine->syncPlanetResources((int)$planetId) ?? $planet;
        $msg     = "Rota ayarları kaydedildi.";
        $msgType = 'success';
    }
}

$stmtLog = $pdo->prepare("SELECT * FROM planet_logistics WHERE planet_id = ? AND user_id = ?");
$stmtLog->execute([$planetId, $userId]);
$curLog = $stmtLog->fetch() ?: null;

$stmtCols = $pdo->prepare("
    SELECT p.id, p.planet_name, p.galaxy, p.system, p.position,
           COALESCE(pl.building_level, 0) AS logistics_level,
           COALESCE(pl.is_main_hub, 0) AS is_main_hub
    FROM planets p
    LEFT JOIN planet_logistics pl ON pl.planet_id = p.id
    WHERE p.user_id = ?
    ORDER BY p.id ASC
");
$stmtCols->execute([$userId]);
$colonies = $stmtCols->fetchAll();

$cargoShips    = $logisticsEngine->getAvailableCargoShips((int)$userId, (int)$planetId);
$totalCargoCap = 0;
foreach ($cargoShips as $cs) {
    $totalCargoCap += $cs['qty'] * $cs['unit_cap'];
}

$stmtAct = $pdo->prepare("
    SELECT lm.*, po.planet_name AS origin_name, pt.planet_name AS target_name
    FROM logistics_missions lm
    LEFT JOIN planets po ON po.id = lm.origin_planet_id
    LEFT JOIN planets pt ON pt.id = lm.target_planet_id
    WHERE lm.user_id = ?
    ORDER BY lm.arrival_time ASC
");
$stmtAct->execute([$userId]);
$activeMissions = $stmtAct->fetchAll();

$stmtLogs = $pdo->prepare("
    SELECT ll.*, po.planet_name AS origin_name, pt.planet_name AS target_name
    FROM logistics_logs ll
    LEFT JOIN planets po ON po.id = ll.origin_planet_id
    LEFT JOIN planets pt ON pt.id = ll.target_planet_id
    WHERE ll.user_id = ?
      AND ll.action_type NOT IN ('overflow_sync', 'dispatch_error')
      AND (
          ll.action_type != 'auto_pull'
          OR (ll.metal + ll.carbon + ll.silicon + ll.helium3) >= 250
      )
    ORDER BY ll.id DESC
    LIMIT 10
");
$stmtLogs->execute([$userId]);
$logs = $stmtLogs->fetchAll();

$typeLabels = [
    'overflow_sync' => 'Tampon Depoya aktarıldı',
    'dispatched'    => 'Giden Konvoy',
    'delivered'     => 'Teslim Edildi',
    'auto_pull'     => 'Gezegen Deposuna aktarıldı',
    'planet_in'     => 'Gezegen Deposuna aktarıldı',
    'returned'      => 'Dönen Konvoy',
];

$curLv     = (int)($curLog['building_level'] ?? 0);
$isHub     = ((int)($curLog['is_main_hub'] ?? 0) === 1);
$resCap    = $logisticsEngine->getResourceCapacity($curLv);
$totalCap  = $logisticsEngine->getTotalCapacity($curLv);
$now       = time();

$depots = [
    ['label' => 'Metal Deposu',    'stored' => (int)($curLog['stored_metal'] ?? 0),   'color' => '#38bdf8'],
    ['label' => 'Karbon Deposu',   'stored' => (int)($curLog['stored_carbon'] ?? 0),  'color' => '#a78bfa'],
    ['label' => 'Silisyum Deposu', 'stored' => (int)($curLog['stored_silicon'] ?? 0), 'color' => '#34d399'],
    ['label' => 'Helyum-3 Deposu', 'stored' => (int)($curLog['stored_helium3'] ?? 0), 'color' => '#fbbf24'],
];

$totalStored = array_sum(array_column($depots, 'stored'));
?>

<style>
    .log-grid { display: grid; grid-template-columns: 1.35fr 1fr; gap: 16px; margin-bottom: 18px; }
    @media (max-width: 960px) { .log-grid { grid-template-columns: 1fr; } }
    .log-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 15px; margin-bottom: 16px; }
    .log-card h3 { margin: 0 0 12px 0; font-size: 15px; color: #f1f5f9; border-bottom: 1px solid #1e293b; padding-bottom: 8px; }
    .depot-list { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
    @media (max-width: 640px) { .depot-list { grid-template-columns: 1fr; } }
    .depot-item { background: #090d16; border: 1px solid #1e293b; border-radius: 7px; padding: 10px 12px; }
    .depot-head { display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 6px; }
    .depot-head strong { color: #f8fafc; }
    .depot-head span { color: #94a3b8; font-size: 11px; }
    .depot-bar-bg { width: 100%; height: 11px; background: #111827; border: 1px solid #1e293b; border-radius: 999px; overflow: hidden; }
    .depot-bar-fill { height: 100%; transition: width 0.25s ease; }
    .depot-foot { display: flex; justify-content: space-between; font-size: 11px; color: #cbd5e1; margin-top: 5px; }
    .log-select { width: 100%; background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 8px 10px; border-radius: 6px; font-size: 12.5px; margin-bottom: 12px; }
    .btn-log { background: #2563eb; color: #fff; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 700; font-size: 12.5px; cursor: pointer; }
    .btn-log:hover { background: #3b82f6; }
    .log-table { width: 100%; border-collapse: collapse; font-size: 12px; }
    .log-table th { background: #090d16; color: #94a3b8; text-align: left; padding: 8px 10px; border-bottom: 1px solid #1e293b; font-size: 10.5px; text-transform: uppercase; }
    .log-table td { padding: 8px 10px; border-bottom: 1px solid #1e293b; }
</style>

<?php if ($msg !== ''): ?>
    <div class="alert <?php echo $msgType; ?>">
        <?php echo ($msgType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($msg); ?>
    </div>
<?php endif; ?>

<?php if ($curLog && !$isHub && (int)($curLog['suboptimal_efficiency'] ?? 0) === 1 && !empty($curLog['efficiency_note'])): ?>
    <div class="alert error">
        ⚠️ <?php echo htmlspecialchars($curLog['efficiency_note']); ?>
    </div>
<?php endif; ?>

<div class="log-grid">
    <div class="log-card">
        <h3>🏭 Ayrı Hammadde Depoları (<?php echo htmlspecialchars($planet['planet_name']); ?>)</h3>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; gap:8px; flex-wrap:wrap;">
            <span style="font-size:12.5px;">
                Seviye: <strong>Sv.<?php echo $curLv; ?></strong>
                • Depo Başına: <strong><?php echo number_format($resCap); ?></strong>
                • Toplam: <strong><?php echo number_format($totalStored); ?> / <?php echo number_format($totalCap); ?></strong>
                <?php echo $isHub ? '• ⭐ Ana Merkez' : ''; ?>
            </span>
            <form method="POST" style="margin:0;">
                <input type="hidden" name="action" value="build_or_upgrade">
                <button type="submit" class="btn-log">
                    <?php echo $curLv === 0 ? '🔨 Kur (Sv.1)' : '⬆️ Sv.' . ($curLv + 1) . ' Yükselt'; ?>
                </button>
            </form>
        </div>

        <?php if ($curLv > 0): ?>
            <div class="depot-list">
                <?php foreach ($depots as $d): ?>
                    <?php
                        $pct = $resCap > 0 ? min(100, round(($d['stored'] / $resCap) * 100, 1)) : 0;
                        $isFull = ($resCap > 0 && $d['stored'] >= $resCap);
                    ?>
                    <div class="depot-item">
                        <div class="depot-head">
                            <strong><?php echo htmlspecialchars($d['label']); ?></strong>
                            <span><?php echo $isFull ? '🔴 Dolu (Sevk Hazır)' : '%' . $pct; ?></span>
                        </div>
                        <div class="depot-bar-bg">
                            <div class="depot-bar-fill" style="width: <?php echo $pct; ?>%; background: <?php echo $d['color']; ?>;"></div>
                        </div>
                        <div class="depot-foot">
                            <span><?php echo number_format($d['stored']); ?></span>
                            <span>/ <?php echo number_format($resCap); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p style="color:#94a3b8;font-size:12px;margin:0;">
                Bu gezegende henüz Lojistik Merkezi kurulmamış. Sv.1 kurulduğunda her hammadde için 30.000 kapasiteli ayrı depo açılır ve her seviyede katlanarak artar.
            </p>
        <?php endif; ?>
    </div>

    <div class="log-card">
        <h3>🧭 Hedef Rota ve Otomasyon</h3>
        <?php if ($curLv > 0): ?>
            <form method="POST">
                <input type="hidden" name="action" value="save_settings">
                <select name="target_planet_id" class="log-select">
                    <option value="0">-- Hedef Koloni Seçin --</option>
                    <?php foreach ($colonies as $c): ?>
                        <?php if ((int)$c['id'] === (int)$planetId) continue; ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo ((int)($curLog['target_planet_id'] ?? 0) === (int)$c['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['planet_name']); ?> [<?php echo (int)$c['galaxy']; ?>:<?php echo (int)$c['system']; ?>]
                        </option>
                    <?php endforeach; ?>
                </select>

                <label style="display:flex;align-items:center;gap:7px;font-size:12px;margin-bottom:8px;">
                    <input type="checkbox" name="is_auto_enabled" value="1" <?php echo ((int)($curLog['is_auto_enabled'] ?? 1) === 1) ? 'checked' : ''; ?>>
                    Deposu dolan hammaddeyi otomatik sevk et
                </label>
                <label style="display:flex;align-items:center;gap:7px;font-size:12px;margin-bottom:8px;">
                    <input type="checkbox" name="auto_pull_enabled" value="1" <?php echo ((int)($curLog['auto_pull_enabled'] ?? 1) === 1) ? 'checked' : ''; ?>>
                    Ana depoda yer açılınca otomatik çek
                </label>
                <label style="display:flex;align-items:center;gap:7px;font-size:12px;margin-bottom:14px;">
                    <input type="checkbox" name="set_as_main_hub" value="1" <?php echo $isHub ? 'checked' : ''; ?>>
                    Bu gezegeni Ana Merkez yap
                </label>

                <button type="submit" class="btn-log" style="width:100%;">💾 Kaydet</button>
            </form>
        <?php else: ?>
            <p style="color:#94a3b8;font-size:12px;margin:0;">Rota ayarlamak için önce Lojistik Merkezi kurun.</p>
        <?php endif; ?>
    </div>
</div>

<div class="log-card">
    <h3>🚀 Hazır Kargo Gemileri (Toplam Kapasite: <?php echo number_format($totalCargoCap); ?>)</h3>
    <?php if (empty($cargoShips)): ?>
        <span style="color:#94a3b8;font-size:12px;">Bu gezegende hazır kargo gemisi yok.</span>
    <?php else: ?>
        <?php foreach ($cargoShips as $cs): ?>
            <span style="margin-right:14px;font-size:12px;"><strong><?php echo htmlspecialchars($cs['name']); ?>:</strong> <?php echo (int)$cs['qty']; ?> adet (<?php echo number_format($cs['unit_cap']); ?>)</span>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="log-card">
    <h3>📡 Aktif Konvoylar</h3>
    <?php if (empty($activeMissions)): ?>
        <span style="color:#64748b;font-size:12px;">Aktif konvoy yok.</span>
    <?php else: ?>
        <table class="log-table">
            <thead><tr><th>Rota</th><th>Durum</th><th>Yük</th><th>Kalan</th></tr></thead>
            <tbody>
            <?php foreach ($activeMissions as $am): ?>
                <?php $remSec = max(0, (int)$am['arrival_time'] - $now); ?>
                <tr>
                    <td><?php echo htmlspecialchars($am['origin_name'] ?? ''); ?> → <?php echo htmlspecialchars($am['target_name'] ?? ''); ?></td>
                    <td><?php echo $am['status'] === 'going' ? 'Gidiyor' : 'Dönüyor'; ?></td>
                    <td>M: <?php echo (int)$am['metal']; ?> | K: <?php echo (int)$am['carbon']; ?> | S: <?php echo (int)$am['silicon']; ?> | H3: <?php echo (int)$am['helium3']; ?></td>
                    <td class="convoy-countdown" data-remaining="<?php echo $remSec; ?>"><?php echo $remSec; ?> sn</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="log-card">
    <h3>📜 Son 10 Hareket</h3>
    <?php if (empty($logs)): ?>
        <span style="color:#64748b;font-size:12px;">Henüz hareket kaydı yok.</span>
    <?php else: ?>
        <table class="log-table">
            <thead><tr><th>Saat</th><th>Tür</th><th>Rota</th><th>Gemi</th><th>Yük</th><th>Not</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
                <?php
                    $ts        = (int)($l['created_at'] ?? 0);
                    $rawType   = (string)($l['action_type'] ?? '');
                    $labelType = $typeLabels[$rawType] ?? $rawType;
                ?>
                <tr>
                    <td><?php echo $ts > 0 ? date('H:i:s', $ts) : '-'; ?></td>
                    <td><strong><?php echo htmlspecialchars($labelType); ?></strong></td>
                    <td><?php echo htmlspecialchars($l['origin_name'] ?? ''); ?> → <?php echo htmlspecialchars($l['target_name'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($l['ships_summary']); ?></td>
                    <td>M: <?php echo (int)$l['metal']; ?> | K: <?php echo (int)$l['carbon']; ?> | S: <?php echo (int)$l['silicon']; ?> | H3: <?php echo (int)$l['helium3']; ?></td>
                    <td><?php echo htmlspecialchars($l['note']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
(function () {
    const timers = document.querySelectorAll('.convoy-countdown');
    if (!timers.length) return;

    let reloaded = false;

    setInterval(() => {
        let anyFinished = false;
        timers.forEach((el) => {
            let rem = parseInt(el.dataset.remaining || '0', 10);
            if (rem > 0) {
                rem -= 1;
                el.dataset.remaining = String(rem);
                el.textContent = rem + ' sn';
            }
            if (rem <= 0) {
                el.textContent = '0 sn';
                anyFinished = true;
            }
        });

        if (anyFinished && !reloaded) {
            reloaded = true;
            setTimeout(() => window.location.reload(), 1000);
        }
    }, 1000);
})();
</script>

    </main>
</div>
</body>
</html>