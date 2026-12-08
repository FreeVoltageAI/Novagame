<?php
// fleet.php - NovaSektör v2 Çoklu Gemi Filo Komuta ve Sefer Başlatma Ekranı
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/core/QuestRewardEngine.php';

$questEngine  = new QuestRewardEngine($pdo);
$feedbackMsg  = '';
$feedbackType = '';

// =========================================================================
// === [resolveFleetShipVisual] BAŞLANGICI: Hangar gemi görseli çözücü ===
// =========================================================================
function resolveFleetShipVisual(string $key, ?string $imgField): ?string {
    $candidates = [];

    if ($imgField !== null && trim($imgField) !== '') {
        $cleanImg = basename(trim($imgField));
        $candidates[] = str_ends_with(strtolower($cleanImg), '.png') ? $cleanImg : ($cleanImg . '.png');
    }

    $cleanKey = preg_replace('/[^a-z0-9_]/', '', strtolower($key));
    if ($cleanKey !== '') {
        $candidates[] = $cleanKey . '.png';
        if ($cleanKey === 'espionage_probe') {
            $candidates[] = 'espionage_prob.png';
        }
    }

    foreach ($candidates as $file) {
        $rel = 'assets/ships/' . $file;
        if (is_file(__DIR__ . '/' . $rel)) {
            return $rel;
        }
    }

    if (is_file(__DIR__ . '/assets/icons/eksik.png')) {
        return 'assets/icons/eksik.png';
    }

    return null;
}
// =========================================================================
// === [resolveFleetShipVisual] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [renderFleetResourceIcon] BAŞLANGICI: Kaynak ikonunu HTML basar ===
// =========================================================================
function renderFleetResourceIcon(string $resKey, string $label): string {
    $map = [
        'metal'   => ['src' => 'assets/icons/metal.png',   'fallback' => 'M'],
        'carbon'  => ['src' => 'assets/icons/carbon.png',  'fallback' => 'C'],
        'silicon' => ['src' => 'assets/icons/silicon.png', 'fallback' => 'S'],
        'helium3' => ['src' => 'assets/icons/helium3.png', 'fallback' => 'H'],
    ];

    $cfg = $map[$resKey] ?? ['src' => 'assets/icons/' . $resKey . '.png', 'fallback' => strtoupper(substr($resKey, 0, 1))];
    $safeSrc = htmlspecialchars($cfg['src'], ENT_QUOTES, 'UTF-8');
    $safeAlt = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $safeFb  = htmlspecialchars($cfg['fallback'], ENT_QUOTES, 'UTF-8');

    return '<img src="' . $safeSrc . '" alt="' . $safeAlt . '" title="' . $safeAlt . '" class="res-icon" loading="lazy" '
         . 'onerror="this.outerHTML=\'<span class=&quot;res-icon-fb&quot;>' . $safeFb . '</span>\';">';
}
// =========================================================================
// === [renderFleetResourceIcon] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [handleFleetDispatchPost] BAŞLANGICI: Filo sefer emrini işler ===
// =========================================================================
function handleFleetDispatchPost(FleetCombatEngine $fleetEngine, QuestRewardEngine $questEngine, int $userId, int $planetId): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['dispatch_fleet'])) {
        return ['msg' => '', 'type' => ''];
    }

    $missionType = preg_replace('/[^a-z_]/', '', (string)($_POST['mission_type'] ?? 'transport'));
    $pirateLv    = max(1, min(5, (int)($_POST['pirate_lv'] ?? 1)));

    $targetCoords = [
        'galaxy'    => max(1, min(9,  (int)($_POST['target_g'] ?? 1))),
        'system'    => max(1, min(99, (int)($_POST['target_s'] ?? 1))),
        'position'  => max(1, min(80, (int)($_POST['target_p'] ?? 1))),
        'pirate_lv' => $pirateLv,
    ];

    $selectedShips = [];
    if (isset($_POST['ships']) && is_array($_POST['ships'])) {
        foreach ($_POST['ships'] as $sKey => $qty) {
            $cleanKey = preg_replace('/[^a-z0-9_]/', '', (string)$sKey);
            $q = max(0, (int)$qty);
            if ($cleanKey !== '' && $q > 0) {
                $selectedShips[$cleanKey] = $q;
            }
        }
    }

    $cargo = [
        'metal'   => max(0.0, (float)($_POST['cargo_metal']   ?? 0)),
        'carbon'  => max(0.0, (float)($_POST['cargo_carbon']  ?? 0)),
        'silicon' => max(0.0, (float)($_POST['cargo_silicon'] ?? 0)),
        'helium3' => max(0.0, (float)($_POST['cargo_helium3'] ?? 0)),
    ];

    $res = $fleetEngine->dispatchFleet($userId, $planetId, $missionType, $targetCoords, $selectedShips, $cargo);
    if ($res['ok']) {
        $questEngine->recordProgress($userId, 'daily_fleet', 1);
    }

    return [
        'msg'  => $res['msg'],
        'type' => $res['ok'] ? 'success' : 'error'
    ];
}
// =========================================================================
// === [handleFleetDispatchPost] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getFleetPageData] BAŞLANGICI: Üsteki gemileri, kolonileri ve seferleri getirir ===
// =========================================================================
function getFleetPageData(PDO $pdo, TechShipEngine $techShipEngine, int $userId, int $planetId): array {
    $catalog = $techShipEngine->getShipCatalog();
    $mults   = $techShipEngine->getCombatMultipliers($userId);

    // Oyuncunun tüm kolonileri (hızlı hedef seçimi için)
    $stmtColonies = $pdo->prepare("
        SELECT id, planet_name, galaxy, system, position
        FROM planets
        WHERE user_id = ?
        ORDER BY id ASC
    ");
    $stmtColonies->execute([$userId]);
    $userColonies = $stmtColonies->fetchAll();

    foreach ($userColonies as &$col) {
        $pNum = max(1, (int)$col['position']);
        $idx  = min(79, $pNum - 1);
        $col['grid_xy'] = (($idx % 10) + 1) . ':' . (intdiv($idx, 10) + 1);
    }
    unset($col);

    $stmtShips = $pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0");
    $stmtShips->execute([$planetId]);
    $stationed = [];
    foreach ($stmtShips->fetchAll() as $row) {
        $sKey = $row['ship_key'];
        if (!isset($catalog[$sKey])) continue;
        $spec = $catalog[$sKey];
        $stationed[] = [
            'key'     => $sKey,
            'name'    => $spec['name'],
            'role'    => (string)($spec['role'] ?? ''),
            'img_src' => resolveFleetShipVisual($sKey, $spec['img'] ?? null),
            'qty'     => (int)$row['quantity'],
            'att'     => (int)round($spec['att'] * $mults['attack']),
            'def'     => (int)round($spec['def'] * (($mults['shield'] + $mults['armor']) / 2)),
            'cargo'   => (int)round($spec['cargo'] * (float)($mults['cargo_mult'] ?? 1.0)),
            'fuel'    => (int)ceil($spec['fuel'] * (float)($mults['fuel_mult'] ?? 1.0)),
        ];
    }

    $stmtMissions = $pdo->prepare("
        SELECT * FROM fleet_missions
        WHERE user_id = ? AND status = 'traveling'
        ORDER BY arrival_time ASC
    ");
    $stmtMissions->execute([$userId]);
    $activeMissions = $stmtMissions->fetchAll();

    foreach ($activeMissions as &$m) {
        $fMap = json_decode($m['fleet_json'] ?? '{}', true) ?: [];
        $summary = [];
        foreach ($fMap as $k => $q) {
            if ($k === '_meta' || is_array($q)) continue;
            $sName = $catalog[$k]['name'] ?? $k;
            $summary[] = "{$q}x {$sName}";
        }
        $m['fleet_summary'] = implode(', ', $summary);

        $pNum = max(1, (int)$m['target_position']);
        $idx  = min(79, $pNum - 1);
        $m['grid_xy'] = (($idx % 10) + 1) . ':' . (intdiv($idx, 10) + 1);
    }
    unset($m);

    return [
        'user_colonies'   => $userColonies,
        'stationed'       => $stationed,
        'active_missions' => $activeMissions,
        'speed_mult'      => $mults['speed'],
    ];
}
// =========================================================================
// === [getFleetPageData] BİTİŞİ ===
// =========================================================================


$postRes = handleFleetDispatchPost($fleetEngine, $questEngine, $userId, $planetId);
if ($postRes['msg'] !== '') {
    $feedbackMsg  = $postRes['msg'];
    $feedbackType = $postRes['type'];
    $planet = $economyEngine->syncPlanetResources($planetId) ?? $planet;
}

$pageData       = getFleetPageData($pdo, $techShipEngine, $userId, $planetId);
$userColonies   = $pageData['user_colonies'];
$stationed      = $pageData['stationed'];
$activeMissions = $pageData['active_missions'];

$preG        = isset($_GET['g']) ? max(1, min(9,  (int)$_GET['g'])) : (int)$planet['galaxy'];
$preS        = isset($_GET['s']) ? max(1, min(99, (int)$_GET['s'])) : (int)$planet['system'];
$preP        = isset($_GET['p']) ? max(1, min(80, (int)$_GET['p'])) : (int)$planet['position'];
$preIdx      = max(0, min(79, $preP - 1));
$preX        = ($preIdx % 10) + 1;
$preY        = intdiv($preIdx, 10) + 1;
$prePirateLv = isset($_GET['pirate_lv']) ? max(1, min(5, (int)$_GET['pirate_lv'])) : 1;
$preMission  = preg_replace('/[^a-z_]/', '', (string)($_GET['mission'] ?? 'transport'));
$now         = time();

$missionLabels = [
    'transport'    => '📦 Kargo Taşıma',
    'deploy'       => '⚓ Koloniye Konuşlandır',
    'mining'       => '⛏️ Asteroid Madenciliği',
    'pirate'       => '💥 Korsan Baskını (PvE)',
    'attack'       => '⚔️ Koloni Saldırısı (PvP)',
    'espionage'    => '🛰️ Casusluk Taraması',
    'colonize'     => '🪐 Yeni Koloni Kurma',
    'anomaly_test' => '🌀 Anomali Hasar Testi (Simülasyon)',
];
?>

<style>
    .flt-grid { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 16px; margin-bottom: 20px; }
    @media (max-width: 960px) { .flt-grid { grid-template-columns: minmax(0, 1fr); } }
    .flt-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 15px; min-width: 0; }
    .flt-card h3 { margin: 0 0 12px 0; font-size: 15px; font-weight: 700; color: #f1f5f9; border-bottom: 1px solid #1e293b; padding-bottom: 8px; }
    .ship-select-row { display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; background: #090d16; border: 1px solid #1e293b; border-radius: 7px; margin-bottom: 8px; gap: 10px; }
    .ship-info-group { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .ship-mini-thumb { width: 42px; height: 42px; border-radius: 6px; object-fit: cover; border: 1px solid #1e293b; background: #0f172a; flex-shrink: 0; }
    .ship-meta { font-size: 11px; color: #94a3b8; margin-top: 2px; }
    .ship-qty-box { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
    .ship-qty-input { width: 76px; background: #0f172a; border: 1px solid #334155; color: #fff; padding: 6px; border-radius: 5px; text-align: center; font-weight: 700; font-size: 12.5px; }
    .btn-max { background: #1e293b; color: #38bdf8; border: 1px solid #334155; padding: 6px 8px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer; }
    .btn-max:hover { background: #334155; }
    .form-row { margin-bottom: 11px; min-width: 0; }
    .form-row label { display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600; }
    .colony-quick-box { background: rgba(14, 165, 233, 0.08); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 7px; padding: 8px 10px; margin-bottom: 11px; }
    .colony-quick-box label { display: block; font-size: 11px; color: #38bdf8; font-weight: 700; margin-bottom: 4px; }
    .coord-inputs { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; width: 100%; }
    .coord-cell { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
    .coord-cell small { font-size: 10px; color: #94a3b8; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .coord-inputs input, select.flt-select, input.cargo-input { background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 7px 6px; border-radius: 6px; font-size: 12.5px; width: 100%; min-width: 0; }
    .cargo-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 7px; font-size: 11.5px; }
    .cargo-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .cargo-lbl { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; color: #cbd5e1; margin-bottom: 3px; font-weight: 600; }
    .cargo-input-wrap { display: flex; gap: 4px; align-items: center; min-width: 0; }
    .btn-cargo-max { background: #1e293b; color: #34d399; border: 1px solid #334155; padding: 7px 6px; border-radius: 5px; font-size: 10px; font-weight: 700; cursor: pointer; flex-shrink: 0; }
    .btn-cargo-max:hover { background: #334155; }
    .res-icon { width: 14px; height: 14px; object-fit: contain; flex-shrink: 0; vertical-align: middle; }
    .res-icon-fb { display: inline-flex; align-items: center; justify-content: center; width: 14px; height: 14px; border-radius: 3px; font-size: 9px; font-weight: 800; background: #1e293b; color: #cbd5e1; flex-shrink: 0; }
    .mission-note-box { background: #090d16; border: 1px solid #334155; border-radius: 7px; padding: 9px 11px; margin-bottom: 10px; font-size: 11.5px; color: #cbd5e1; }
    .mission-req-banner { background: #090d16; border: 1px solid #1e293b; border-radius: 7px; padding: 8px 11px; margin-bottom: 10px; font-size: 11.5px; color: #94a3b8; }
    .mission-req-banner.warn { border-color: rgba(245, 158, 11, 0.5); color: #fcd34d; background: rgba(245, 158, 11, 0.08); }
    .mission-req-banner.ok { border-color: rgba(52, 211, 153, 0.4); color: #6ee7b7; background: rgba(16, 185, 129, 0.07); }
    .telemetry-box { background: #090d16; border: 1px solid #1e293b; border-radius: 7px; padding: 10px 12px; margin: 12px 0; font-size: 12px; }
    .tel-row { display: flex; justify-content: space-between; align-items: center; padding: 3px 0; gap: 8px; }
    .tel-label-inline { display: inline-flex; align-items: center; gap: 5px; }
    .btn-launch { width: 100%; background: #2563eb; color: #fff; border: none; padding: 10px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; transition: background-color 0.15s ease; }
    .btn-launch:hover { background: #3b82f6; }
    .mission-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .mission-table th { background: #090d16; color: #94a3b8; text-transform: uppercase; font-size: 10.5px; padding: 9px 10px; text-align: left; border-bottom: 1px solid #1e293b; }
    .mission-table td { padding: 9px 10px; border-bottom: 1px solid #1e293b; }
    .flt-timer { background: #090d16; color: #38bdf8; border: 1px solid #1e293b; padding: 3px 8px; border-radius: 5px; font-weight: 700; font-size: 11.5px; font-variant-numeric: tabular-nums; }
</style>

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<form method="POST" action="fleet.php" id="fleet-dispatch-form">
    <input type="hidden" name="dispatch_fleet" value="1">
    <input type="hidden" name="target_p" id="target_p" value="<?php echo $preP; ?>">

    <div class="flt-grid">
        <div class="flt-card">
            <h3>🛸 1. Adım: Sefer Filosunu Oluştur (<?php echo htmlspecialchars($planet['planet_name']); ?>)</h3>

            <?php if (empty($stationed)): ?>
                <div style="text-align:center; padding:26px 10px; color:#94a3b8; font-size:13px;">
                    Bu gezegende konuşlu gemi bulunmuyor.<br><br>
                    <a href="ship_production.php" style="background:#0284c7; color:#fff; padding:7px 14px; border-radius:6px; text-decoration:none; font-weight:700; font-size:12px;">
                        🚀 Uzay Tersanesine Git
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($stationed as $st): ?>
                    <div class="ship-select-row">
                        <div class="ship-info-group">
                            <?php if ($st['img_src'] !== null): ?>
                                <img src="<?php echo htmlspecialchars($st['img_src']); ?>" alt="<?php echo htmlspecialchars($st['name']); ?>" class="ship-mini-thumb">
                            <?php endif; ?>
                            <div>
                                <strong style="color:#f8fafc; font-size:13px;"><?php echo htmlspecialchars($st['name']); ?></strong>
                                <span style="color:#34d399; font-size:11.5px; font-weight:700;"> (<?php echo number_format($st['qty']); ?>)</span>
                                <div class="ship-meta">
                                    Saldırı: <?php echo $st['att']; ?> · Zırh: <?php echo $st['def']; ?> · Kargo: <?php echo number_format($st['cargo']); ?> · Yakıt: <?php echo $st['fuel']; ?>
                                </div>
                            </div>
                        </div>
                        <div class="ship-qty-box">
                            <input type="number"
                                   name="ships[<?php echo htmlspecialchars($st['key']); ?>]"
                                   class="ship-qty-input ship-input"
                                   min="0"
                                   max="<?php echo $st['qty']; ?>"
                                   value="0"
                                   data-ship-key="<?php echo htmlspecialchars($st['key']); ?>"
                                   data-role="<?php echo htmlspecialchars($st['role']); ?>"
                                   data-att="<?php echo $st['att']; ?>"
                                   data-def="<?php echo $st['def']; ?>"
                                   data-cargo="<?php echo $st['cargo']; ?>"
                                   data-fuel="<?php echo $st['fuel']; ?>">
                            <button type="button" class="btn-max" onclick="setMaxShip(this, <?php echo $st['qty']; ?>)">MAX</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="flt-card">
            <h3>🧭 2. Adım: Hedef Koordinat & Görev Emri</h3>

            <?php if (count($userColonies) > 1): ?>
                <div class="colony-quick-box">
                    <label for="quick-colony-select">🪐 Kendi Kolonilerime Hızlı Konuşlandırma / Nakliye</label>
                    <select id="quick-colony-select" class="flt-select" onchange="selectOwnedColony(this)">
                        <option value="">-- Koloni Seçin (Koordinatları Otomatik Doldurur) --</option>
                        <?php foreach ($userColonies as $col): ?>
                            <?php if ((int)$col['id'] === (int)$planetId) continue; ?>
                            <option value="<?php echo (int)$col['galaxy'] . ':' . (int)$col['system'] . ':' . (int)$col['position']; ?>">
                                <?php echo htmlspecialchars($col['planet_name']); ?> [<?php echo (int)$col['galaxy']; ?>:<?php echo (int)$col['system']; ?>] (Kare <?php echo htmlspecialchars($col['grid_xy']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-row">
                <label>Hedef Koordinat [Galaksi · Sistem · X · Y] <span id="grid-xy-preview" style="color:#38bdf8;"></span></label>
                <div class="coord-inputs">
                    <div class="coord-cell">
                        <small>Galaksi (1-9)</small>
                        <input type="number" name="target_g" id="target_g" min="1" max="9" value="<?php echo $preG; ?>" required>
                    </div>
                    <div class="coord-cell">
                        <small>Sistem (1-99)</small>
                        <input type="number" name="target_s" id="target_s" min="1" max="99" value="<?php echo $preS; ?>" required>
                    </div>
                    <div class="coord-cell">
                        <small>X (1-10)</small>
                        <input type="number" name="target_x" id="target_x" min="1" max="10" value="<?php echo $preX; ?>" required>
                    </div>
                    <div class="coord-cell">
                        <small>Y (1-8)</small>
                        <input type="number" name="target_y" id="target_y" min="1" max="8" value="<?php echo $preY; ?>" required>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <label>Harekat Görev Türü</label>
                <select name="mission_type" id="mission_type" class="flt-select" onchange="toggleMissionPanels()">
                    <?php foreach ($missionLabels as $mKey => $mLabel): ?>
                        <option value="<?php echo $mKey; ?>" <?php echo ($preMission === $mKey) ? 'selected' : ''; ?>>
                            <?php echo $mLabel; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="mission-req-banner" class="mission-req-banner">
                Görev gereksinimleri kontrol ediliyor...
            </div>

            <div id="pirate-section" class="mission-note-box" style="display:none; border-color:rgba(245, 158, 11, 0.45);">
                <label style="display:block; font-size:11.5px; color:#fbbf24; font-weight:700; margin-bottom:5px;">
                    🏴‍☠️ Hedef Korsan Karakolu Seviyesi (1–5)
                </label>
                <select name="pirate_lv" id="pirate_lv" class="flt-select">
                    <?php for ($lv = 1; $lv <= 5; $lv++): ?>
                        <option value="<?php echo $lv; ?>" <?php echo ($prePirateLv === $lv) ? 'selected' : ''; ?>>
                            Seviye <?php echo $lv; ?> Korsan Üssü (Tahmini Güç: ~<?php echo number_format($lv * 3500); ?>)
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div id="anomaly-section" class="mission-note-box" style="display:none; border-color:rgba(168, 85, 247, 0.5); color:#e9d5ff;">
                🌀 <strong>Kuantum Anomali Hasar Testi:</strong> Bu nadir nokta kaynak veya ganimet vermez; filonun uyguladığı toplam saldırı hasarını ölçüp detaylı rapor üretir.
            </div>

            <div id="cargo-section" style="background:#090d16; border:1px solid #1e293b; border-radius:7px; padding:9px; margin-bottom:10px;">
                <div class="cargo-header">
                    <span style="font-weight:700; color:#38bdf8;">📦 Kargo Ambarı Yüklemesi</span>
                    <span id="cargo-usage-badge" style="color:#94a3b8; font-weight:700;">0 / 0</span>
                </div>
                <div class="cargo-grid">
                    <div>
                        <label class="cargo-lbl"><?php echo renderFleetResourceIcon('metal', 'Metal'); ?> Metal</label>
                        <div class="cargo-input-wrap">
                            <input type="number" name="cargo_metal" id="cargo_metal" class="cargo-input" min="0" max="<?php echo (int)$planet['metal']; ?>" value="0">
                            <button type="button" class="btn-cargo-max" onclick="fillMaxCargo('cargo_metal', <?php echo (int)$planet['metal']; ?>)">MAX</button>
                        </div>
                    </div>
                    <div>
                        <label class="cargo-lbl"><?php echo renderFleetResourceIcon('carbon', 'Karbon'); ?> Karbon</label>
                        <div class="cargo-input-wrap">
                            <input type="number" name="cargo_carbon" id="cargo_carbon" class="cargo-input" min="0" max="<?php echo (int)$planet['carbon']; ?>" value="0">
                            <button type="button" class="btn-cargo-max" onclick="fillMaxCargo('cargo_carbon', <?php echo (int)$planet['carbon']; ?>)">MAX</button>
                        </div>
                    </div>
                    <div>
                        <label class="cargo-lbl"><?php echo renderFleetResourceIcon('silicon', 'Silisyum'); ?> Silisyum</label>
                        <div class="cargo-input-wrap">
                            <input type="number" name="cargo_silicon" id="cargo_silicon" class="cargo-input" min="0" max="<?php echo (int)$planet['silicon']; ?>" value="0">
                            <button type="button" class="btn-cargo-max" onclick="fillMaxCargo('cargo_silicon', <?php echo (int)$planet['silicon']; ?>)">MAX</button>
                        </div>
                    </div>
                    <div>
                        <label class="cargo-lbl"><?php echo renderFleetResourceIcon('helium3', 'Helyum-3'); ?> Helyum-3</label>
                        <div class="cargo-input-wrap">
                            <input type="number" name="cargo_helium3" id="cargo_helium3" class="cargo-input" min="0" max="<?php echo (int)($planet['helium3'] ?? 0); ?>" value="0">
                            <button type="button" class="btn-cargo-max" onclick="fillMaxCargo('cargo_helium3', <?php echo (int)($planet['helium3'] ?? 0); ?>)">MAX</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="telemetry-box">
                <div style="font-weight:700; color:#38bdf8; margin-bottom:5px; font-size:11.5px;">📡 Canlı Sefer Telemetrisi</div>
                <div class="tel-row"><span>Toplam Saldırı / Zırh:</span><strong id="tel-power">0 / 0</strong></div>
                <div class="tel-row"><span>Toplam Kargo Kapasitesi:</span><strong id="tel-cargo">0</strong></div>
                <div class="tel-row"><span>Tahmini Uçuş Süresi:</span><strong id="tel-time">00:00:00</strong></div>
                <div class="tel-row">
                    <span class="tel-label-inline"><?php echo renderFleetResourceIcon('helium3', 'Helyum-3 Yakıt'); ?> Gerekli Helyum-3 Yakıtı:</span>
                    <strong id="tel-fuel" style="color:#fbbf24;">0 H3</strong>
                </div>
            </div>

            <button type="submit" class="btn-launch" <?php echo empty($stationed) ? 'disabled style="background:#1e293b; color:#64748b;"' : ''; ?>>
                🚀 Filoyu Sefere Çıkar
            </button>
        </div>
    </div>
</form>

<div class="flt-card">
    <h3>📡 Uzaydaki Aktif Filo Harekatları (<?php echo count($activeMissions); ?> Sefer)</h3>
    <?php if (empty($activeMissions)): ?>
        <p style="color:#64748b; font-size:12.5px; margin:0;">Şu anda uzayda hareket halinde bir filonuz bulunmuyor.</p>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="mission-table">
                <thead>
                    <tr>
                        <th>Görev</th>
                        <th>Hedef Koordinat</th>
                        <th>Filo Kompozisyonu</th>
                        <th>Kalan Varış Süresi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeMissions as $am): $rem = max(0, (int)$am['arrival_time'] - $now); ?>
                        <tr>
                            <td><strong><?php echo $missionLabels[$am['mission_type']] ?? $am['mission_type']; ?></strong></td>
                            <td>[<?php echo $am['target_galaxy']; ?>:<?php echo $am['target_system']; ?>] (Kare <?php echo htmlspecialchars($am['grid_xy']); ?>)</td>
                            <td><?php echo htmlspecialchars($am['fleet_summary']); ?></td>
                            <td><span class="flt-timer" data-end="<?php echo (int)$am['arrival_time']; ?>"><?php echo formatDurationHms($rem); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
const ORIGIN_G   = <?php echo (int)$planet['galaxy']; ?>;
const ORIGIN_S   = <?php echo (int)$planet['system']; ?>;
const ORIGIN_P   = <?php echo (int)$planet['position']; ?>;
const SPEED_MULT = <?php echo (float)$pageData['speed_mult']; ?>;
let currentTotalCargoCap = 0;
let currentFuelNeeded    = 0;

function formatHms(totalSec) {
    const s = Math.max(0, Math.floor(totalSec));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const r = s % 60;
    return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
}

function setTargetFromPos(posVal) {
    const clampedP = Math.max(1, Math.min(80, parseInt(posVal, 10) || 1));
    const idx = clampedP - 1;
    document.getElementById('target_x').value = (idx % 10) + 1;
    document.getElementById('target_y').value = Math.floor(idx / 10) + 1;
    document.getElementById('target_p').value = clampedP;
}

function syncSectorFromXY() {
    const gx = Math.max(1, Math.min(10, parseInt(document.getElementById('target_x').value, 10) || 1));
    const gy = Math.max(1, Math.min(8,  parseInt(document.getElementById('target_y').value, 10) || 1));
    const sectorNo = ((gy - 1) * 10) + gx;
    document.getElementById('target_p').value = sectorNo;
    return { gx, gy, sectorNo };
}

function selectOwnedColony(sel) {
    if (!sel.value) return;
    const parts = sel.value.split(':');
    if (parts.length !== 3) return;

    document.getElementById('target_g').value = parseInt(parts[0], 10);
    document.getElementById('target_s').value = parseInt(parts[1], 10);
    setTargetFromPos(parseInt(parts[2], 10));

    const missionSel = document.getElementById('mission_type');
    missionSel.value = 'deploy';
    toggleMissionPanels();
    updateTelemetry();
}

function setMaxShip(btn, maxVal) {
    const input = btn.parentElement.querySelector('.ship-input');
    input.value = maxVal;
    updateTelemetry();
}

function fillMaxCargo(inputId, planetStock) {
    const ids = ['cargo_metal', 'cargo_carbon', 'cargo_silicon', 'cargo_helium3'];
    let usedByOthers = 0;
    ids.forEach(function(id) {
        if (id !== inputId) {
            usedByOthers += Math.max(0, parseInt(document.getElementById(id).value, 10) || 0);
        }
    });

    const freeCap = Math.max(0, currentTotalCargoCap - usedByOthers);
    let usableStock = Math.max(0, planetStock);
    if (inputId === 'cargo_helium3') {
        usableStock = Math.max(0, usableStock - currentFuelNeeded);
    }

    document.getElementById(inputId).value = Math.min(usableStock, freeCap);
    updateCargoUsageBadge();
}

function updateCargoUsageBadge() {
    const badge = document.getElementById('cargo-usage-badge');
    if (!badge) return;

    const m = Math.max(0, parseInt(document.getElementById('cargo_metal').value, 10) || 0);
    const c = Math.max(0, parseInt(document.getElementById('cargo_carbon').value, 10) || 0);
    const s = Math.max(0, parseInt(document.getElementById('cargo_silicon').value, 10) || 0);
    const h = Math.max(0, parseInt(document.getElementById('cargo_helium3').value, 10) || 0);
    const totalUsed = m + c + s + h;

    badge.textContent = totalUsed.toLocaleString('tr-TR') + ' / ' + currentTotalCargoCap.toLocaleString('tr-TR');
    badge.style.color = (totalUsed > currentTotalCargoCap) ? '#f87171' : '#34d399';
}

function updateMissionRequirementBanner(shipCount, hasColonyShip, hasProbe, hasMiner, hasCombat) {
    const banner = document.getElementById('mission-req-banner');
    if (!banner) return;

    const mission = document.getElementById('mission_type').value;
    banner.classList.remove('warn', 'ok');

    if (shipCount <= 0) {
        banner.textContent = 'ℹ️ Görev gereksinimini görmek için filodan gemi seçin.';
        return;
    }

    let warning = '';
    let info = '';

    if (mission === 'colonize') {
        info = 'Gereksinim: En az 1x Koloni Gemisi ve boş hedef koordinat.';
        if (!hasColonyShip) warning = 'Koloni kurmak için en az 1 adet Koloni Gemisi seçmelisiniz.';
    } else if (mission === 'mining') {
        info = 'Gereksinim: En az 1x Maden veya Sondaj Gemisi.';
        if (!hasMiner) warning = 'Madencilik görevi için en az 1 adet Maden veya Sondaj Gemisi seçmelisiniz.';
    } else if (mission === 'espionage') {
        info = 'Gereksinim: En az 1x Casus Sondası ve kayıtlı bir koloni koordinatı.';
        if (!hasProbe) warning = 'Casusluk görevi için en az 1 adet Casus Sondası seçmelisiniz.';
    } else if (mission === 'attack') {
        info = 'Gereksinim: Saldırı gücü olan en az 1 savaş gemisi ve hedef koloni.';
        if (!hasCombat) warning = 'Saldırı görevi için saldırı gücü olan en az 1 savaş gemisi seçmelisiniz.';
    } else if (mission === 'pirate') {
        info = 'Gereksinim: Saldırı gücü olan en az 1 savaş gemisi.';
        if (!hasCombat) warning = 'Korsan baskını için saldırı gücü olan en az 1 savaş gemisi seçmelisiniz.';
    } else if (mission === 'deploy') {
        info = 'Gereksinim: Kendi kolonilerinizden farklı bir hedef koloni.';
    } else {
        info = 'Gereksinim: Herhangi bir gemi ile kaynak/filo aktarımı yapılabilir.';
    }

    if (warning !== '') {
        banner.classList.add('warn');
        banner.textContent = '⚠️ ' + warning;
    } else {
        banner.classList.add('ok');
        banner.textContent = '✅ ' + info;
    }
}

function toggleMissionPanels() {
    const m = document.getElementById('mission_type').value;
    document.getElementById('cargo-section').style.display   = (m === 'transport' || m === 'deploy' || m === 'colonize') ? 'block' : 'none';
    document.getElementById('pirate-section').style.display  = (m === 'pirate') ? 'block' : 'none';
    document.getElementById('anomaly-section').style.display = (m === 'anomaly_test') ? 'block' : 'none';
    updateTelemetry();
}

function updateTelemetry() {
    const tg = parseInt(document.getElementById('target_g').value, 10) || ORIGIN_G;
    const ts = parseInt(document.getElementById('target_s').value, 10) || ORIGIN_S;
    const { gx, gy, sectorNo: tp } = syncSectorFromXY();

    document.getElementById('grid-xy-preview').textContent = '→ Kare ' + gx + ':' + gy + ' (#' + tp + ')';

    let distance = 1;
    let baseSec = 12;
    if (ORIGIN_G !== tg) {
        distance = Math.abs(ORIGIN_G - tg) * 20;
        baseSec  = Math.abs(ORIGIN_G - tg) * 140 + 60;
    } else if (ORIGIN_S !== ts) {
        distance = Math.abs(ORIGIN_S - ts) * 5;
        baseSec  = Math.abs(ORIGIN_S - ts) * 12 + 20;
    } else {
        distance = Math.max(1, Math.ceil(Math.abs(ORIGIN_P - tp) / 4));
        baseSec  = Math.max(12, distance * 4 + 10);
    }

    const duration = Math.max(10, Math.round(baseSec / SPEED_MULT));

    let totAtt = 0, totDef = 0, totCargo = 0, totFuel = 0, shipCount = 0;
    let hasColonyShip = false, hasProbe = false, hasMiner = false, hasCombat = false;

    document.querySelectorAll('.ship-input').forEach(function(inp) {
        const q = Math.max(0, parseInt(inp.value, 10) || 0);
        if (q > 0) {
            const key  = inp.dataset.shipKey || '';
            const role = inp.dataset.role || '';
            const att  = parseInt(inp.dataset.att, 10) || 0;

            if (key === 'colony_ship') hasColonyShip = true;
            if (key === 'espionage_probe') hasProbe = true;
            if (role === 'mining') hasMiner = true;
            if (role === 'combat' || att > 0) hasCombat = true;

            shipCount += q;
            totAtt   += q * att;
            totDef   += q * parseInt(inp.dataset.def, 10);
            totCargo += q * parseInt(inp.dataset.cargo, 10);
            totFuel  += Math.ceil(q * parseInt(inp.dataset.fuel, 10) * (1 + (distance / 25)));
        }
    });

    currentTotalCargoCap = totCargo;
    currentFuelNeeded    = shipCount > 0 ? Math.max(1, totFuel) : 0;

    document.getElementById('tel-power').textContent = totAtt.toLocaleString('tr-TR') + ' / ' + totDef.toLocaleString('tr-TR');
    document.getElementById('tel-cargo').textContent = totCargo.toLocaleString('tr-TR');
    document.getElementById('tel-time').textContent  = shipCount > 0 ? formatHms(duration) : '00:00:00';
    document.getElementById('tel-fuel').textContent  = currentFuelNeeded + ' H3';
    updateCargoUsageBadge();
    updateMissionRequirementBanner(shipCount, hasColonyShip, hasProbe, hasMiner, hasCombat);
}

document.querySelectorAll('.ship-input, #target_g, #target_s, #target_x, #target_y').forEach(el => {
    el.addEventListener('input', updateTelemetry);
});
document.querySelectorAll('.cargo-input').forEach(el => {
    el.addEventListener('input', updateCargoUsageBadge);
});
toggleMissionPanels();
updateTelemetry();

(function() {
    const timers = document.querySelectorAll('.flt-timer[data-end]');
    if (!timers.length) return;

    const interval = setInterval(function() {
        const now = Math.floor(Date.now() / 1000);
        let arrived = false;
        timers.forEach(function(el) {
            const endTs = parseInt(el.getAttribute('data-end'), 10);
            const diff = endTs - now;
            if (diff <= 0) {
                el.textContent = '00:00:00';
                arrived = true;
            } else {
                el.textContent = formatHms(diff);
            }
        });
        if (arrived) {
            clearInterval(interval);
            setTimeout(function() { window.location.href = 'fleet.php'; }, 800);
        }
    }, 1000);
})();
</script>

    </main>
</div>
</body>
</html>