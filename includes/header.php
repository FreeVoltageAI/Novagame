<?php
// includes/header.php - NovaSektör v2 Hafif Çekirdek Tetikleyici ve Üst Kontrol Paneli

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../core/SchemaManager.php';
require_once __DIR__ . '/../core/EconomyEngine.php';
require_once __DIR__ . '/../core/BuildEngine.php';
require_once __DIR__ . '/../core/TechShipEngine.php';
require_once __DIR__ . '/../core/QueueEngine.php';
require_once __DIR__ . '/../core/FleetCombatEngine.php';
require_once __DIR__ . '/../core/PirateRaidEngine.php';

$hasLogisticsEngine = false;
$logisticsPath = __DIR__ . '/../core/LogisticsEngine.php';
if (is_file($logisticsPath)) {
    require_once $logisticsPath;
    $hasLogisticsEngine = class_exists('LogisticsEngine');
}

// =========================================================================
// === [OTURUM & ŞEMA BAŞLATMA] BAŞLANGICI ===
// =========================================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$schemaManager = new SchemaManager($pdo);
$schemaManager->ensureSchema();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
// =========================================================================
// === [OTURUM & ŞEMA BAŞLATMA] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [KOLONİ DEĞİŞTİRME] BAŞLANGICI ===
// =========================================================================
if (isset($_GET['switch_planet'])) {
    $reqPid = (int)$_GET['switch_planet'];
    $stmtCheck = $pdo->prepare("SELECT id FROM planets WHERE id = ? AND user_id = ?");
    $stmtCheck->execute([$reqPid, $userId]);
    if ($stmtCheck->fetch()) {
        $_SESSION['planet_id'] = $reqPid;
        $cleanUrl = strtok($_SERVER['REQUEST_URI'], '?');
        header("Location: " . $cleanUrl);
        exit;
    }
}
// =========================================================================
// === [KOLONİ DEĞİŞTİRME] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [HEADER IKON & ZAMAN COZUCU] BAŞLANGICI ===
// =========================================================================
if (!function_exists('renderHeaderIcon')) {
    function renderHeaderIcon(string $iconFile, string $alt, string $emojiFallback, int $size = 18): string {
        $clean = basename(trim($iconFile));
        if ($clean !== '' && !str_ends_with(strtolower($clean), '.png')) {
            $clean .= '.png';
        }

        $targetRel = 'assets/icons/' . $clean;
        if ($clean !== '' && is_file(__DIR__ . '/../' . $targetRel)) {
            return '<img src="' . htmlspecialchars($targetRel) . '" alt="' . htmlspecialchars($alt) . '" '
                 . 'style="width:' . $size . 'px;height:' . $size . 'px;object-fit:contain;vertical-align:middle;flex-shrink:0;">';
        }

        $missingRel = 'assets/icons/eksik.png';
        if (is_file(__DIR__ . '/../' . $missingRel)) {
            return '<img src="' . htmlspecialchars($missingRel) . '" alt="' . htmlspecialchars($alt) . '" '
                 . 'title="' . htmlspecialchars($alt . ' (eksik.png)') . '" '
                 . 'style="width:' . $size . 'px;height:' . $size . 'px;object-fit:contain;vertical-align:middle;flex-shrink:0;">';
        }

        return '<span>' . $emojiFallback . '</span>';
    }
}

if (!function_exists('formatDurationHms')) {
    function formatDurationHms(int $seconds): string {
        $sec   = max(0, $seconds);
        $hours = intdiv($sec, 3600);
        $mins  = intdiv($sec % 3600, 60);
        $remS  = $sec % 60;
        return sprintf('%02d:%02d:%02d', $hours, $mins, $remS);
    }
}
// =========================================================================
// === [HEADER IKON & ZAMAN COZUCU] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [V2 MOTORLARININ ÇALIŞTIRILMASI] BAŞLANGICI ===
// =========================================================================
$economyEngine  = new EconomyEngine($pdo);
$buildEngine    = new BuildEngine($pdo);
$techShipEngine = new TechShipEngine($pdo);
$queueEngine    = new QueueEngine($pdo, $buildEngine, $techShipEngine);
$fleetEngine    = new FleetCombatEngine($pdo, $economyEngine, $techShipEngine);
$pirateEngine   = new PirateRaidEngine($pdo, $economyEngine, $buildEngine, $techShipEngine);

$logisticsEngine = null;
if ($hasLogisticsEngine) {
    try {
        $logisticsEngine = new LogisticsEngine($pdo, $economyEngine, $fleetEngine, $techShipEngine);
    } catch (Throwable $e) {
        $logisticsEngine = null;
    }
}

// Kullanıcının rolünü getir (Admin menüsü için)
$stmtUserRole = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
$stmtUserRole->execute([$userId]);
$userRole = (string)($stmtUserRole->fetchColumn() ?: 'player');
$_SESSION['role'] = $userRole;

// Kullanıcının tüm kolonilerini getir
$stmtPlanets = $pdo->prepare("SELECT * FROM planets WHERE user_id = ? ORDER BY id ASC");
$stmtPlanets->execute([$userId]);
$myPlanetsList = $stmtPlanets->fetchAll();

if (empty($myPlanetsList)) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Ana gezegeni (ilk id) sabit tutarak diğer kolonileri isme göre doğal sırala
if (!empty($myPlanetsList) && is_array($myPlanetsList)) {
    $firstPlanetId = (int)($myPlanetsList[0]['id'] ?? 0);

    usort($myPlanetsList, function (array $a, array $b) use ($firstPlanetId): int {
        $idA = (int)($a['id'] ?? 0);
        $idB = (int)($b['id'] ?? 0);

        if ($idA === $firstPlanetId && $idB !== $firstPlanetId) {
            return -1;
        }
        if ($idB === $firstPlanetId && $idA !== $firstPlanetId) {
            return 1;
        }

        $cmp = strnatcasecmp(
            trim((string)($a['planet_name'] ?? '')),
            trim((string)($b['planet_name'] ?? ''))
        );

        return $cmp !== 0 ? $cmp : ($idA <=> $idB);
    });
}

if (!isset($_SESSION['planet_id'])) {
    $_SESSION['planet_id'] = (int)$myPlanetsList[0]['id'];
}
$planetId = (int)$_SESSION['planet_id'];

// Aktif gezegenin kullanıcıya ait olduğunu doğrula
$activePlanetValid = false;
foreach ($myPlanetsList as $pItem) {
    if ((int)$pItem['id'] === $planetId) {
        $activePlanetValid = true;
        break;
    }
}
if (!$activePlanetValid) {
    $planetId = (int)$myPlanetsList[0]['id'];
    $_SESSION['planet_id'] = $planetId;
}

// 1. Kuyrukları (Bina, Araştırma, Tersane), Filo Varışlarını, Günlük Korsan Baskınını ve Lojistiği İşle
$queueEngine->processAll($userId, $planetId);
$fleetEngine->processArrivals($userId);
$pirateEngine->processDailyRaid($userId);

if ($logisticsEngine instanceof LogisticsEngine) {
    try {
        $logisticsEngine->tickUserLogistics($userId);
    } catch (Throwable $e) {
        // Lojistik tik hatasında sayfayı düşürme
    }
}

$todaysRaid = $pirateEngine->getTodaysRaidAnnouncement();

// 2. Aktif gezegenin kaynaklarını gerçek zamanlı güncelle
$planet = $economyEngine->syncPlanetResources($planetId);
if (!$planet) {
    die("Aktif koloni verisi yüklenemedi.");
}

// Aktif üretim rozetleri için kuyruk kayıtlarını çek
$bldCatalog  = $buildEngine->getBuildingCatalog();
$resCatalog  = $techShipEngine->getResearchCatalog();
$shipCatalog = $techShipEngine->getShipCatalog();

$stmtBq = $pdo->prepare("SELECT building_key, target_level, end_time FROM building_queue WHERE planet_id = ? ORDER BY end_time ASC LIMIT 1");
$stmtBq->execute([$planetId]);
$activeBuildQ = $stmtBq->fetch() ?: null;

$stmtRq = $pdo->prepare("SELECT research_key, target_level, end_time FROM research_queue WHERE user_id = ? ORDER BY end_time ASC LIMIT 1");
$stmtRq->execute([$userId]);
$activeResearchQ = $stmtRq->fetch() ?: null;

$stmtSq = $pdo->prepare("SELECT ship_key, quantity, end_time FROM shipyard_queue WHERE planet_id = ? ORDER BY end_time ASC LIMIT 1");
$stmtSq->execute([$planetId]);
$activeShipQ = $stmtSq->fetch() ?: null;

// Üst bar istatistikleri
$storageCaps  = $economyEngine->getStorageCapacities($planet);
$energyStatus = $economyEngine->getEnergyStatus($planet);
$popStatus    = $economyEngine->getPopulationStatus($planet);
$hourlyRates  = $economyEngine->getHourlyProduction($planet);

$netEnergy      = $energyStatus['net_energy'];
$energyColor    = $netEnergy >= 0 ? '#34d399' : '#f87171';
$effPercent     = round($energyStatus['efficiency'] * 100);
$energyBonusPct = (int)($energyStatus['energy_bonus_pct'] ?? 0);

// Okunmamış mesaj ve aktif filo sayısı
$stmtUnread = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND is_read = 0");
$stmtUnread->execute([$userId]);
$unreadCount = (int)$stmtUnread->fetchColumn();

$stmtAf = $pdo->prepare("SELECT COUNT(*) FROM fleet_missions WHERE user_id = ? AND status = 'traveling' AND arrival_time > ?");
$stmtAf->execute([$userId, time()]);
$activeFleetCount = (int)$stmtAf->fetchColumn();

$currentPage = basename($_SERVER['PHP_SELF']);
$nowTs       = time();

// Dinamik oyun adı ve logosu
$siteTitle = defined('GAME_NAME') ? GAME_NAME : 'NovaSektör v2';
$siteLogo  = defined('GAME_LOGO') ? GAME_LOGO : 'assets/logo.png';

// Tarayıcı sekmesi (favicon) için ikon yolu
$faviconHref = 'favicon.png';
if (is_string($siteLogo) && trim($siteLogo) !== '') {
    if (str_starts_with($siteLogo, 'http://') || str_starts_with($siteLogo, 'https://')) {
        $faviconHref = $siteLogo;
    } else {
        $cleanLogoRel = ltrim(str_replace('\\', '/', trim($siteLogo)), '/');
        if ($cleanLogoRel !== '' && is_file(__DIR__ . '/../' . $cleanLogoRel)) {
            $faviconHref = $cleanLogoRel;
        }
    }
}
$faviconMime = str_ends_with(strtolower($faviconHref), '.ico')
    ? 'image/x-icon'
    : (str_ends_with(strtolower($faviconHref), '.jpg') || str_ends_with(strtolower($faviconHref), '.jpeg')
        ? 'image/jpeg'
        : 'image/png');
// =========================================================================
// === [V2 MOTORLARININ ÇALIŞTIRILMASI] BİTİŞİ ===
// =========================================================================
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($siteTitle); ?> - Uzay Strateji</title>
    <link rel="icon" type="<?php echo htmlspecialchars($faviconMime); ?>" href="<?php echo htmlspecialchars($faviconHref); ?>?v=2">
    <link rel="shortcut icon" href="favicon.ico?v=2">
    <link rel="apple-touch-icon" href="<?php echo htmlspecialchars($faviconHref); ?>?v=2">
    <style>
        * { box-sizing: border-box; }
        body {
            background:
                linear-gradient(rgba(9, 13, 22, 0.72), rgba(9, 13, 22, 0.84)),
                url('assets/bg2.png') center center / cover no-repeat fixed;
            background-color: #090d16;
            color: #e2e8f0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        .top-bar { background: rgba(15, 23, 42, 0.90); backdrop-filter: blur(8px); border-bottom: 1px solid #1e293b; padding: 10px 18px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 100; gap: 12px; }
        .brand { font-size: 18px; font-weight: 800; color: #38bdf8; letter-spacing: 0.6px; text-transform: uppercase; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0; }
        .brand span { font-size: 11px; color: #94a3b8; font-weight: 500; background: #090d16; border: 1px solid #1e293b; padding: 3px 7px; border-radius: 5px; text-transform: none; }
        .server-clock-pill { font-size: 11px; color: #cbd5e1; font-weight: 700; background: #090d16; border: 1px solid #1e293b; padding: 3px 8px; border-radius: 5px; font-variant-numeric: tabular-nums; display: inline-flex; align-items: center; gap: 4px; text-transform: none; }
        .server-clock-pill strong { color: #38bdf8; font-weight: 700; }
        .planet-switcher { background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 4px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; }
        .planet-switcher:hover { border-color: #38bdf8; }
        .pirate-banner { flex: 1 1 340px; min-width: 240px; max-width: 680px; background: rgba(9, 13, 22, 0.78); border: 1px solid #1e293b; color: #cbd5e1; padding: 6px 10px; border-radius: 7px; font-size: 11px; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .pirate-banner-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
        .pirate-banner-main { display: flex; align-items: center; gap: 5px; color: #e2e8f0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pirate-banner-tag { font-size: 10.5px; color: #93c5fd; font-weight: 600; flex-shrink: 0; }
        .pirate-banner-summary { font-size: 10px; color: #94a3b8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pirate-countdown-box { display: inline-flex; flex-direction: column; align-items: flex-end; gap: 1px; background: #090d16; border: 1px solid #1e293b; border-radius: 6px; padding: 3px 8px; font-size: 10px; color: #94a3b8; white-space: nowrap; flex-shrink: 0; }
        .pirate-countdown-box strong { color: #e2e8f0; font-size: 11px; font-variant-numeric: tabular-nums; font-weight: 700; }
        .top-right-cluster { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .header-queues { display: flex; flex-direction: column; align-items: flex-end; gap: 3px; }
        .q-pill { display: inline-flex; align-items: center; gap: 4px; background: #090d16; border: 1px solid #1e293b; border-radius: 999px; padding: 2px 8px; font-size: 10px; color: #94a3b8; text-decoration: none; white-space: nowrap; line-height: 1.25; transition: border-color 0.15s ease, color 0.15s ease; }
        .q-pill:hover { border-color: #334155; color: #e2e8f0; }
        .q-pill.is-active.bld { border-color: rgba(56, 189, 248, 0.5); color: #bae6fd; background: rgba(2, 132, 199, 0.12); }
        .q-pill.is-active.res { border-color: rgba(165, 180, 252, 0.5); color: #c7d2fe; background: rgba(79, 70, 229, 0.14); }
        .q-pill.is-active.shp { border-color: rgba(52, 211, 153, 0.5); color: #a7f3d0; background: rgba(16, 185, 129, 0.12); }
        .q-pill-time { font-weight: 700; font-variant-numeric: tabular-nums; color: #f8fafc; }
        .q-pill.idle .q-pill-time { color: #64748b; font-weight: 600; }
        .resources-strip { display: flex; gap: 7px; flex-wrap: nowrap; }
        .res-box { background: rgba(9, 13, 22, 0.85); border: 1px solid #1e293b; padding: 5px 9px; border-radius: 6px; display: flex; flex-direction: column; align-items: center; min-width: 88px; }
        .res-label { font-size: 9.5px; color: #94a3b8; text-transform: uppercase; display: inline-flex; align-items: center; gap: 4px; }
        .res-val { font-size: 12px; font-weight: 700; color: #f8fafc; margin-top: 2px; }
        .res-cap { font-size: 9.5px; color: #64748b; }
        .main-wrapper { display: flex; flex: 1; max-width: 1400px; width: 100%; margin: 0 auto; padding: 18px; gap: 18px; }
        .sidebar { width: 220px; flex-shrink: 0; background: rgba(15, 23, 42, 0.88); backdrop-filter: blur(8px); border: 1px solid #1e293b; border-radius: 8px; padding: 12px 9px; display: flex; flex-direction: column; gap: 3px; height: fit-content; }
        .sidebar-header { font-size: 10.5px; text-transform: uppercase; color: #64748b; font-weight: 700; padding: 8px 10px 4px; letter-spacing: 0.7px; }
        .sidebar a { color: #cbd5e1; text-decoration: none; padding: 8px 12px; border-radius: 6px; font-size: 13px; font-weight: 500; display: flex; align-items: center; justify-content: space-between; transition: background-color 0.15s ease, color 0.15s ease; }
        .sidebar a:hover { background: #1e293b; color: #38bdf8; }
        .sidebar a.active { background: #1d4ed8; color: #ffffff; font-weight: 600; }
        .sidebar a.admin-link { color: #fbbf24; border: 1px solid rgba(251, 191, 36, 0.25); background: rgba(251, 191, 36, 0.06); }
        .sidebar a.admin-link:hover { background: rgba(251, 191, 36, 0.15); color: #fde68a; }
        .sidebar a.admin-link.active { background: #b45309; border-color: #f59e0b; color: #fff; }
        .nav-item-label { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
        .sidebar a.logout-link { color: #f87171; margin-top: 8px; border-top: 1px solid #1e293b; padding-top: 10px; }
        .pill { background: #0284c7; color: #fff; font-size: 10.5px; font-weight: 700; padding: 1px 6px; border-radius: 10px; }
        .pill.red { background: #dc2626; }
        .content-area { flex: 1; min-width: 0; }
        .alert { padding: 10px 14px; border-radius: 7px; margin-bottom: 14px; font-weight: 600; font-size: 13px; }
        .alert.success { background: #065f46; color: #6ee7b7; border: 1px solid #047857; }
        .alert.error { background: #7f1d1d; color: #fecaca; border: 1px solid #991b1b; }
        @media (max-width: 1180px) {
            .top-bar { flex-wrap: wrap; }
            .pirate-banner { order: 3; flex: 1 1 100%; max-width: 100%; }
            .top-right-cluster { flex-wrap: wrap; }
        }
    </style>
</head>
<body>

<header class="top-bar">
    <div class="brand">
        <?php if ($siteLogo !== '' && (str_starts_with($siteLogo, 'http') || is_file(__DIR__ . '/../' . $siteLogo))): ?>
            <img src="<?php echo htmlspecialchars($siteLogo); ?>" alt="<?php echo htmlspecialchars($siteTitle); ?>" style="width:24px;height:24px;object-fit:contain;border-radius:4px;vertical-align:middle;">
        <?php else: ?>
            <?php echo renderHeaderIcon('galaxy.png', $siteTitle, '🌌', 20); ?>
        <?php endif; ?>
        <?php echo htmlspecialchars($siteTitle); ?>
        <span>Kaptan: <?php echo htmlspecialchars($_SESSION['username'] ?? 'Komutan'); ?></span>
        <span class="server-clock-pill" title="Sunucu Saati">
            🕒 <strong id="header-server-clock" data-ts="<?php echo $nowTs; ?>"><?php echo date('H:i:s', $nowTs); ?></strong>
        </span>
        <select class="planet-switcher" onchange="window.location.href='?switch_planet=' + this.value" title="Koloni Değiştir">
            <?php foreach ($myPlanetsList as $mp):
                $mpIdx = max(0, min(79, ((int)$mp['position']) - 1));
                $mpXY  = (($mpIdx % 10) + 1) . ':' . (intdiv($mpIdx, 10) + 1);
            ?>
                <option value="<?php echo $mp['id']; ?>" <?php echo ((int)$mp['id'] === $planetId) ? 'selected' : ''; ?>>
                    🪐 <?php echo htmlspecialchars($mp['planet_name']); ?> [<?php echo $mp['galaxy']; ?>:<?php echo $mp['system']; ?>] (<?php echo $mpXY; ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <?php if (!empty($todaysRaid)):
        $isTargetMe = ((int)($todaysRaid['target_user_id'] ?? 0) === $userId);
        $nextRaidTs = (int)($todaysRaid['next_raid_ts'] ?? ($nowTs + 86400));
        $initHms    = (string)($todaysRaid['countdown_hms'] ?? formatDurationHms(max(0, $nextRaidTs - $nowTs)));
        $summaryNot = trim((string)($todaysRaid['summary_text'] ?? ''));
    ?>
        <div class="pirate-banner">
            <div class="pirate-banner-text">
                <div class="pirate-banner-main">
                    <span>🛰️</span>
                    <span title="<?php echo htmlspecialchars($todaysRaid['message']); ?>"><?php echo htmlspecialchars($todaysRaid['message']); ?></span>
                    <?php if ($isTargetMe): ?>
                        <span class="pirate-banner-tag">· Sizin koloniniz</span>
                    <?php endif; ?>
                </div>
                <?php if ($summaryNot !== ''): ?>
                    <div class="pirate-banner-summary" title="<?php echo htmlspecialchars($summaryNot); ?>">
                        Not: <?php echo htmlspecialchars($summaryNot); ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="pirate-countdown-box">
                <span>Sonraki baskın</span>
                <strong class="hms-timer" data-end="<?php echo $nextRaidTs; ?>"><?php echo htmlspecialchars($initHms); ?></strong>
            </div>
        </div>
    <?php endif; ?>

    <div class="top-right-cluster">
        <div class="header-queues" aria-label="Aktif Üretim Kuyrukları">
            <?php if ($activeBuildQ):
                $bKey  = $activeBuildQ['building_key'];
                $bName = $bldCatalog[$bKey]['name'] ?? $bKey;
                $bEnd  = (int)$activeBuildQ['end_time'];
                $bRem  = max(0, $bEnd - $nowTs);
            ?>
                <a href="buildings.php" class="q-pill is-active bld" title="Aktif İnşaat">
                    <span>🔨</span>
                    <span><?php echo htmlspecialchars($bName); ?> (Sv.<?php echo (int)$activeBuildQ['target_level']; ?>)</span>
                    <span class="q-pill-time hms-timer" data-end="<?php echo $bEnd; ?>"><?php echo formatDurationHms($bRem); ?></span>
                </a>
            <?php else: ?>
                <a href="buildings.php" class="q-pill idle bld" title="İnşaat Kuyruğu">
                    <span>🔨</span>
                    <span>Bina</span>
                    <span class="q-pill-time">Boşta</span>
                </a>
            <?php endif; ?>

            <?php if ($activeResearchQ):
                $rKey  = $activeResearchQ['research_key'];
                $rName = $resCatalog[$rKey]['name'] ?? $rKey;
                $rEnd  = (int)$activeResearchQ['end_time'];
                $rRem  = max(0, $rEnd - $nowTs);
            ?>
                <a href="research.php" class="q-pill is-active res" title="Aktif Araştırma">
                    <span>🧬</span>
                    <span><?php echo htmlspecialchars($rName); ?> (Sv.<?php echo (int)$activeResearchQ['target_level']; ?>)</span>
                    <span class="q-pill-time hms-timer" data-end="<?php echo $rEnd; ?>"><?php echo formatDurationHms($rRem); ?></span>
                </a>
            <?php else: ?>
                <a href="research.php" class="q-pill idle res" title="Araştırma Kuyruğu">
                    <span>🧬</span>
                    <span>Araştırma</span>
                    <span class="q-pill-time">Boşta</span>
                </a>
            <?php endif; ?>

            <?php if ($activeShipQ):
                $sKey  = $activeShipQ['ship_key'];
                $sName = $shipCatalog[$sKey]['name'] ?? $sKey;
                $sEnd  = (int)$activeShipQ['end_time'];
                $sRem  = max(0, $sEnd - $nowTs);
            ?>
                <a href="ship_production.php" class="q-pill is-active shp" title="Aktif Tersane Üretimi">
                    <span>🚀</span>
                    <span><?php echo (int)$activeShipQ['quantity']; ?>x <?php echo htmlspecialchars($sName); ?></span>
                    <span class="q-pill-time hms-timer" data-end="<?php echo $sEnd; ?>"><?php echo formatDurationHms($sRem); ?></span>
                </a>
            <?php else: ?>
                <a href="ship_production.php" class="q-pill idle shp" title="Tersane Kuyruğu">
                    <span>🚀</span>
                    <span>Tersane</span>
                    <span class="q-pill-time">Boşta</span>
                </a>
            <?php endif; ?>
        </div>

        <div class="resources-strip">
            <div class="res-box">
                <span class="res-label"><?php echo renderHeaderIcon('metal.png', 'Metal', '🔹', 14); ?> Metal</span>
                <span class="res-val" style="<?php echo $planet['metal'] >= $storageCaps['metal'] ? 'color:#f87171;' : ''; ?>"><?php echo number_format($planet['metal']); ?></span>
                <span class="res-cap">/ <?php echo number_format($storageCaps['metal']); ?></span>
            </div>
            <div class="res-box">
                <span class="res-label"><?php echo renderHeaderIcon('carbon.png', 'Karbon', '🟢', 14); ?> Karbon</span>
                <span class="res-val" style="<?php echo $planet['carbon'] >= $storageCaps['carbon'] ? 'color:#f87171;' : ''; ?>"><?php echo number_format($planet['carbon']); ?></span>
                <span class="res-cap">/ <?php echo number_format($storageCaps['carbon']); ?></span>
            </div>
            <div class="res-box">
                <span class="res-label"><?php echo renderHeaderIcon('silicon.png', 'Silisyum', '🟣', 14); ?> Silisyum</span>
                <span class="res-val" style="<?php echo $planet['silicon'] >= $storageCaps['silicon'] ? 'color:#f87171;' : ''; ?>"><?php echo number_format($planet['silicon']); ?></span>
                <span class="res-cap">/ <?php echo number_format($storageCaps['silicon']); ?></span>
            </div>
            <div class="res-box">
                <span class="res-label"><?php echo renderHeaderIcon('helium3.png', 'Helyum-3', '⛽', 14); ?> Helyum-3</span>
                <span class="res-val" style="color: <?php echo ($planet['helium3'] ?? 0) >= $storageCaps['helium3'] ? '#f87171' : '#fbbf24'; ?>;"><?php echo number_format($planet['helium3'] ?? 0); ?></span>
                <span class="res-cap">/ <?php echo number_format($storageCaps['helium3']); ?></span>
            </div>
            <div class="res-box">
                <span class="res-label"><?php echo renderHeaderIcon('energy.png', 'Enerji', '⚡', 14); ?> Enerji (%<?php echo $effPercent; ?>)</span>
                <span class="res-val" style="color: <?php echo $energyColor; ?>;"><?php echo ($netEnergy > 0 ? '+' : '') . $netEnergy; ?> / <?php echo $energyStatus['energy_max']; ?></span>
                <span class="res-cap">Tük: <?php echo $energyStatus['energy_used']; ?><?php echo $energyBonusPct > 0 ? " (+%{$energyBonusPct} Tek.)" : ''; ?></span>
            </div>
        </div>
    </div>
</header>

<div class="main-wrapper">
    <aside class="sidebar">
        <div class="sidebar-header">Koloni Komuta</div>
        <a href="overview.php" class="<?php echo $currentPage === 'overview.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('overview.png', 'Genel Bakış', '🏠', 18); ?> Genel Bakış</span>
        </a>
        <a href="buildings.php" class="<?php echo $currentPage === 'buildings.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('buildings.png', 'Tesisler & Binalar', '🏗️', 18); ?> Tesisler & Binalar</span>
        </a>
        <a href="research.php" class="<?php echo $currentPage === 'research.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('research.png', 'Araştırma', '🔬', 18); ?> Araştırma</span>
        </a>
        <a href="ship_production.php" class="<?php echo $currentPage === 'ship_production.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('shipyard.png', 'Tersane', '🚀', 18); ?> Tersane</span>
        </a>
        <a href="trade.php" class="<?php echo $currentPage === 'trade.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('trade.png', 'Takas', '🔄', 18); ?> Takas</span>
        </a>

        <div class="sidebar-header">Galaksi & Filo</div>
        <a href="galaxy.php" class="<?php echo $currentPage === 'galaxy.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('galaxy.png', 'Galaksi Haritası', '🌌', 18); ?> Galaksi Haritası</span>
        </a>
        <a href="fleet.php" class="<?php echo $currentPage === 'fleet.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('fleet.png', 'Filo Harekatı', '🛸', 18); ?> Filo Harekatı</span>
            <?php if ($activeFleetCount > 0): ?><span class="pill"><?php echo $activeFleetCount; ?></span><?php endif; ?>
        </a>
        <a href="radar.php" class="<?php echo $currentPage === 'radar.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('radar.png', 'Radar', '🛰️', 18); ?> Radar</span>
        </a>
        <a href="logistics.php" class="<?php echo $currentPage === 'logistics.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('logistics.png', 'Lojistik Merkezi', '📦', 18); ?> Lojistik Merkezi</span>
        </a>
        <a href="messages.php" class="<?php echo $currentPage === 'messages.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('messages.png', 'Raporlar & Mesajlar', '📬', 18); ?> Raporlar & Mesajlar</span>
            <?php if ($unreadCount > 0): ?><span class="pill red"><?php echo $unreadCount; ?></span><?php endif; ?>
        </a>

        <div class="sidebar-header">Bilgi & Rehber</div>
        <a href="profile.php" class="<?php echo $currentPage === 'profile.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('profile.png', 'Oyuncu Paneli', '🧑‍🚀', 18); ?> Oyuncu Paneli</span>
        </a>
        <a href="wiki.php" class="<?php echo $currentPage === 'wiki.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('wiki.png', 'Oyun Kılavuzu', '📖', 18); ?> Oyun Kılavuzu</span>
        </a>
        <a href="ranking.php" class="<?php echo $currentPage === 'ranking.php' ? 'active' : ''; ?>">
            <span class="nav-item-label"><?php echo renderHeaderIcon('ranking.png', 'Sıralama', '🏆', 18); ?> Sıralama</span>
        </a>

        <?php if ($userRole === 'admin'): ?>
            <div class="sidebar-header">Sistem Yönetimi</div>
            <a href="admin.php" class="admin-link <?php echo $currentPage === 'admin.php' ? 'active' : ''; ?>">
                <span class="nav-item-label"><?php echo renderHeaderIcon('admin.png', 'Admin Paneli', '🛡️', 18); ?> Admin Paneli</span>
            </a>
        <?php endif; ?>

        <a href="logout.php" class="logout-link">
            <span class="nav-item-label"><?php echo renderHeaderIcon('logout.png', 'Çıkış Yap', '🚪', 18); ?> Çıkış Yap</span>
        </a>
    </aside>

    <main class="content-area">
        <?php if ($netEnergy < 0): ?>
            <div class="alert error">
                ⚠️ ENERJİ AÇIĞI: Koloni tesislerin şu an <strong>%<?php echo $effPercent; ?></strong> verimlilikle çalışıyor. Güneş Paneli veya Füzyon Reaktörü inşa et!
            </div>
        <?php endif; ?>
        <?php if ($popStatus['is_shortage']): ?>
            <div class="alert error">
                👥 İŞ GÜCÜ YETERSİZLİĞİ: Mevcut nüfus (<?php echo number_format($popStatus['max_population']); ?>) tesislerin ihtiyacını (<?php echo number_format($popStatus['required_workers']); ?>) karşılamıyor. <strong>Yaşam Alanı</strong> inşa et!
            </div>
        <?php endif; ?>

<script>
(function() {
    function formatHms(totalSec) {
        const s = Math.max(0, Math.floor(totalSec));
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const r = s % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    const clockEl = document.getElementById('header-server-clock');
    let serverTs = clockEl ? parseInt(clockEl.getAttribute('data-ts'), 10) : NaN;

    const timers = document.querySelectorAll('.hms-timer[data-end]');
    if (!clockEl && !timers.length) return;

    const tick = setInterval(function() {
        if (clockEl && !Number.isNaN(serverTs)) {
            serverTs += 1;
            const currentParts = clockEl.textContent.trim().split(':');
            if (currentParts.length === 3) {
                let h = parseInt(currentParts[0], 10);
                let m = parseInt(currentParts[1], 10);
                let s = parseInt(currentParts[2], 10) + 1;
                if (s >= 60) { s = 0; m += 1; }
                if (m >= 60) { m = 0; h = (h + 1) % 24; }
                clockEl.textContent =
                    String(h).padStart(2, '0') + ':' +
                    String(m).padStart(2, '0') + ':' +
                    String(s).padStart(2, '0');
            }
        }

        if (!timers.length) return;

        const now = Math.floor(Date.now() / 1000);
        let anyFinished = false;

        timers.forEach(function(el) {
            const endTs = parseInt(el.getAttribute('data-end'), 10);
            const diff = endTs - now;
            if (diff <= 0) {
                el.textContent = '00:00:00';
                anyFinished = true;
            } else {
                el.textContent = formatHms(diff);
            }
        });

        if (anyFinished) {
            clearInterval(tick);
            setTimeout(function() {
                window.location.reload();
            }, 800);
        }
    }, 1000);
})();
</script>