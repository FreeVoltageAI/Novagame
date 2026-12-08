<?php
// trade.php - NovaSektör v2 Kaynak Takas Merkezi (Sıkılaştırılmış Oranlar + Günlük 5 Takas Hakkı)
require_once __DIR__ . '/includes/header.php';

const DAILY_TRADE_LIMIT = 5;

$feedbackMsg  = '';
$feedbackType = '';

// =========================================================================
// === [ensureDailyTradeTable] BAŞLANGICI: Günlük takas sayaç tablosu ===
// =========================================================================
function ensureDailyTradeTable(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_daily_trades (
            user_id INT NOT NULL,
            trade_date DATE NOT NULL,
            trade_count INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, trade_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}
// =========================================================================
// === [ensureDailyTradeTable] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getDailyTradeUsage] BAŞLANGICI: Bugünkü kullanılan ve kalan hak ===
// =========================================================================
function getDailyTradeUsage(PDO $pdo, int $userId, ?string $dateStr = null): array {
    ensureDailyTradeTable($pdo);
    $today = $dateStr ?? date('Y-m-d');

    $stmt = $pdo->prepare("SELECT trade_count FROM user_daily_trades WHERE user_id = ? AND trade_date = ? LIMIT 1");
    $stmt->execute([$userId, $today]);
    $used = max(0, (int)($stmt->fetchColumn() ?: 0));
    $left = max(0, DAILY_TRADE_LIMIT - $used);

    return [
        'date'      => $today,
        'limit'     => DAILY_TRADE_LIMIT,
        'used'      => $used,
        'remaining' => $left,
    ];
}
// =========================================================================
// === [getDailyTradeUsage] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getTradeRatesMatrix] BAŞLANGICI: 12 takas çifti ve çarpanları ===
// =========================================================================
function getTradeRatesMatrix(): array {
    // 'multiplier' => verilen 1 birim kaynağın kaç birim alınan kaynağa dönüştüğü
    return [
        'metal' => [
            'carbon'  => ['multiplier' => 0.4,        'ratio_text' => '2.5 : 1'],
            'silicon' => ['multiplier' => 0.2,        'ratio_text' => '5 : 1'],
            'helium3' => ['multiplier' => 1.0 / 18.0, 'ratio_text' => '18 : 1'],
        ],
        'carbon' => [
            'metal'   => ['multiplier' => 1.6,        'ratio_text' => '1 : 1.6'],
            'silicon' => ['multiplier' => 0.4,        'ratio_text' => '2.5 : 1'],
            'helium3' => ['multiplier' => 1.0 / 9.0,  'ratio_text' => '9 : 1'],
        ],
        'silicon' => [
            'metal'   => ['multiplier' => 3.0,        'ratio_text' => '1 : 3'],
            'carbon'  => ['multiplier' => 1.5,        'ratio_text' => '1 : 1.5'],
            'helium3' => ['multiplier' => 0.2,        'ratio_text' => '5 : 1'],
        ],
        'helium3' => [
            'metal'   => ['multiplier' => 11.0,       'ratio_text' => '1 : 11'],
            'carbon'  => ['multiplier' => 5.5,        'ratio_text' => '1 : 5.5'],
            'silicon' => ['multiplier' => 3.0,        'ratio_text' => '1 : 3'],
        ],
    ];
}
// =========================================================================
// === [getTradeRatesMatrix] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getResourceLabels] BAŞLANGICI: Kaynak adları ve ikon eşleştirmesi ===
// =========================================================================
function getResourceLabels(): array {
    return [
        'metal'   => ['name' => 'Metal',    'icon' => 'metal.png',   'emoji' => '🔹'],
        'carbon'  => ['name' => 'Karbon',   'icon' => 'carbon.png',  'emoji' => '🟢'],
        'silicon' => ['name' => 'Silisyum', 'icon' => 'silicon.png', 'emoji' => '🟣'],
        'helium3' => ['name' => 'Helyum-3', 'icon' => 'helium3.png', 'emoji' => '⛽'],
    ];
}

function renderTradeResourceIcon(string $resKey, int $size = 16): string {
    $labels = getResourceLabels();
    $meta   = $labels[$resKey] ?? ['name' => ucfirst($resKey), 'icon' => $resKey . '.png', 'emoji' => '📦'];
    $clean  = basename(trim((string)$meta['icon']));
    if ($clean !== '' && !str_ends_with(strtolower($clean), '.png')) {
        $clean .= '.png';
    }

    $targetRel = 'assets/icons/' . $clean;
    if ($clean !== '' && is_file(__DIR__ . '/' . $targetRel)) {
        return '<img src="' . htmlspecialchars($targetRel, ENT_QUOTES, 'UTF-8') . '" '
             . 'alt="' . htmlspecialchars($meta['name'], ENT_QUOTES, 'UTF-8') . '" '
             . 'title="' . htmlspecialchars($meta['name'], ENT_QUOTES, 'UTF-8') . '" '
             . 'class="tr-res-icon" style="width:' . $size . 'px;height:' . $size . 'px;">';
    }

    $missingRel = 'assets/icons/eksik.png';
    if (is_file(__DIR__ . '/' . $missingRel)) {
        return '<img src="' . htmlspecialchars($missingRel, ENT_QUOTES, 'UTF-8') . '" '
             . 'alt="' . htmlspecialchars($meta['name'], ENT_QUOTES, 'UTF-8') . '" '
             . 'title="' . htmlspecialchars($meta['name'] . ' (eksik.png)', ENT_QUOTES, 'UTF-8') . '" '
             . 'class="tr-res-icon" style="width:' . $size . 'px;height:' . $size . 'px;">';
    }

    return '<span aria-hidden="true">' . htmlspecialchars($meta['emoji'], ENT_QUOTES, 'UTF-8') . '</span>';
}
// =========================================================================
// === [getResourceLabels] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [executeResourceTrade] BAŞLANGICI: Transaction, limit ve kilitli takas ===
// =========================================================================
function executeResourceTrade(
    PDO $pdo,
    EconomyEngine $economyEngine,
    int $userId,
    int $planetId,
    string $fromRes,
    string $toRes,
    int $giveAmount
): array {
    ensureDailyTradeTable($pdo);

    $rates  = getTradeRatesMatrix();
    $labels = getResourceLabels();

    $fromRes = preg_replace('/[^a-z0-9_]/', '', strtolower($fromRes));
    $toRes   = preg_replace('/[^a-z0-9_]/', '', strtolower($toRes));

    if (!isset($rates[$fromRes][$toRes])) {
        return ['ok' => false, 'msg' => 'Geçersiz veya desteklenmeyen kaynak takas çifti!'];
    }

    if ($giveAmount <= 0) {
        return ['ok' => false, 'msg' => 'Takas edilecek miktar 0\'dan büyük olmalıdır!'];
    }

    $mult      = (float)$rates[$fromRes][$toRes]['multiplier'];
    $receiveAm = (int)floor($giveAmount * $mult);

    if ($receiveAm < 1) {
        return ['ok' => false, 'msg' => 'Verilen miktar bu takas oranı için en az 1 birim kaynak üretmeye yetmiyor!'];
    }

    // Tam sayı birimi koruyarak gerçek düşülecek miktarı hesapla (küsüratlı açık bırakmaz)
    $actualGive = (int)ceil($receiveAm / $mult);
    if ($actualGive > $giveAmount) {
        $receiveAm  = (int)floor($giveAmount * $mult);
        $actualGive = $giveAmount;
    }

    if ($receiveAm < 1 || $actualGive < 1) {
        return ['ok' => false, 'msg' => 'Takas miktarı geçersiz!'];
    }

    $today = date('Y-m-d');

    try {
        $pdo->beginTransaction();

        // Günlük takas hakkını kilitli satır üzerinden kontrol et
        $stmtLim = $pdo->prepare("SELECT trade_count FROM user_daily_trades WHERE user_id = ? AND trade_date = ? FOR UPDATE");
        $stmtLim->execute([$userId, $today]);
        $currentCount = (int)($stmtLim->fetchColumn() ?: 0);

        if ($currentCount >= DAILY_TRADE_LIMIT) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Günlük takas limitiniz (' . DAILY_TRADE_LIMIT . '/' . DAILY_TRADE_LIMIT . ') doldu! Yarın tekrar deneyin.'];
        }

        $stmtP = $pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
        $stmtP->execute([$planetId, $userId]);
        $planet = $stmtP->fetch();

        if (!$planet) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Aktif gezegen bulunamadı!'];
        }

        $currentGiveVal = (float)($planet[$fromRes] ?? 0);
        if ($currentGiveVal < $actualGive) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Yetersiz ' . ($labels[$fromRes]['name'] ?? $fromRes) . ' stoğu!'];
        }

        $caps         = $economyEngine->getStorageCapacities($planet);
        $targetCap    = (float)($caps[$toRes] ?? PHP_FLOAT_MAX);
        $currentToVal = (float)($planet[$toRes] ?? 0);

        if (($currentToVal + $receiveAm) > $targetCap) {
            $pdo->rollBack();
            $maxAddable = max(0, (int)floor($targetCap - $currentToVal));
            return [
                'ok'  => false,
                'msg' => ($labels[$toRes]['name'] ?? $toRes) . ' deposu dolu! En fazla ' . number_format($maxAddable) . ' birim daha sığabilir.'
            ];
        }

        $sql = "UPDATE planets
                SET `{$fromRes}` = GREATEST(0, `{$fromRes}` - ?),
                    `{$toRes}`   = LEAST(?, `{$toRes}` + ?)
                WHERE id = ? AND user_id = ?";
        $stmtUpd = $pdo->prepare($sql);
        $stmtUpd->execute([$actualGive, $targetCap, $receiveAm, $planetId, $userId]);

        $stmtCount = $pdo->prepare("
            INSERT INTO user_daily_trades (user_id, trade_date, trade_count)
            VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE trade_count = trade_count + 1
        ");
        $stmtCount->execute([$userId, $today]);

        $questFile = __DIR__ . '/QuestRewardEngine.php';
        if (is_file($questFile)) {
            require_once $questFile;
            if (class_exists('QuestRewardEngine')) {
                try {
                    (new QuestRewardEngine($pdo))->recordProgress($userId, 'daily_trade', 1);
                } catch (Exception $e) {
                    // Görev kaydı yoksa takası engelleme
                }
            }
        }

        $pdo->commit();

        $fromName    = $labels[$fromRes]['name'] ?? $fromRes;
        $toName      = $labels[$toRes]['name'] ?? $toRes;
        $newLeft     = max(0, DAILY_TRADE_LIMIT - ($currentCount + 1));

        return [
            'ok'  => true,
            'msg' => number_format($actualGive) . " {$fromName} takas edildi → +" . number_format($receiveAm) . " {$toName} depoya eklendi. (Kalan hak: {$newLeft}/" . DAILY_TRADE_LIMIT . ")"
        ];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'Takas işlemi sırasında veritabanı hatası oluştu.'];
    }
}
// =========================================================================
// === [executeResourceTrade] BİTİŞİ ===
// =========================================================================


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['perform_trade'])) {
    $fromRes    = (string)($_POST['from_resource'] ?? '');
    $toRes      = (string)($_POST['to_resource'] ?? '');
    $giveAmount = max(0, (int)($_POST['give_amount'] ?? 0));

    $res = executeResourceTrade($pdo, $economyEngine, $userId, $planetId, $fromRes, $toRes, $giveAmount);
    $feedbackMsg  = $res['msg'];
    $feedbackType = $res['ok'] ? 'success' : 'error';

    if ($res['ok']) {
        $planet         = $economyEngine->syncPlanetResources($planetId) ?? $planet;
        $storageCaps    = $economyEngine->getStorageCapacities($planet);
        $energyStatus   = $economyEngine->getEnergyStatus($planet);
        $popStatus      = $economyEngine->getPopulationStatus($planet);
        $hourlyRates    = $economyEngine->getHourlyProduction($planet);
        $netEnergy      = $energyStatus['net_energy'];
        $energyColor    = $netEnergy >= 0 ? '#34d399' : '#f87171';
        $effPercent     = round($energyStatus['efficiency'] * 100);
        $energyBonusPct = (int)($energyStatus['energy_bonus_pct'] ?? 0);
    }
}

$tradeUsage       = getDailyTradeUsage($pdo, $userId);
$hasTradeQuota   = ($tradeUsage['remaining'] > 0);
$ratesMatrix      = getTradeRatesMatrix();
$resourceLabels   = getResourceLabels();
$selectedFrom     = isset($_POST['from_resource'], $ratesMatrix[$_POST['from_resource']]) ? (string)$_POST['from_resource'] : 'metal';
$availableTargets = array_keys($ratesMatrix[$selectedFrom]);
$selectedTo       = (isset($_POST['to_resource']) && in_array((string)$_POST['to_resource'], $availableTargets, true))
    ? (string)$_POST['to_resource']
    : $availableTargets[0];
$inputAmount      = max(1000, (int)($_POST['give_amount'] ?? 1000));
?>

<style>
    .tr-header { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .tr-header h2 { margin: 0; font-size: 17px; font-weight: 700; color: #f1f5f9; }
    .quota-pill { background: #090d16; border: 1px solid #334155; border-radius: 7px; padding: 8px 14px; font-size: 12.5px; color: #e2e8f0; }
    .quota-pill strong.ok { color: #34d399; }
    .quota-pill strong.empty { color: #f87171; }
    .tr-grid { display: grid; grid-template-columns: minmax(300px, 1.15fr) minmax(300px, 1fr); gap: 16px; margin-bottom: 18px; }
    @media (max-width: 900px) { .tr-grid { grid-template-columns: 1fr; } }
    .tr-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 16px; }
    .tr-card h3 { margin: 0 0 12px 0; font-size: 14px; font-weight: 700; color: #f1f5f9; border-bottom: 1px solid #1e293b; padding-bottom: 8px; }
    .form-group { margin-bottom: 12px; }
    .form-group label { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px; }
    .tr-field-icon { display: inline-flex; align-items: center; gap: 6px; }
    .tr-res-icon { width: 16px; height: 16px; object-fit: contain; vertical-align: middle; flex-shrink: 0; }
    .tr-cell-res { display: inline-flex; align-items: center; gap: 6px; }
    .tr-select, .tr-input { width: 100%; background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 9px 11px; border-radius: 6px; font-size: 13px; font-weight: 600; }
    .tr-select:focus, .tr-input:focus { outline: none; border-color: #38bdf8; }
    .preview-box { background: #090d16; border: 1px solid #1e293b; border-radius: 7px; padding: 12px; margin-bottom: 14px; font-size: 12.5px; }
    .preview-row { display: flex; justify-content: space-between; align-items: center; padding: 5px 0; border-bottom: 1px dashed #1e293b; gap: 8px; }
    .preview-row:last-child { border-bottom: none; }
    .preview-gain { color: #34d399; font-weight: 800; font-size: 14px; }
    .btn-trade { width: 100%; background: #0284c7; color: #fff; border: none; padding: 10px 14px; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; transition: background-color 0.15s ease; }
    .btn-trade:hover:not(:disabled) { background: #0369a1; }
    .btn-trade:disabled { background: #334155; color: #94a3b8; cursor: not-allowed; }
    .rate-table { width: 100%; border-collapse: collapse; font-size: 12px; }
    .rate-table th { text-align: left; color: #94a3b8; font-size: 10.5px; text-transform: uppercase; padding: 8px; border-bottom: 1px solid #1e293b; background: #090d16; }
    .rate-table td { padding: 8px; border-bottom: 1px solid #1e293b; color: #e2e8f0; }
    .rate-badge { background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.3); color: #38bdf8; padding: 2px 7px; border-radius: 5px; font-weight: 700; font-size: 11px; font-variant-numeric: tabular-nums; }
</style>

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '🔄 ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<div class="tr-header">
    <div>
        <h2>🔄 Sektör Kaynak Takas Merkezi</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Aktif Koloni: <strong><?php echo htmlspecialchars($planet['planet_name']); ?></strong> ·
            Helyum-3 ve Silisyum ekonomisi sıkılaştırılmış oranlarla korunur.
        </span>
    </div>

    <div class="quota-pill">
        Günlük Takas Hakkı:
        <strong class="<?php echo $hasTradeQuota ? 'ok' : 'empty'; ?>">
            <?php echo (int)$tradeUsage['remaining']; ?> / <?php echo (int)$tradeUsage['limit']; ?>
        </strong>
    </div>
</div>

<div class="tr-grid">
    <div class="tr-card">
        <h3>⚖️ Hammadde Dönüştürme</h3>
        <form method="POST" action="trade.php" id="tradeForm">
            <div class="form-group">
                <label for="from_resource">
                    <span>Verilecek Kaynak</span>
                    <span class="tr-field-icon" id="fromIconBadge"><?php echo renderTradeResourceIcon($selectedFrom, 16); ?> <span><?php echo htmlspecialchars($resourceLabels[$selectedFrom]['name']); ?></span></span>
                </label>
                <select name="from_resource" id="from_resource" class="tr-select" <?php echo !$hasTradeQuota ? 'disabled' : ''; ?>>
                    <?php foreach ($resourceLabels as $rKey => $rMeta): ?>
                        <option value="<?php echo $rKey; ?>" <?php echo $selectedFrom === $rKey ? 'selected' : ''; ?>>
                            <?php echo $rMeta['emoji'] . ' ' . htmlspecialchars($rMeta['name']) . ' (Stok: ' . number_format((int)($planet[$rKey] ?? 0)) . ')'; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="to_resource">
                    <span>Alınacak Kaynak</span>
                    <span class="tr-field-icon" id="toIconBadge"><?php echo renderTradeResourceIcon($selectedTo, 16); ?> <span><?php echo htmlspecialchars($resourceLabels[$selectedTo]['name']); ?></span></span>
                </label>
                <select name="to_resource" id="to_resource" class="tr-select" <?php echo !$hasTradeQuota ? 'disabled' : ''; ?>>
                    <?php foreach ($availableTargets as $tKey):
                        $tMeta = $resourceLabels[$tKey];
                    ?>
                        <option value="<?php echo $tKey; ?>" <?php echo $selectedTo === $tKey ? 'selected' : ''; ?>>
                            <?php echo $tMeta['emoji'] . ' ' . htmlspecialchars($tMeta['name']) . ' (Depo: ' . number_format((int)($planet[$tKey] ?? 0)) . ' / ' . number_format((int)($storageCaps[$tKey] ?? 0)) . ')'; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="give_amount">Verilecek Miktar</label>
                <input type="number" name="give_amount" id="give_amount" class="tr-input" min="1" step="1" value="<?php echo $inputAmount; ?>" <?php echo !$hasTradeQuota ? 'disabled' : ''; ?> required>
            </div>

            <div class="preview-box">
                <div class="preview-row">
                    <span>Geçerli Oran (Verilen : Alınan):</span>
                    <strong id="previewRatio">-</strong>
                </div>
                <div class="preview-row">
                    <span>Kullanılacak Miktar:</span>
                    <strong id="previewGive">-</strong>
                </div>
                <div class="preview-row">
                    <span>Alınacak Net Kaynak:</span>
                    <span class="preview-gain" id="previewGain">-</span>
                </div>
            </div>

            <button type="submit" name="perform_trade" value="1" class="btn-trade" <?php echo !$hasTradeQuota ? 'disabled' : ''; ?>>
                <?php echo $hasTradeQuota ? '🔄 Takası Gerçekleştir' : '🚫 Günlük Takas Hakkı Doldu (0/' . DAILY_TRADE_LIMIT . ')'; ?>
            </button>
        </form>
    </div>

    <div class="tr-card">
        <h3>📊 Güncel Takas Oran Tablosu</h3>
        <div style="overflow-x:auto;">
            <table class="rate-table">
                <thead>
                    <tr>
                        <th>Verilen</th>
                        <th>Alınan</th>
                        <th>Oran</th>
                        <th>Örnek</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $examples = [
                        'metal'   => ['carbon' => '1.000 → 400', 'silicon' => '1.000 → 200', 'helium3' => '1.800 → 100'],
                        'carbon'  => ['metal' => '1.000 → 1.600', 'silicon' => '1.000 → 400', 'helium3' => '900 → 100'],
                        'silicon' => ['metal' => '1.000 → 3.000', 'carbon' => '1.000 → 1.500', 'helium3' => '1.000 → 200'],
                        'helium3' => ['metal' => '100 → 1.100', 'carbon' => '100 → 550', 'silicon' => '100 → 300'],
                    ];
                    foreach ($ratesMatrix as $fKey => $targets):
                        foreach ($targets as $tKey => $spec):
                    ?>
                        <tr>
                            <td>
                                <span class="tr-cell-res">
                                    <?php echo renderTradeResourceIcon($fKey, 15); ?>
                                    <span><?php echo htmlspecialchars($resourceLabels[$fKey]['name']); ?></span>
                                </span>
                            </td>
                            <td>
                                <span class="tr-cell-res">
                                    <?php echo renderTradeResourceIcon($tKey, 15); ?>
                                    <span><?php echo htmlspecialchars($resourceLabels[$tKey]['name']); ?></span>
                                </span>
                            </td>
                            <td><span class="rate-badge"><?php echo htmlspecialchars($spec['ratio_text']); ?></span></td>
                            <td style="color:#94a3b8; font-variant-numeric:tabular-nums;"><?php echo htmlspecialchars($examples[$fKey][$tKey] ?? '-'); ?></td>
                        </tr>
                    <?php
                        endforeach;
                    endforeach;
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function() {
    const rates = <?php echo json_encode($ratesMatrix, JSON_UNESCAPED_UNICODE); ?>;
    const labels = <?php echo json_encode($resourceLabels, JSON_UNESCAPED_UNICODE); ?>;
    const stocks = <?php echo json_encode([
        'metal'   => (int)($planet['metal'] ?? 0),
        'carbon'  => (int)($planet['carbon'] ?? 0),
        'silicon' => (int)($planet['silicon'] ?? 0),
        'helium3' => (int)($planet['helium3'] ?? 0),
    ]); ?>;
    const caps = <?php echo json_encode([
        'metal'   => (int)($storageCaps['metal'] ?? 0),
        'carbon'  => (int)($storageCaps['carbon'] ?? 0),
        'silicon' => (int)($storageCaps['silicon'] ?? 0),
        'helium3' => (int)($storageCaps['helium3'] ?? 0),
    ]); ?>;

    const fromEl = document.getElementById('from_resource');
    const toEl   = document.getElementById('to_resource');
    const amtEl  = document.getElementById('give_amount');

    const fromIconBadge = document.getElementById('fromIconBadge');
    const toIconBadge   = document.getElementById('toIconBadge');

    const ratioOut = document.getElementById('previewRatio');
    const giveOut  = document.getElementById('previewGive');
    const gainOut  = document.getElementById('previewGain');

    function renderBadgeHtml(resKey) {
        const meta = labels[resKey];
        if (!meta) return '';
        const src = 'assets/icons/' + meta.icon;
        const fb  = meta.emoji || '📦';
        return '<img src="' + src + '" alt="' + meta.name + '" title="' + meta.name + '" class="tr-res-icon" '
             + 'onerror="this.outerHTML=\'<span aria-hidden=&quot;true&quot;>' + fb + '</span>\';"> '
             + '<span>' + meta.name + '</span>';
    }

    function updateFieldIcons() {
        if (fromIconBadge && fromEl.value) {
            fromIconBadge.innerHTML = renderBadgeHtml(fromEl.value);
        }
        if (toIconBadge && toEl.value) {
            toIconBadge.innerHTML = renderBadgeHtml(toEl.value);
        }
    }

    function rebuildTargets(keepTo) {
        const fKey = fromEl.value;
        const targetKeys = Object.keys(rates[fKey] || {});
        toEl.innerHTML = '';
        targetKeys.forEach(function(tKey) {
            const opt = document.createElement('option');
            opt.value = tKey;
            opt.textContent = labels[tKey].emoji + ' ' + labels[tKey].name +
                ' (Depo: ' + (stocks[tKey] || 0).toLocaleString('tr-TR') + ' / ' + (caps[tKey] || 0).toLocaleString('tr-TR') + ')';
            if (keepTo && keepTo === tKey) {
                opt.selected = true;
            }
            toEl.appendChild(opt);
        });
        if (!toEl.value && targetKeys.length) {
            toEl.value = targetKeys[0];
        }
        updateFieldIcons();
    }

    function updatePreview() {
        const fKey = fromEl.value;
        const tKey = toEl.value;
        const spec = (rates[fKey] && rates[fKey][tKey]) ? rates[fKey][tKey] : null;
        const rawAmt = Math.max(0, parseInt(amtEl.value || '0', 10));

        if (!spec) {
            ratioOut.textContent = '-';
            giveOut.textContent  = '-';
            gainOut.textContent  = '-';
            return;
        }

        const mult = Number(spec.multiplier);
        let gain = Math.floor(rawAmt * mult);
        let actualGive = gain > 0 ? Math.ceil(gain / mult) : 0;
        if (actualGive > rawAmt) {
            gain = Math.floor(rawAmt * mult);
            actualGive = rawAmt;
        }

        ratioOut.textContent = spec.ratio_text;
        giveOut.textContent  = actualGive.toLocaleString('tr-TR') + ' ' + labels[fKey].name;
        gainOut.textContent  = '+' + gain.toLocaleString('tr-TR') + ' ' + labels[tKey].name;
    }

    fromEl.addEventListener('change', function() {
        rebuildTargets(null);
        updatePreview();
    });
    toEl.addEventListener('change', function() {
        updateFieldIcons();
        updatePreview();
    });
    amtEl.addEventListener('input', updatePreview);

    rebuildTargets(toEl.value);
    updatePreview();
})();
</script>

    </main>
</div>
</body>
</html>