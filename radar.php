<?php
// radar.php - NovaSektör v2 Sektör & Galaksi Filo Radarı
require_once __DIR__ . '/includes/header.php';

$now = time();

// 1. Casusluk Teknolojisi (Seviye 5) kontrolü - doğrudan user_research tablosundan
$requiredEspionageLevel = 5;
$espionageLevel         = 0;

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stEsp = $pdo->prepare("SELECT level FROM user_research WHERE user_id = ? AND research_key = 'espionage_tech' LIMIT 1");
        $stEsp->execute([$userId]);
        $val = $stEsp->fetchColumn();
        if ($val !== false && is_numeric($val)) {
            $espionageLevel = (int)$val;
        }
    } catch (Throwable $e) {
        $espionageLevel = 0;
    }
}

$radarUnlocked = ($espionageLevel >= $requiredEspionageLevel);

// Seçili galaksi / sistem / görünüm
$selG    = isset($_GET['g']) ? max(1, min(9,  (int)$_GET['g'])) : (int)($planet['galaxy'] ?? 1);
$selS    = isset($_GET['s']) ? max(1, min(99, (int)$_GET['s'])) : (int)($planet['system'] ?? 1);
$selView = (isset($_GET['view']) && $_GET['view'] === 'galaxy') ? 'galaxy' : 'sector';

function radarPosToGrid(int $pos): array {
    $clamped = max(1, min(80, $pos));
    $idx     = $clamped - 1;
    $gx      = ($idx % 10) + 1;
    $gy      = intdiv($idx, 10) + 1;
    return [
        'pos'   => $clamped,
        'gx'    => $gx,
        'gy'    => $gy,
        'label' => $gx . ':' . $gy,
    ];
}

function radarFormatHms(int $sec): string {
    $s = max(0, $sec);
    $h = intdiv($s, 3600);
    $m = intdiv($s % 3600, 60);
    $r = $s % 60;
    return sprintf('%02d:%02d:%02d', $h, $m, $r);
}

function radarIsProductionAction(string $actionText): bool {
    $t = mb_strtolower($actionText, 'UTF-8');
    $prodKeywords = [
        'üretim', 'uretim', 'bina', 'madeni', 'santral', 'reaktör', 'reaktor',
        'fabrika', 'tersane', 'laboratuvar', 'araştırma', 'arastirma',
        'yükselt', 'yukselt', 'inşa', 'insa', 'kuyruk', 'beklemede'
    ];
    foreach ($prodKeywords as $kw) {
        if (mb_strpos($t, $kw, 0, 'UTF-8') !== false) {
            return true;
        }
    }
    return false;
}

$missionLabels = [
    'transport' => ['label' => 'Kargo Taşıma',        'icon' => '📦', 'color' => '#38bdf8'],
    'deploy'    => ['label' => 'Koloniye Konuşlandır', 'icon' => '⚓', 'color' => '#34d399'],
    'mining'    => ['label' => 'Asteroid Madeni',     'icon' => '⛏️', 'color' => '#fbbf24'],
    'pirate'    => ['label' => 'Korsan Baskını',      'icon' => '💥', 'color' => '#f97316'],
    'attack'    => ['label' => 'Koloni Saldırısı',    'icon' => '⚔️', 'color' => '#f87171'],
    'espionage' => ['label' => 'Casusluk Taraması',   'icon' => '🛰️', 'color' => '#a78bfa'],
    'colonize'  => ['label' => 'Koloni Kurma',        'icon' => '🪐', 'color' => '#2dd4bf'],
];

$galaxyCoords = [
    1 => ['x' => 210, 'y' => 185, 'name' => 'Galaksi 1', 'accent' => '#38bdf8'],
    2 => ['x' => 500, 'y' => 145, 'name' => 'Galaksi 2', 'accent' => '#fbbf24'],
    3 => ['x' => 790, 'y' => 185, 'name' => 'Galaksi 3', 'accent' => '#34d399'],
    4 => ['x' => 165, 'y' => 420, 'name' => 'Galaksi 4', 'accent' => '#a78bfa'],
    5 => ['x' => 500, 'y' => 415, 'name' => 'Galaksi 5', 'accent' => '#60a5fa'],
    6 => ['x' => 835, 'y' => 420, 'name' => 'Galaksi 6', 'accent' => '#f87171'],
    7 => ['x' => 235, 'y' => 645, 'name' => 'Galaksi 7', 'accent' => '#2dd4bf'],
    8 => ['x' => 500, 'y' => 675, 'name' => 'Galaksi 8', 'accent' => '#c084fc'],
    9 => ['x' => 765, 'y' => 645, 'name' => 'Galaksi 9', 'accent' => '#fb923c'],
];

$planetsInSystem   = [];
$allPlanets        = [];
$activeMissions    = [];
$logisticsMissions = [];
$commanderMovesRaw = [];

if ($radarUnlocked && isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmtSys = $pdo->prepare("
            SELECT id, user_id, planet_name, galaxy, system, position
            FROM planets
            WHERE galaxy = ? AND system = ?
            ORDER BY position ASC, id ASC
        ");
        $stmtSys->execute([$selG, $selS]);
        $planetsInSystem = $stmtSys->fetchAll();

        $stmtAll = $pdo->query("SELECT id, user_id, planet_name, galaxy, system, position FROM planets");
        $allPlanets = $stmtAll ? $stmtAll->fetchAll() : [];

        $stmtFleet = $pdo->prepare("
            SELECT m.*,
                   op.galaxy AS orig_g, op.system AS orig_s, op.position AS orig_p, op.planet_name AS orig_name,
                   u.username AS owner_name
            FROM fleet_missions m
            LEFT JOIN planets op ON op.id = m.origin_planet_id
            LEFT JOIN users u ON u.id = m.user_id
            WHERE m.status = 'traveling'
            ORDER BY m.arrival_time ASC
        ");
        $stmtFleet->execute();
        $activeMissions = $stmtFleet->fetchAll();

        $stmtLogM = $pdo->prepare("
            SELECT lm.*,
                   po.galaxy AS orig_g, po.system AS orig_s, po.position AS orig_p, po.planet_name AS orig_name,
                   pt.galaxy AS targ_g, pt.system AS targ_s, pt.position AS targ_p, pt.planet_name AS targ_name,
                   u.username AS owner_name
            FROM logistics_missions lm
            LEFT JOIN planets po ON po.id = lm.origin_planet_id
            LEFT JOIN planets pt ON pt.id = lm.target_planet_id
            LEFT JOIN users u ON u.id = lm.user_id
            WHERE lm.status IN ('going', 'returning')
            ORDER BY lm.arrival_time ASC
        ");
        $stmtLogM->execute();
        $logisticsMissions = $stmtLogM->fetchAll();

        $stmtMoves = $pdo->query("
            SELECT b.user_id, b.last_action, b.last_tick_at, u.username,
                   (SELECT CONCAT('[', p.galaxy, ':', p.system, ':', p.position, '] ', p.planet_name)
                    FROM planets p WHERE p.user_id = b.user_id ORDER BY p.id ASC LIMIT 1) AS home_coord
            FROM ai_bots b
            JOIN users u ON u.id = b.user_id
            WHERE b.last_tick_at > 0 AND b.last_action IS NOT NULL AND b.last_action <> ''
            ORDER BY b.last_tick_at DESC
            LIMIT 40
        ");
        $commanderMovesRaw = $stmtMoves ? $stmtMoves->fetchAll() : [];
    } catch (Throwable $e) {
        $planetsInSystem   = [];
        $allPlanets        = [];
        $activeMissions    = [];
        $logisticsMissions = [];
        $commanderMovesRaw = [];
    }
}

$planetByPos = [];
foreach ($planetsInSystem as $pl) {
    $grid = radarPosToGrid((int)$pl['position']);
    $planetByPos[$grid['pos']][] = [
        'id'      => (int)$pl['id'],
        'name'    => (string)$pl['planet_name'],
        'is_mine' => ((int)$pl['user_id'] === $userId),
        'grid'    => $grid['label'],
    ];
}

$galaxyStats = [];
for ($g = 1; $g <= 9; $g++) {
    $galaxyStats[$g] = ['mine_planets' => 0, 'other_planets' => 0, 'fleets' => 0];
}
foreach ($allPlanets as $ap) {
    $ag = max(1, min(9, (int)($ap['galaxy'] ?? 1)));
    if ((int)($ap['user_id'] ?? 0) === $userId) {
        $galaxyStats[$ag]['mine_planets']++;
    } else {
        $galaxyStats[$ag]['other_planets']++;
    }
}

$formattedMissions = [];
foreach ($activeMissions as $m) {
    $isMine = ((int)$m['user_id'] === $userId);
    $mType  = (string)($m['mission_type'] ?? 'transport');
    $mInfo  = $missionLabels[$mType] ?? ['label' => $mType, 'icon' => '🛸', 'color' => '#94a3b8'];

    $tg    = max(1, min(9, (int)($m['target_galaxy'] ?? $selG)));
    $ts    = max(1, min(99, (int)($m['target_system'] ?? $selS)));
    $tp    = (int)($m['target_position'] ?? 1);
    $tGrid = radarPosToGrid($tp);

    $og    = isset($m['orig_g']) && $m['orig_g'] !== null ? max(1, min(9, (int)$m['orig_g'])) : $tg;
    $os    = isset($m['orig_s']) && $m['orig_s'] !== null ? max(1, min(99, (int)$m['orig_s'])) : $ts;
    $op    = isset($m['orig_p']) && $m['orig_p'] !== null ? (int)$m['orig_p'] : 1;
    $oGrid = radarPosToGrid($op);

    $galaxyStats[$tg]['fleets']++;

    $arrivalTs = (int)($m['arrival_time'] ?? ($now + 60));
    $remSec    = max(0, $arrivalTs - $now);
    $startTs   = $arrivalTs - max(15, ($remSec > 0 ? (int)ceil($remSec * 1.4) : 30));

    $ownerName = trim((string)($m['owner_name'] ?? ''));
    if ($ownerName === '') {
        $ownerName = $isMine ? ($_SESSION['username'] ?? 'Kaptan') : 'Bilinmeyen Kaptan';
    }

    $formattedMissions[] = [
        'id'            => (int)$m['id'],
        'is_mine'       => $isMine,
        'owner_name'    => $ownerName,
        'category'      => $isMine ? 'mine' : 'others',
        'mission_label' => $mInfo['label'],
        'mission_icon'  => $mInfo['icon'],
        'mission_color' => $mInfo['color'],
        'orig_name'     => (string)($m['orig_name'] ?? 'Bilinmeyen Gezegen'),
        'targ_name'     => (string)($m['targ_name'] ?? 'Hedef Koordinat'),
        'orig_coord'    => "[{$og}:{$os}] Kare {$oGrid['label']}",
        'orig_g'        => $og,
        'orig_gx'       => $oGrid['gx'],
        'orig_gy'       => $oGrid['gy'],
        'targ_coord'    => "[{$tg}:{$ts}] Kare {$tGrid['label']}",
        'targ_g'        => $tg,
        'targ_s'        => $ts,
        'targ_pos'      => $tGrid['pos'],
        'targ_gx'       => $tGrid['gx'],
        'targ_gy'       => $tGrid['gy'],
        'start_time'    => $startTs,
        'arrival_time'  => $arrivalTs,
        'remaining_sec' => $remSec,
        'same_system'   => ($og === $selG && $os === $selS && $tg === $selG && $ts === $selS),
        'inter_galaxy'  => ($og !== $tg),
    ];
}

foreach ($logisticsMissions as $lm) {
    $isMine   = ((int)$lm['user_id'] === $userId);
    $isReturn = (($lm['status'] ?? 'going') === 'returning');

    $pOrigName = (string)($lm['orig_name'] ?? ('Gezegen #' . (int)$lm['origin_planet_id']));
    $pTargName = (string)($lm['targ_name'] ?? ('Gezegen #' . (int)$lm['target_planet_id']));

    $pOg = max(1, min(9,  (int)($lm['orig_g'] ?? $selG)));
    $pOs = max(1, min(99, (int)($lm['orig_s'] ?? $selS)));
    $pOp = (int)($lm['orig_p'] ?? 1);

    $pTg = max(1, min(9,  (int)($lm['targ_g'] ?? $pOg)));
    $pTs = max(1, min(99, (int)($lm['targ_s'] ?? $pOs)));
    $pTp = (int)($lm['targ_p'] ?? 1);

    $fromName = $isReturn ? $pTargName : $pOrigName;
    $fromG    = $isReturn ? $pTg : $pOg;
    $fromS    = $isReturn ? $pTs : $pOs;
    $fromP    = $isReturn ? $pTp : $pOp;

    $toName = $isReturn ? $pOrigName : $pTargName;
    $toG    = $isReturn ? $pOg : $pTg;
    $toS    = $isReturn ? $pOs : $pTs;
    $toP    = $isReturn ? $pOp : $pTp;

    $fGrid = radarPosToGrid($fromP);
    $tGrid = radarPosToGrid($toP);

    $galaxyStats[$toG]['fleets']++;

    $arrivalTs = (int)($lm['arrival_time'] ?? ($now + 30));
    $remSec    = max(0, $arrivalTs - $now);
    $legDur    = max(10, (int)($lm['leg_duration'] ?? 30));
    $startTs   = $arrivalTs - $legDur;

    $ownerName = trim((string)($lm['owner_name'] ?? ''));
    if ($ownerName === '') {
        $ownerName = $isMine ? ($_SESSION['username'] ?? 'Kaptan') : 'Bilinmeyen Kaptan';
    }

    $formattedMissions[] = [
        'id'            => 1000000000 + (int)$lm['id'],
        'is_mine'       => $isMine,
        'owner_name'    => $ownerName,
        'category'      => $isMine ? 'mine' : 'others',
        'mission_label' => $isReturn ? 'Lojistik Konvoyu (Dönüş)' : 'Lojistik Konvoyu (Gidiş)',
        'mission_icon'  => $isReturn ? '↩️' : '🚚',
        'mission_color' => $isReturn ? '#fbbf24' : '#38bdf8',
        'orig_name'     => $fromName,
        'targ_name'     => $toName,
        'orig_coord'    => "[{$fromG}:{$fromS}] Kare {$fGrid['label']}",
        'orig_g'        => $fromG,
        'orig_gx'       => $fGrid['gx'],
        'orig_gy'       => $fGrid['gy'],
        'targ_coord'    => "[{$toG}:{$toS}] Kare {$tGrid['label']}",
        'targ_g'        => $toG,
        'targ_s'        => $toS,
        'targ_pos'      => $tGrid['pos'],
        'targ_gx'       => $tGrid['gx'],
        'targ_gy'       => $tGrid['gy'],
        'start_time'    => $startTs,
        'arrival_time'  => $arrivalTs,
        'remaining_sec' => $remSec,
        'same_system'   => ($fromG === $selG && $fromS === $selS && $toG === $selG && $toS === $selS),
        'inter_galaxy'  => ($fromG !== $toG),
    ];
}

usort($formattedMissions, fn($a, $b) => ($a['arrival_time'] <=> $b['arrival_time']));

$recentGalaxyFeed = [];
foreach ($formattedMissions as $fm) {
    $recentGalaxyFeed[] = [
        'time_label' => 'Varış: ' . radarFormatHms($fm['remaining_sec']),
        'sort_ts'    => $now - max(0, 3600 - $fm['remaining_sec']),
        'icon'       => $fm['mission_icon'],
        'color'      => $fm['mission_color'],
        'title'      => $fm['owner_name'] . ' — ' . $fm['mission_label'],
        'detail'     => $fm['orig_coord'] . ' → ' . $fm['targ_coord'],
    ];
}
foreach ($commanderMovesRaw as $cm) {
    $actionText = trim((string)($cm['last_action'] ?? ''));
    if ($actionText === '' || radarIsProductionAction($actionText)) {
        continue;
    }
    $tickTs = (int)($cm['last_tick_at'] ?? 0);
    $recentGalaxyFeed[] = [
        'time_label' => date('H:i:s', $tickTs),
        'sort_ts'    => $tickTs,
        'icon'       => '🛸',
        'color'      => '#38bdf8',
        'title'      => (string)$cm['username'] . (!empty($cm['home_coord']) ? ' (' . $cm['home_coord'] . ')' : ''),
        'detail'     => $actionText,
    ];
}
usort($recentGalaxyFeed, fn($a, $b) => ($b['sort_ts'] <=> $a['sort_ts']));
$recentGalaxyFeed = array_slice($recentGalaxyFeed, 0, 20);
?>

<style>
    .radar-top { background: #0f172a; border: 1px solid #1e293b; border-radius: 10px; padding: 14px 18px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .radar-btn { background: #2563eb; color: #fff; border: none; border-radius: 6px; padding: 7px 12px; font-size: 12px; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
    .radar-btn:hover { background: #3b82f6; }
    .radar-btn.ghost { background: #1e293b; color: #cbd5e1; border: 1px solid #334155; }
    .radar-btn.ghost.active { background: rgba(56,189,248,0.16); border-color: #38bdf8; color: #38bdf8; }
    .radar-inp { background: #090d16; border: 1px solid #334155; color: #f8fafc; border-radius: 6px; padding: 6px 9px; font-size: 12px; }
    .radar-grid-main { display: grid; grid-template-columns: 1.65fr 1fr; gap: 16px; }
    @media (max-width: 1020px) { .radar-grid-main { grid-template-columns: 1fr; } }
    .radar-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 10px; padding: 15px; }
    .radar-stage { position: relative; background: #060911; border: 1px solid #1e293b; border-radius: 8px; padding: 8px; overflow: hidden; }
    .radar-sector-grid { position: relative; z-index: 2; display: grid; grid-template-columns: repeat(10, 1fr); gap: 5px; }
    @media (max-width: 720px) { .radar-sector-grid { grid-template-columns: repeat(5, 1fr); .radar-svg-overlay { display: none; } } }
    .radar-cell { min-height: 66px; background: rgba(15,23,42,0.75); border: 1px solid #334155; border-radius: 6px; padding: 5px; color: #e2e8f0; cursor: pointer; text-align: left; display: flex; flex-direction: column; justify-content: space-between; gap: 3px; }
    .radar-cell:hover { border-color: #38bdf8; }
    .radar-cell.selected { border-color: #fbbf24; }
    .radar-pill-sm { font-size: 10px; font-weight: 700; padding: 2px 5px; border-radius: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .r-p-mine { background: rgba(52,211,153,0.18); color: #34d399; }
    .r-p-other { background: rgba(148,163,184,0.18); color: #cbd5e1; }
    .r-p-fleet { background: rgba(56,189,248,0.2); color: #38bdf8; }
    .r-p-enemy { background: rgba(248,113,113,0.22); color: #fca5a5; }
    .radar-svg-overlay { position: absolute; inset: 8px; width: calc(100% - 16px); height: calc(100% - 16px); z-index: 3; pointer-events: none; }
    .radar-galaxy-svg { width: 100%; height: auto; min-height: 420px; display: block; background: #050810; border: 1px solid #1e293b; border-radius: 8px; }
    .radar-m-list { display: flex; flex-direction: column; gap: 8px; max-height: 420px; overflow-y: auto; margin-top: 10px; }
    .radar-m-item { background: #090d16; border: 1px solid #1e293b; border-left: 3px solid #38bdf8; border-radius: 7px; padding: 9px 11px; font-size: 12px; cursor: pointer; }
    .radar-timer { background: #0f172a; border: 1px solid #334155; color: #38bdf8; padding: 2px 7px; border-radius: 5px; font-weight: 700; font-size: 11px; font-variant-numeric: tabular-nums; }
    .radar-lock-box { max-width: 580px; margin: 36px auto; background: #0f172a; border: 1px solid rgba(248,113,113,0.45); border-radius: 12px; padding: 24px; text-align: center; }
    .radar-feed-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 8px; margin-top: 10px; max-height: 260px; overflow-y: auto; }
    .radar-feed-card { background: #090d16; border: 1px solid #1e293b; border-left: 3px solid #38bdf8; border-radius: 7px; padding: 8px 10px; font-size: 11.5px; }
</style>

<?php if (!$radarUnlocked): ?>
    <div class="radar-lock-box">
        <div style="color:#fca5a5;font-weight:700;margin-bottom:8px;">🔒 Casusluk Teknolojisi Seviye 5 Gerekli</div>
        <h2 style="margin:0 0 8px 0;">Radar Sensörleri Kilitli</h2>
        <p style="color:#94a3b8;font-size:13px;margin:0 0 14px 0;">
            Mevcut Casusluk Teknolojisi seviyen: <strong><?php echo $espionageLevel; ?> / 5</strong>.
        </p>
        <a href="research.php" class="radar-btn">Araştırmalara Dön</a>
    </div>
<?php else: ?>
    <div class="radar-top">
        <div>
            <h2 style="margin:0;font-size:18px;">🛰️ Filo Radarı <span style="font-size:12px;color:#38bdf8;">[<?php echo $selG; ?>:<?php echo $selS; ?>]</span></h2>
            <div style="font-size:12px;color:#94a3b8;">Casusluk Teknolojisi: Sv.<?php echo $espionageLevel; ?> · Aktif filo seferleri & son 20 hareket açık</div>
        </div>
        <form method="GET" action="radar.php" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <button type="button" class="radar-btn ghost <?php echo $selView === 'sector' ? 'active' : ''; ?>" id="b-sector" onclick="radarSetView('sector')">Sektör</button>
            <button type="button" class="radar-btn ghost <?php echo $selView === 'galaxy' ? 'active' : ''; ?>" id="b-galaxy" onclick="radarSetView('galaxy')">Galaksi (1-9)</button>
            <input type="hidden" name="view" id="v-inp" value="<?php echo htmlspecialchars($selView); ?>">
            <input type="number" name="g" class="radar-inp" min="1" max="9" value="<?php echo $selG; ?>" style="width:60px;">
            <input type="number" name="s" class="radar-inp" min="1" max="99" value="<?php echo $selS; ?>" style="width:68px;">
            <button type="submit" class="radar-btn">Tara</button>
            <a href="overview.php" class="radar-btn ghost">Üs</a>
        </form>
    </div>

    <div class="radar-grid-main">
        <div class="radar-card">
            <div id="p-sector" style="display:<?php echo $selView === 'sector' ? 'block' : 'none'; ?>;">
                <div class="radar-stage">
                    <svg class="radar-svg-overlay" viewBox="0 0 1000 800" preserveAspectRatio="none">
                        <defs>
                            <marker id="ar-mine" markerWidth="8" markerHeight="8" refX="6" refY="3" orient="auto">
                                <path d="M0,0 L7,3 L0,6 Z" fill="#38bdf8" />
                            </marker>
                            <marker id="ar-other" markerWidth="8" markerHeight="8" refX="6" refY="3" orient="auto">
                                <path d="M0,0 L7,3 L0,6 Z" fill="#f87171" />
                            </marker>
                        </defs>
                        <g id="sector-routes"></g>
                    </svg>

                    <div class="radar-sector-grid" id="sector-grid">
                        <?php for ($pos = 1; $pos <= 80; $pos++):
                            $grid = radarPosToGrid($pos);
                            $pl   = $planetByPos[$pos] ?? [];
                            $fl   = array_values(array_filter($formattedMissions, fn($m) => $m['targ_g'] === $selG && $m['targ_s'] === $selS && $m['targ_pos'] === $pos));
                            $hasMinePl = !empty(array_filter($pl, fn($x) => $x['is_mine']));
                            $hasOtherF = !empty(array_filter($fl, fn($x) => !$x['is_mine']));
                        ?>
                            <button type="button" class="radar-cell <?php echo $pos === 1 ? 'selected' : ''; ?>" data-pos="<?php echo $pos; ?>" onclick="radarPickCell(<?php echo $pos; ?>)">
                                <div style="font-size:10px;color:#94a3b8;display:flex;justify-content:space-between;">
                                    <span><?php echo $grid['label']; ?></span><span>#<?php echo $pos; ?></span>
                                </div>
                                <?php if (!empty($pl)): ?>
                                    <div class="radar-pill-sm <?php echo $hasMinePl ? 'r-p-mine' : 'r-p-other'; ?>"><?php echo htmlspecialchars($pl[0]['name']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($fl)): ?>
                                    <div class="radar-pill-sm <?php echo $hasOtherF ? 'r-p-enemy' : 'r-p-fleet'; ?>"><?php echo $fl[0]['mission_icon'] . ' ' . count($fl); ?> Filo</div>
                                <?php endif; ?>
                            </button>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <div id="p-galaxy" style="display:<?php echo $selView === 'galaxy' ? 'block' : 'none'; ?>;">
                <svg class="radar-galaxy-svg" viewBox="0 0 1000 800" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <marker id="gar-mine" markerWidth="9" markerHeight="9" refX="7" refY="3.5" orient="auto">
                            <path d="M0,0 L8,3.5 L0,7 Z" fill="#38bdf8" />
                        </marker>
                        <marker id="gar-other" markerWidth="9" markerHeight="9" refX="7" refY="3.5" orient="auto">
                            <path d="M0,0 L8,3.5 L0,7 Z" fill="#f87171" />
                        </marker>
                    </defs>
                    <g id="galaxy-routes"></g>
                    <?php for ($g = 1; $g <= 9; $g++):
                        $gc = $galaxyCoords[$g];
                        $st = $galaxyStats[$g];
                    ?>
                        <g style="cursor:pointer;" onclick="radarPickGalaxy(<?php echo $g; ?>)">
                            <circle cx="<?php echo $gc['x']; ?>" cy="<?php echo $gc['y']; ?>" r="46" fill="#0f172a" stroke="<?php echo $gc['accent']; ?>" stroke-width="2.5" />
                            <text x="<?php echo $gc['x']; ?>" y="<?php echo $gc['y'] + 4; ?>" text-anchor="middle" fill="#f8fafc" font-size="15" font-weight="700">G<?php echo $g; ?></text>
                            <text x="<?php echo $gc['x']; ?>" y="<?php echo $gc['y'] + 64; ?>" text-anchor="middle" fill="#94a3b8" font-size="12">Filo: <?php echo $st['fleets']; ?></text>
                        </g>
                    <?php endfor; ?>
                </svg>
            </div>

            <div style="margin-top:14px;border-top:1px solid #1e293b;padding-top:12px;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <strong style="font-size:13px;color:#f1f5f9;">📡 Galaksideki Son 20 Hareket</strong>
                    <span style="font-size:11px;color:#94a3b8;">Filo & Sefer Akışı (<?php echo count($recentGalaxyFeed); ?>/20)</span>
                </div>
                <?php if (empty($recentGalaxyFeed)): ?>
                    <div style="color:#94a3b8;font-size:12px;margin-top:8px;">Şu anda galakside kayıtlı filo veya sefer hareketi yok.</div>
                <?php else: ?>
                    <div class="radar-feed-grid">
                        <?php foreach ($recentGalaxyFeed as $feed): ?>
                            <div class="radar-feed-card" style="border-left-color:<?php echo htmlspecialchars($feed['color']); ?>;">
                                <div style="display:flex;justify-content:space-between;gap:6px;align-items:center;">
                                    <strong style="color:#f8fafc;"><?php echo $feed['icon'] . ' ' . htmlspecialchars($feed['title']); ?></strong>
                                    <span style="color:#94a3b8;font-size:10.5px;white-space:nowrap;"><?php echo htmlspecialchars($feed['time_label']); ?></span>
                                </div>
                                <div style="color:#cbd5e1;margin-top:3px;"><?php echo htmlspecialchars($feed['detail']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="radar-card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;">
                <strong>Aktif Hareketler</strong>
                <div style="display:flex;gap:4px;">
                    <button type="button" class="radar-btn ghost active" data-f="all" onclick="radarSetF('all', this)">Tümü</button>
                    <button type="button" class="radar-btn ghost" data-f="mine" onclick="radarSetF('mine', this)">Benim</button>
                    <button type="button" class="radar-btn ghost" data-f="others" onclick="radarSetF('others', this)">Diğerleri</button>
                </div>
            </div>

            <div id="info-box" style="background:#090d16;border:1px solid #1e293b;border-radius:8px;padding:10px;margin-top:10px;font-size:12px;line-height:1.5;"></div>

            <div class="radar-m-list" id="m-list">
                <?php foreach ($formattedMissions as $fm): ?>
                    <div class="radar-m-item" data-cat="<?php echo $fm['category']; ?>" style="border-left-color:<?php echo $fm['mission_color']; ?>;" onclick="radarFocusM(<?php echo $fm['id']; ?>)">
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <strong><?php echo $fm['mission_icon'] . ' ' . htmlspecialchars($fm['mission_label']); ?></strong>
                            <span class="radar-timer" data-end="<?php echo $fm['arrival_time']; ?>"><?php echo radarFormatHms($fm['remaining_sec']); ?></span>
                        </div>
                        <div style="color:#cbd5e1;font-size:11px;margin-top:2px;">
                            Kaptan: <strong><?php echo htmlspecialchars($fm['owner_name']); ?></strong>
                        </div>
                        <div style="color:#94a3b8;font-size:11px;margin-top:2px;">
                            <?php echo htmlspecialchars($fm['orig_coord']); ?> → <strong><?php echo htmlspecialchars($fm['targ_coord']); ?></strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <script>
    const G_SEL = <?php echo $selG; ?>;
    const S_SEL = <?php echo $selS; ?>;
    const PLANETS = <?php echo json_encode($planetByPos, JSON_UNESCAPED_UNICODE); ?>;
    const MISSIONS = <?php echo json_encode($formattedMissions, JSON_UNESCAPED_UNICODE); ?>;
    const G_COORDS = <?php echo json_encode($galaxyCoords, JSON_UNESCAPED_UNICODE); ?>;
    const G_STATS = <?php echo json_encode($galaxyStats, JSON_UNESCAPED_UNICODE); ?>;
    let radarFilterMode = 'all';

    function radarEscape(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function radarFmt(sec) {
        const s = Math.max(0, Math.floor(sec));
        return String(Math.floor(s / 3600)).padStart(2, '0') + ':' + String(Math.floor((s % 3600) / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    }

    function radarSetView(v) {
        document.getElementById('p-sector').style.display = v === 'sector' ? 'block' : 'none';
        document.getElementById('p-galaxy').style.display = v === 'galaxy' ? 'block' : 'none';
        document.getElementById('b-sector').classList.toggle('active', v === 'sector');
        document.getElementById('b-galaxy').classList.toggle('active', v === 'galaxy');
        document.getElementById('v-inp').value = v;
        radarDraw();
    }

    function radarPickCell(pos) {
        document.querySelectorAll('.radar-cell').forEach(c => c.classList.toggle('selected', parseInt(c.dataset.pos, 10) === pos));
        const pl = PLANETS[pos] || [];
        document.getElementById('info-box').innerHTML = '<strong>[' + G_SEL + ':' + S_SEL + '] #' + pos + '</strong><br>' + (pl.length ? pl.map(p => radarEscape(p.name)).join(', ') : 'Boş kare');
    }

    function radarPickGalaxy(g) {
        const st = G_STATS[g] || { mine_planets: 0, other_planets: 0, fleets: 0 };
        document.getElementById('info-box').innerHTML = '<strong>Galaksi ' + g + '</strong> · Filo: ' + st.fleets + ' · Koloni: ' + st.mine_planets + ' / ' + st.other_planets + '<br><a href="radar.php?g=' + g + '&s=1&view=sector" class="radar-btn" style="margin-top:6px;padding:4px 8px;font-size:11px;">Sisteme Git</a>';
    }

    function radarFocusM(id) {
        const m = MISSIONS.find(x => x.id === id);
        if (!m) return;

        document.getElementById('info-box').innerHTML =
            '<div><strong>' + radarEscape(m.mission_icon) + ' ' + radarEscape(m.mission_label) + '</strong></div>' +
            '<div style="color:#38bdf8;margin-top:2px;">Kaptan: <strong>' + radarEscape(m.owner_name) + '</strong>' + (m.is_mine ? ' <span style="color:#34d399;">(Siz)</span>' : '') + '</div>' +
            '<div style="color:#cbd5e1;margin-top:4px;">Çıkış: <strong>' + radarEscape(m.orig_name) + '</strong> <span style="color:#94a3b8;">' + radarEscape(m.orig_coord) + '</span></div>' +
            '<div style="color:#cbd5e1;">Hedef: <strong>' + radarEscape(m.targ_name) + '</strong> <span style="color:#94a3b8;">' + radarEscape(m.targ_coord) + '</span></div>';

        if (m.inter_galaxy) {
            radarSetView('galaxy');
        } else {
            radarSetView('sector');
            document.querySelectorAll('.radar-cell').forEach(c => c.classList.toggle('selected', parseInt(c.dataset.pos, 10) === m.targ_pos));
        }
    }

    function radarSetF(f, btn) {
        radarFilterMode = f;
        document.querySelectorAll('[data-f]').forEach(b => b.classList.toggle('active', b === btn));
        document.querySelectorAll('.radar-m-item').forEach(el => {
            el.style.display = (f === 'all' || el.dataset.cat === f) ? 'block' : 'none';
        });
        radarDraw();
    }

    function radarDraw() {
        const now = Math.floor(Date.now() / 1000);
        const sLayer = document.getElementById('sector-routes');
        const gLayer = document.getElementById('galaxy-routes');
        if (sLayer) sLayer.innerHTML = '';
        if (gLayer) gLayer.innerHTML = '';

        MISSIONS.forEach(m => {
            if (radarFilterMode !== 'all' && radarFilterMode !== m.category) return;
            const color = m.is_mine ? '#38bdf8' : '#f87171';
            const span = Math.max(1, m.arrival_time - m.start_time);
            const prog = Math.max(0.05, Math.min(0.95, (now - m.start_time) / span));

            if (m.same_system && sLayer) {
                const x1 = ((m.orig_gx - 0.5) / 10) * 1000, y1 = ((m.orig_gy - 0.5) / 8) * 800;
                const x2 = ((m.targ_gx - 0.5) / 10) * 1000, y2 = ((m.targ_gy - 0.5) / 8) * 800;
                const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                line.setAttribute('x1', x1); line.setAttribute('y1', y1); line.setAttribute('x2', x2); line.setAttribute('y2', y2);
                line.setAttribute('stroke', color); line.setAttribute('stroke-width', '3'); line.setAttribute('stroke-dasharray', '7 5');
                line.setAttribute('marker-end', m.is_mine ? 'url(#ar-mine)' : 'url(#ar-other)');
                sLayer.appendChild(line);

                const cx = x1 + (x2 - x1) * prog, cy = y1 + (y2 - y1) * prog;
                const ang = (Math.atan2(y2 - y1, x2 - x1) * 180) / Math.PI;
                const ship = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
                ship.setAttribute('points', '10,0 -7,-6 -3,0 -7,6');
                ship.setAttribute('fill', '#f8fafc'); ship.setAttribute('stroke', color); ship.setAttribute('stroke-width', '2');
                ship.setAttribute('transform', 'translate(' + cx.toFixed(1) + ',' + cy.toFixed(1) + ') rotate(' + ang.toFixed(1) + ')');
                sLayer.appendChild(ship);
            }

            if (m.inter_galaxy && gLayer && G_COORDS[m.orig_g] && G_COORDS[m.targ_g]) {
                const a = G_COORDS[m.orig_g], b = G_COORDS[m.targ_g];
                const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                line.setAttribute('x1', a.x); line.setAttribute('y1', a.y); line.setAttribute('x2', b.x); line.setAttribute('y2', b.y);
                line.setAttribute('stroke', color); line.setAttribute('stroke-width', '3.5'); line.setAttribute('stroke-dasharray', '9 6');
                line.setAttribute('marker-end', m.is_mine ? 'url(#gar-mine)' : 'url(#gar-other)');
                gLayer.appendChild(line);

                const gx = a.x + (b.x - a.x) * prog, gy = a.y + (b.y - a.y) * prog;
                const gang = (Math.atan2(b.y - a.y, b.x - a.x) * 180) / Math.PI;
                const gShip = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
                gShip.setAttribute('points', '13,0 -9,-7 -4,0 -9,7');
                gShip.setAttribute('fill', '#f8fafc'); gShip.setAttribute('stroke', color); gShip.setAttribute('stroke-width', '2.2');
                gShip.setAttribute('transform', 'translate(' + gx.toFixed(1) + ',' + gy.toFixed(1) + ') rotate(' + gang.toFixed(1) + ')');
                gLayer.appendChild(gShip);
            }
        });
    }

    radarPickCell(1);
    radarDraw();
    setInterval(() => {
        const now = Math.floor(Date.now() / 1000);
        document.querySelectorAll('.radar-timer[data-end]').forEach(el => {
            el.textContent = radarFmt(parseInt(el.getAttribute('data-end'), 10) - now);
        });
        radarDraw();
    }, 1000);
    </script>
<?php endif; ?>

<?php
if (is_file(__DIR__ . '/includes/footer.php')) {
    require_once __DIR__ . '/includes/footer.php';
} else {
    echo '</main></div></body></html>';
}