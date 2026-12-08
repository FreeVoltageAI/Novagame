<?php
// overview.php - NovaSektör v2 Komuta Merkezi: Gezegenler, Günlük Ödül & Görevler ve Kuyruk Özeti
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/core/QuestRewardEngine.php';

$questEngine = new QuestRewardEngine($pdo);
$rewardMsg   = '';
$rewardType  = '';

// =========================================================================
// === [DAILY REWARD, QUEST & PLANET RENAME POST İŞLEYİCİSİ] BAŞLANGICI ===
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['claim_daily_login'])) {
        $res = $questEngine->claimDailyLoginReward($userId, $planetId);
        $rewardMsg  = $res['msg'];
        $rewardType = $res['ok'] ? 'success' : 'error';
        if ($res['ok']) {
            $planet = $economyEngine->syncPlanetResources($planetId) ?? $planet;
        }
    } elseif (isset($_POST['claim_daily_quest'])) {
        $qKey = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['quest_key'] ?? ''));
        $res  = $questEngine->claimQuestReward($userId, $planetId, $qKey);
        $rewardMsg  = $res['msg'];
        $rewardType = $res['ok'] ? 'success' : 'error';
        if ($res['ok']) {
            $planet = $economyEngine->syncPlanetResources($planetId) ?? $planet;
        }
    } elseif (isset($_POST['rename_planet'])) {
        $rawName   = trim((string)($_POST['new_planet_name'] ?? ''));
        $cleanName = preg_replace('/\s+/u', ' ', $rawName) ?? '';
        $len       = function_exists('mb_strlen') ? mb_strlen($cleanName, 'UTF-8') : strlen($cleanName);

        if ($len < 2 || $len > 24) {
            $rewardMsg  = 'Gezegen adı 2 ile 24 karakter arasında olmalıdır.';
            $rewardType = 'error';
        } else {
            try {
                $stmtRename = $pdo->prepare("UPDATE planets SET planet_name = ? WHERE id = ? AND user_id = ?");
                $stmtRename->execute([$cleanName, $planetId, $userId]);
                if ($stmtRename->rowCount() >= 0) {
                    $planet['planet_name'] = $cleanName;
                    foreach ($myPlanetsList as &$mpRow) {
                        if ((int)$mpRow['id'] === $planetId) {
                            $mpRow['planet_name'] = $cleanName;
                        }
                    }
                    unset($mpRow);
                    $rewardMsg  = 'Gezegen adı "' . $cleanName . '" olarak güncellendi.';
                    $rewardType = 'success';
                }
            } catch (Exception $e) {
                $rewardMsg  = 'Gezegen adı güncellenirken bir hata oluştu.';
                $rewardType = 'error';
            }
        }
    }
}
// =========================================================================
// === [DAILY REWARD, QUEST & PLANET RENAME POST İŞLEYİCİSİ] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [renderOverviewIcon] BAŞLANGICI: assets/icons PNG + eksik.png fallback ===
// =========================================================================
function renderOverviewIcon(array $iconFiles, string $alt, string $emojiFallback, int $size = 15): string {
    foreach ($iconFiles as $file) {
        $clean = basename(trim($file));
        if ($clean === '') continue;
        if (!str_ends_with(strtolower($clean), '.png')) {
            $clean .= '.png';
        }
        $rel = 'assets/icons/' . $clean;
        if (is_file(__DIR__ . '/' . $rel)) {
            return '<img src="' . htmlspecialchars($rel, ENT_QUOTES, 'UTF-8') . '" '
                 . 'alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" '
                 . 'title="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" '
                 . 'class="ov-icon" style="width:' . $size . 'px;height:' . $size . 'px;">';
        }
    }

    if (is_file(__DIR__ . '/assets/icons/eksik.png')) {
        return '<img src="assets/icons/eksik.png" '
             . 'alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" '
             . 'title="' . htmlspecialchars($alt . ' (eksik.png)', ENT_QUOTES, 'UTF-8') . '" '
             . 'class="ov-icon" style="width:' . $size . 'px;height:' . $size . 'px;">';
    }

    return '<span class="ov-icon-emoji">' . $emojiFallback . '</span>';
}
// =========================================================================
// === [renderOverviewIcon] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [resolveOverviewPlanetVisual] BAŞLANGICI: Gezegen görseli çözücü ===
// =========================================================================
function resolveOverviewPlanetVisual(array $planetRow): array {
    static $cleanPlanets = null;

    if ($cleanPlanets === null) {
        $cleanPlanets = [];
        $dir = __DIR__ . '/assets/planets';
        if (is_dir($dir)) {
            foreach (scandir($dir) as $f) {
                $lower = strtolower($f);
                if (!str_ends_with($lower, '.png')) continue;
                if (str_contains($lower, 'pirate') || str_contains($lower, 'unexplored') || str_contains($lower, 'asteroid')) continue;

                $fullPath = $dir . '/' . $f;
                $isWhite  = false;
                if (function_exists('imagecreatefrompng')) {
                    $im = @imagecreatefrompng($fullPath);
                    if ($im) {
                        $rgb   = imagecolorat($im, 0, 0);
                        $alpha = ($rgb >> 24) & 0x7F;
                        $r     = ($rgb >> 16) & 0xFF;
                        $g     = ($rgb >> 8) & 0xFF;
                        $b     = $rgb & 0xFF;
                        imagedestroy($im);
                        if ($alpha < 30 && $r > 235 && $g > 235 && $b > 235) {
                            $isWhite = true;
                        }
                    }
                }
                if (!$isWhite) {
                    $cleanPlanets[$lower] = $f;
                }
            }
            ksort($cleanPlanets);
        }
    }

    if (!empty($planetRow['planet_img'])) {
        $req = strtolower(basename(trim((string)$planetRow['planet_img'])));
        if (!str_ends_with($req, '.png')) {
            $req .= '.png';
        }
        if (isset($cleanPlanets[$req])) {
            return ['src' => 'assets/planets/' . $cleanPlanets[$req], 'is_missing' => false];
        }
    }

    if (!empty($cleanPlanets)) {
        $values = array_values($cleanPlanets);
        $seed   = abs(crc32('planet_' . ($planetRow['id'] ?? 1) . '_' . ($planetRow['galaxy'] ?? 1) . '_' . ($planetRow['system'] ?? 1) . '_' . ($planetRow['position'] ?? 1)));
        return ['src' => 'assets/planets/' . $values[$seed % count($values)], 'is_missing' => false];
    }

    if (is_file(__DIR__ . '/assets/icons/eksik.png')) {
        return ['src' => 'assets/icons/eksik.png', 'is_missing' => true];
    }

    return ['src' => null, 'is_missing' => true];
}
// =========================================================================
// === [resolveOverviewPlanetVisual] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [formatOverviewGridCoord] BAŞLANGICI: Pozisyonu Kare X:Y'ye çevirir ===
// =========================================================================
function formatOverviewGridCoord(int $pos): string {
    $idx = max(0, min(79, $pos - 1));
    $gx  = ($idx % 10) + 1;
    $gy  = intdiv($idx, 10) + 1;
    return $gx . ':' . $gy;
}
// =========================================================================
// === [formatOverviewGridCoord] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getOverviewData] BAŞLANGICI: Aktif kuyrukları ve filo özetini çeker ===
// =========================================================================
function getOverviewData(PDO $pdo, int $userId, int $planetId, BuildEngine $buildEngine, TechShipEngine $techShipEngine): array {
    $bCatalog      = $buildEngine->getBuildingCatalog();
    $rCatalog      = $techShipEngine->getResearchCatalog();
    $sCatalog      = $techShipEngine->getShipCatalog();
    $queueCapacity = $techShipEngine->getQueueCapacity($userId);

    $stmtB = $pdo->prepare("SELECT * FROM building_queue WHERE planet_id = ? ORDER BY end_time ASC, id ASC");
    $stmtB->execute([$planetId]);
    $bRows = $stmtB->fetchAll();
    $activeBuild = $bRows[0] ?? null;
    if ($activeBuild) {
        $activeBuild['title']       = $bCatalog[$activeBuild['building_key']]['name'] ?? $activeBuild['building_key'];
        $activeBuild['queue_count'] = count($bRows);
    }

    $stmtR = $pdo->prepare("SELECT * FROM research_queue WHERE user_id = ? ORDER BY end_time ASC, id ASC");
    $stmtR->execute([$userId]);
    $rRows = $stmtR->fetchAll();
    $activeResearch = $rRows[0] ?? null;
    if ($activeResearch) {
        $activeResearch['title']       = $rCatalog[$activeResearch['research_key']]['name'] ?? $activeResearch['research_key'];
        $activeResearch['queue_count'] = count($rRows);
    }

    $stmtS = $pdo->prepare("SELECT * FROM shipyard_queue WHERE planet_id = ? ORDER BY end_time ASC, id ASC");
    $stmtS->execute([$planetId]);
    $sRows = $stmtS->fetchAll();
    $activeShip = $sRows[0] ?? null;
    if ($activeShip) {
        $activeShip['title']       = $sCatalog[$activeShip['ship_key']]['name'] ?? $activeShip['ship_key'];
        $activeShip['queue_count'] = count($sRows);
    }

    $stmtOwnedShips = $pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0");
    $stmtOwnedShips->execute([$planetId]);
    $stationedShips = [];
    foreach ($stmtOwnedShips->fetchAll() as $row) {
        $sKey = $row['ship_key'];
        $stationedShips[] = [
            'name' => $sCatalog[$sKey]['name'] ?? $sKey,
            'qty'  => (int)$row['quantity']
        ];
    }

    return [
        'queue_capacity'  => $queueCapacity,
        'active_build'    => $activeBuild,
        'active_research' => $activeResearch,
        'active_ship'     => $activeShip,
        'stationed_ships' => $stationedShips
    ];
}
// =========================================================================
// === [getOverviewData] BİTİŞİ ===
// =========================================================================

$overview      = getOverviewData($pdo, $userId, $planetId, $buildEngine, $techShipEngine);
$dailyLogin    = $questEngine->getDailyLoginStatus($userId);
$dailyQuests   = $questEngine->getUserDailyQuests($userId);
$shipCatalog   = $techShipEngine->getShipCatalog();
$activeVisual  = resolveOverviewPlanetVisual($planet);
$activeGridXY  = formatOverviewGridCoord((int)$planet['position']);
$now           = time();
?>

<style>
    .ov-icon { object-fit: contain; vertical-align: middle; flex-shrink: 0; }
    .ov-icon-emoji { display: inline-flex; align-items: center; justify-content: center; line-height: 1; vertical-align: middle; }
    .ov-inline-ico { display: inline-flex; align-items: center; gap: 4px; vertical-align: middle; }
    .ov-hero { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; }
    .ov-hero-left { display: flex; align-items: center; gap: 14px; }
    .ov-planet-img { width: 100px; height: 100px; border-radius: 10px; object-fit: cover; border: 1px solid #1e293b; background: #090d16; flex-shrink: 0; }
    .ov-planet-fallback { width: 100px; height: 100px; border-radius: 10px; border: 1px dashed #334155; background: #090d16; display: inline-flex; align-items: center; justify-content: center; font-size: 38px; flex-shrink: 0; }
    .ov-hero-title { margin: 0 0 4px 0; font-size: 17px; font-weight: 700; color: #f8fafc; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .ov-hero-sub { font-size: 12px; color: #94a3b8; line-height: 1.5; }
    .ov-rename-toggle { background: #1e293b; color: #cbd5e1; border: 1px solid #334155; border-radius: 5px; padding: 2px 8px; font-size: 11px; font-weight: 600; cursor: pointer; }
    .ov-rename-toggle:hover { border-color: #38bdf8; color: #f8fafc; }
    .ov-rename-form { display: none; align-items: center; gap: 6px; margin: 6px 0; flex-wrap: wrap; }
    .ov-rename-form.open { display: flex; }
    .ov-rename-input { background: #090d16; border: 1px solid #334155; color: #f8fafc; border-radius: 5px; padding: 4px 8px; font-size: 12px; width: 190px; }
    .ov-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(275px, 1fr)); gap: 14px; margin-bottom: 18px; }
    .ov-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 15px; margin-bottom: 16px; }
    .ov-card h3 { margin: 0 0 10px 0; font-size: 14px; font-weight: 700; color: #f1f5f9; border-bottom: 1px solid #1e293b; padding-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
    .ov-card-title { display: inline-flex; align-items: center; gap: 6px; }
    .stat-row { display: flex; justify-content: space-between; align-items: center; padding: 6px 0; border-bottom: 1px dashed #1e293b; font-size: 12.5px; gap: 8px; }
    .stat-row:last-child { border-bottom: none; }
    .stat-label { display: inline-flex; align-items: center; gap: 6px; }
    .stat-val { font-weight: 700; color: #f8fafc; text-align: right; }
    .pos { color: #34d399; }
    .neg { color: #f87171; }
    .planet-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .planet-table th { text-align: left; color: #94a3b8; font-size: 10.5px; text-transform: uppercase; padding: 9px 10px; border-bottom: 1px solid #1e293b; background: #090d16; }
    .planet-table td { padding: 9px 10px; border-bottom: 1px solid #1e293b; }
    .planet-table tr.current-row { background: rgba(37, 99, 235, 0.12); }
    .col-mini-cell { display: inline-flex; align-items: center; gap: 8px; }
    .col-mini-img { width: 28px; height: 28px; border-radius: 50%; object-fit: cover; border: 1px solid #334155; background: #090d16; flex-shrink: 0; }
    .btn-sm { background: #2563eb; color: #fff; text-decoration: none; padding: 5px 10px; border-radius: 5px; font-size: 11.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; border: none; cursor: pointer; }
    .btn-sm:hover { background: #3b82f6; }
    .btn-claim { background: #16a34a; color: #fff; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
    .btn-claim:hover { background: #15803d; }
    .timer-badge { background: #090d16; border: 1px solid #334155; color: #38bdf8; padding: 2px 7px; border-radius: 5px; font-weight: 700; font-size: 11px; }

    /* Günlük Ödül & Görev CSS */
    .streak-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 8px; margin-top: 8px; }
    @media (max-width: 860px) { .streak-grid { grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); } }
    .streak-box { background: #090d16; border: 1px solid #1e293b; border-radius: 7px; padding: 8px 6px; text-align: center; font-size: 11px; }
    .streak-box.active { border-color: #f59e0b; background: rgba(245, 158, 11, 0.1); }
    .streak-box.done { border-color: #16a34a; opacity: 0.7; }
    .streak-res-line { display: inline-flex; align-items: center; justify-content: center; gap: 4px; flex-wrap: wrap; margin-top: 2px; }
    .quest-item { background: #090d16; border: 1px solid #1e293b; border-radius: 7px; padding: 10px 12px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .quest-item:last-child { margin-bottom: 0; }
    .quest-rewards { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 11px; color: #cbd5e1; }
</style>

<?php if ($rewardMsg !== ''): ?>
    <div class="alert <?php echo $rewardType; ?>">
        <span class="ov-inline-ico">
            <?php echo $rewardType === 'success'
                ? renderOverviewIcon(['reward.png', 'gift.png', 'quest.png'], 'Ödül', '🎁', 16)
                : renderOverviewIcon(['warning.png', 'alert.png'], 'Uyarı', '⚠️', 16); ?>
            <span><?php echo htmlspecialchars($rewardMsg); ?></span>
        </span>
    </div>
<?php endif; ?>

<!-- AKTİF KOLONİ KİMLİK KARTI -->
<div class="ov-hero">
    <div class="ov-hero-left">
        <?php if ($activeVisual['src'] !== null): ?>
            <img src="<?php echo htmlspecialchars($activeVisual['src']); ?>" alt="<?php echo htmlspecialchars($planet['planet_name']); ?>" class="ov-planet-img">
        <?php else: ?>
            <div class="ov-planet-fallback"><?php echo renderOverviewIcon(['planet.png', 'galaxy.png'], 'Gezegen', '🪐', 38); ?></div>
        <?php endif; ?>

        <div>
            <h2 class="ov-hero-title">
                <span><?php echo htmlspecialchars($planet['planet_name']); ?></span>
                <span style="font-size:12px; color:#38bdf8; font-weight:600;">[<?php echo (int)$planet['galaxy']; ?>:<?php echo (int)$planet['system']; ?>] · Kare <?php echo $activeGridXY; ?></span>
                <button type="button" class="ov-rename-toggle" id="ov-rename-btn">✏️ Adlandır</button>
            </h2>
            <form method="POST" action="overview.php" class="ov-rename-form <?php echo ($rewardMsg !== '' && isset($_POST['rename_planet'])) ? 'open' : ''; ?>" id="ov-rename-form">
                <input type="text" name="new_planet_name" class="ov-rename-input" maxlength="24" minlength="2" required
                       value="<?php echo htmlspecialchars($planet['planet_name']); ?>" placeholder="Yeni gezegen adı">
                <button type="submit" name="rename_planet" value="1" class="btn-sm">Kaydet</button>
            </form>
            <div class="ov-hero-sub">
                Yüzey Alanı: <strong style="color:#e2e8f0;"><?php echo (int)($planet['max_fields'] ?? 200); ?> Alan</strong> ·
                Yaşam Alanı: <strong style="color:#34d399;">Sv.<?php echo $popStatus['living_quarters_level']; ?></strong> ·
                Üretim Çarpanı: <strong style="color:#38bdf8;">x<?php echo $hourlyRates['total_mult']; ?></strong>
            </div>
        </div>
    </div>

    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="buildings.php" class="btn-sm">
            <?php echo renderOverviewIcon(['buildings.png'], 'Tesisler', '🏗️', 14); ?>
            <span>Tesisler</span>
        </a>
        <a href="galaxy.php?g=<?php echo (int)$planet['galaxy']; ?>&s=<?php echo (int)$planet['system']; ?>" class="btn-sm" style="background:#1e293b; border:1px solid #334155;">
            <?php echo renderOverviewIcon(['galaxy.png'], 'Sektör Haritası', '🌌', 14); ?>
            <span>Sektör Haritası</span>
        </a>
    </div>
</div>

<!-- GÜNLÜK GİRİŞ ÖDÜLÜ (7 GÜNLÜK SERİ) -->
<div class="ov-card">
    <h3>
        <span class="ov-card-title">
            <?php echo renderOverviewIcon(['reward.png', 'gift.png', 'quest.png'], 'Günlük Giriş Ödülü', '🎁', 16); ?>
            <span>Günlük Giriş Ödülü (7 Günlük Komutan Serisi)</span>
        </span>
        <?php if (!$dailyLogin['claimed_today']): ?>
            <form method="POST" action="overview.php" style="margin:0;">
                <input type="hidden" name="claim_daily_login" value="1">
                <button type="submit" class="btn-claim">
                    <?php echo renderOverviewIcon(['reward.png', 'gift.png'], 'Ödülü Al', '✨', 14); ?>
                    <span><?php echo (int)$dailyLogin['current_day']; ?>. Gün Ödülünü Al</span>
                </button>
            </form>
        <?php else: ?>
            <span class="ov-inline-ico" style="font-size:11.5px; color:#34d399;">
                <?php echo renderOverviewIcon(['check.png', 'done.png'], 'Tamamlandı', '✅', 14); ?>
                <span>Bugünkü ödül alındı (<?php echo (int)$dailyLogin['current_day']; ?>/7 Gün)</span>
            </span>
        <?php endif; ?>
    </h3>
    <div class="streak-grid">
        <?php foreach ($dailyLogin['schedule'] as $dNum => $dSpec):
            $isTodayTarget = ((int)$dailyLogin['current_day'] === (int)$dNum);
            $isPastDone    = ($dNum < (int)$dailyLogin['current_day']) || ($isTodayTarget && $dailyLogin['claimed_today']);
            $cls           = $isPastDone ? 'done' : ($isTodayTarget ? 'active' : '');
        ?>
            <div class="streak-box <?php echo $cls; ?>">
                <div style="font-weight:700; color:<?php echo $isTodayTarget ? '#fbbf24' : '#f8fafc'; ?>; margin-bottom:4px;">
                    <?php echo htmlspecialchars($dSpec['label']); ?> <?php echo $isPastDone ? '✓' : ''; ?>
                </div>
                <div style="color:#94a3b8; line-height:1.45;">
                    <div class="streak-res-line">
                        <?php echo renderOverviewIcon(['metal.png', 'demir.png'], 'Metal', '🔹', 12); ?>
                        <span><?php echo number_format($dSpec['metal']); ?></span>
                    </div>
                    <div class="streak-res-line">
                        <?php echo renderOverviewIcon(['carbon.png', 'karbon.png'], 'Karbon', '🟢', 12); ?>
                        <span><?php echo number_format($dSpec['carbon']); ?></span>
                    </div>
                    <div class="streak-res-line">
                        <?php echo renderOverviewIcon(['silicon.png', 'silisyum.png'], 'Silisyum', '🟣', 12); ?>
                        <span><?php echo number_format($dSpec['silicon']); ?></span>
                        <span>·</span>
                        <?php echo renderOverviewIcon(['helium3.png', 'helyum3.png', 'helyum.png'], 'Helyum-3', '⛽', 12); ?>
                        <span><?php echo $dSpec['helium3']; ?></span>
                    </div>
                    <?php if (!empty($dSpec['ship_key'])): ?>
                        <div class="streak-res-line" style="color:#38bdf8; font-weight:700; margin-top:3px;">
                            <?php echo renderOverviewIcon(['shipyard.png', 'fleet.png'], 'Gemi', '🚀', 12); ?>
                            <span>+<?php echo $dSpec['ship_qty']; ?>x <?php echo htmlspecialchars($shipCatalog[$dSpec['ship_key']]['name'] ?? $dSpec['ship_key']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- GÜNLÜK KOMUTAN GÖREVLERİ -->
<div class="ov-card">
    <h3>
        <span class="ov-card-title">
            <?php echo renderOverviewIcon(['quest.png', 'missions.png', 'wiki.png'], 'Günlük Görevler', '📋', 16); ?>
            <span>Günlük Komutan Görevleri</span>
        </span>
        <span style="font-size:11px; color:#94a3b8;">Her gün 00:00'da yenilenir</span>
    </h3>
    <?php foreach ($dailyQuests as $q): ?>
        <div class="quest-item">
            <div>
                <div style="font-size:13px; font-weight:700; color:#f8fafc;">
                    <?php echo htmlspecialchars($q['title']); ?>
                    <span style="font-size:11.5px; color:#38bdf8; margin-left:6px;">(<?php echo $q['progress']; ?> / <?php echo $q['target']; ?>)</span>
                </div>
                <div style="font-size:12px; color:#94a3b8; margin:2px 0 4px 0;"><?php echo htmlspecialchars($q['desc']); ?></div>
                <div class="quest-rewards">
                    <span>Ödül:</span>
                    <span class="ov-inline-ico"><?php echo renderOverviewIcon(['metal.png', 'demir.png'], 'Metal', '🔹', 12); ?> <?php echo number_format($q['metal']); ?></span>
                    <span>·</span>
                    <span class="ov-inline-ico"><?php echo renderOverviewIcon(['carbon.png', 'karbon.png'], 'Karbon', '🟢', 12); ?> <?php echo number_format($q['carbon']); ?></span>
                    <span>·</span>
                    <span class="ov-inline-ico"><?php echo renderOverviewIcon(['silicon.png', 'silisyum.png'], 'Silisyum', '🟣', 12); ?> <?php echo number_format($q['silicon']); ?></span>
                    <span>·</span>
                    <span class="ov-inline-ico"><?php echo renderOverviewIcon(['helium3.png', 'helyum3.png', 'helyum.png'], 'Helyum-3', '⛽', 12); ?> <?php echo $q['helium3']; ?></span>
                </div>
            </div>
            <div>
                <?php if ($q['is_claimed']): ?>
                    <span class="ov-inline-ico" style="color:#34d399; font-size:12px; font-weight:700;">
                        <?php echo renderOverviewIcon(['check.png', 'done.png'], 'Alındı', '✅', 14); ?>
                        <span>Alındı</span>
                    </span>
                <?php elseif ($q['is_done']): ?>
                    <form method="POST" action="overview.php" style="margin:0;">
                        <input type="hidden" name="claim_daily_quest" value="1">
                        <input type="hidden" name="quest_key" value="<?php echo htmlspecialchars($q['key']); ?>">
                        <button type="submit" class="btn-claim">
                            <?php echo renderOverviewIcon(['reward.png', 'gift.png'], 'Ödülü Topla', '🎁', 14); ?>
                            <span>Ödülü Topla</span>
                        </button>
                    </form>
                <?php else: ?>
                    <span style="background:#1e293b; color:#94a3b8; padding:5px 10px; border-radius:5px; font-size:11.5px; font-weight:600;">Devam Ediyor</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- ÜST KARTLAR: SAATLİK ÜRETİM + NÜFUS & ENERJİ + AKTİF İŞLEMLER -->
<div class="ov-grid">

    <div class="ov-card" style="margin-bottom:0;">
        <h3>
            <span class="ov-card-title">
                <?php echo renderOverviewIcon(['ranking.png', 'economy.png'], 'Saatlik Üretim', '📈', 15); ?>
                <span>Saatlik Kaynak Üretimi</span>
            </span>
            <span style="font-size:11px; color:#94a3b8;">Çarpan: x<?php echo $hourlyRates['total_mult']; ?></span>
        </h3>
        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['metal.png', 'demir.png'], 'Metal', '🔹', 14); ?>
                <span>Metal Madeni (Sv.<?php echo (int)$planet['metal_mine']; ?>)</span>
            </span>
            <span class="stat-val pos">+<?php echo number_format($hourlyRates['metal'], 1); ?> / sa</span>
        </div>
        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['carbon.png', 'karbon.png'], 'Karbon', '🟢', 14); ?>
                <span>Karbon Sentezleyicisi (Sv.<?php echo (int)$planet['carbon_mine']; ?>)</span>
            </span>
            <span class="stat-val pos">+<?php echo number_format($hourlyRates['carbon'], 1); ?> / sa</span>
        </div>
        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['silicon.png', 'silisyum.png'], 'Silisyum', '🟣', 14); ?>
                <span>Silisyum Ocağı (Sv.<?php echo (int)$planet['silicon_mine']; ?>)</span>
            </span>
            <span class="stat-val pos">+<?php echo number_format($hourlyRates['silicon'], 1); ?> / sa</span>
        </div>
        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['helium3.png', 'helyum3.png', 'helyum.png'], 'Helyum-3', '⛽', 14); ?>
                <span>Helyum-3 Net Üretim (Sv.<?php echo (int)$planet['helium_plant']; ?>)</span>
            </span>
            <span class="stat-val <?php echo $hourlyRates['helium3'] >= 0 ? 'pos' : 'neg'; ?>">
                <?php echo ($hourlyRates['helium3'] >= 0 ? '+' : '') . number_format($hourlyRates['helium3'], 1); ?> / sa
            </span>
        </div>
    </div>

    <div class="ov-card" style="margin-bottom:0;">
        <h3>
            <span class="ov-card-title">
                <?php echo renderOverviewIcon(['energy.png', 'population.png'], 'Nüfus & Enerji', '👥', 15); ?>
                <span>Nüfus & Enerji Durumu</span>
            </span>
            <span style="font-size:11px; color:#34d399;">Yaşam Alanı Sv.<?php echo $popStatus['living_quarters_level']; ?></span>
        </h3>
        <div class="stat-row">
            <span>Koloni Nüfus Kapasitesi</span>
            <span class="stat-val"><?php echo number_format($popStatus['max_population']); ?> Kişi</span>
        </div>
        <div class="stat-row">
            <span>Tesis İş Gücü İhtiyacı</span>
            <span class="stat-val <?php echo $popStatus['is_shortage'] ? 'neg' : ''; ?>"><?php echo number_format($popStatus['required_workers']); ?> İşçi</span>
        </div>
        <div class="stat-row">
            <span>İş Gücü Üretim Etkisi</span>
            <span class="stat-val <?php echo $popStatus['bonus_percent'] >= 0 ? 'pos' : 'neg'; ?>">
                <?php echo ($popStatus['bonus_percent'] >= 0 ? '+' : '') . $popStatus['bonus_percent']; ?>%
            </span>
        </div>
        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['energy.png'], 'Enerji', '⚡', 14); ?>
                <span>Enerji Verimliliği</span>
            </span>
            <span class="stat-val" style="color: <?php echo $energyColor; ?>;">%<?php echo $effPercent; ?> (Net: <?php echo ($netEnergy > 0 ? '+' : '') . $netEnergy; ?>)</span>
        </div>
    </div>

    <div class="ov-card" style="margin-bottom:0;">
        <h3>
            <span class="ov-card-title">
                <?php echo renderOverviewIcon(['clock.png', 'queue.png'], 'Aktif Operasyonlar', '⏱️', 15); ?>
                <span>Aktif Operasyonlar</span>
            </span>
            <span style="font-size:11px; color:#94a3b8;">Kuyruk Sınırı: <?php echo (int)$overview['queue_capacity']; ?></span>
        </h3>
        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['buildings.png'], 'İnşaat', '🏗️', 14); ?>
                <span>İnşaat:</span>
            </span>
            <?php if ($overview['active_build']): $rem = max(0, $overview['active_build']['end_time'] - $now); ?>
                <span>
                    <strong><?php echo htmlspecialchars($overview['active_build']['title']); ?></strong> (Sv.<?php echo $overview['active_build']['target_level']; ?>)
                    <?php if (($overview['active_build']['queue_count'] ?? 1) > 1): ?>
                        <span style="color:#94a3b8; font-size:11px;">(+<?php echo (int)$overview['active_build']['queue_count'] - 1; ?>)</span>
                    <?php endif; ?>
                    <span class="timer-badge" data-end="<?php echo $overview['active_build']['end_time']; ?>"><?php echo $rem; ?>s</span>
                </span>
            <?php else: ?>
                <span style="color:#64748b;">Boşta (<a href="buildings.php" style="color:#38bdf8;">İnşa Et</a>)</span>
            <?php endif; ?>
        </div>

        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['research.png'], 'Araştırma', '🔬', 14); ?>
                <span>Araştırma:</span>
            </span>
            <?php if ($overview['active_research']): $rem = max(0, $overview['active_research']['end_time'] - $now); ?>
                <span>
                    <strong><?php echo htmlspecialchars($overview['active_research']['title']); ?></strong> (Sv.<?php echo $overview['active_research']['target_level']; ?>)
                    <?php if (($overview['active_research']['queue_count'] ?? 1) > 1): ?>
                        <span style="color:#94a3b8; font-size:11px;">(+<?php echo (int)$overview['active_research']['queue_count'] - 1; ?>)</span>
                    <?php endif; ?>
                    <span class="timer-badge" data-end="<?php echo $overview['active_research']['end_time']; ?>"><?php echo $rem; ?>s</span>
                </span>
            <?php else: ?>
                <span style="color:#64748b;">Boşta (<a href="research.php" style="color:#38bdf8;">Araştır</a>)</span>
            <?php endif; ?>
        </div>

        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['shipyard.png'], 'Tersane', '🚀', 14); ?>
                <span>Tersane:</span>
            </span>
            <?php if ($overview['active_ship']): $rem = max(0, $overview['active_ship']['end_time'] - $now); ?>
                <span>
                    <strong><?php echo $overview['active_ship']['quantity']; ?>x <?php echo htmlspecialchars($overview['active_ship']['title']); ?></strong>
                    <?php if (($overview['active_ship']['queue_count'] ?? 1) > 1): ?>
                        <span style="color:#94a3b8; font-size:11px;">(+<?php echo (int)$overview['active_ship']['queue_count'] - 1; ?>)</span>
                    <?php endif; ?>
                    <span class="timer-badge" data-end="<?php echo $overview['active_ship']['end_time']; ?>"><?php echo $rem; ?>s</span>
                </span>
            <?php else: ?>
                <span style="color:#64748b;">Boşta (<a href="ship_production.php" style="color:#38bdf8;">Üret</a>)</span>
            <?php endif; ?>
        </div>

        <div class="stat-row">
            <span class="stat-label">
                <?php echo renderOverviewIcon(['fleet.png', 'shipyard.png'], 'Üsteki Gemiler', '🛡️', 14); ?>
                <span>Üsteki Gemiler:</span>
            </span>
            <span class="stat-val">
                <?php
                if (empty($overview['stationed_ships'])) {
                    echo '<span style="color:#64748b; font-weight:normal;">Gemi yok</span>';
                } else {
                    $parts = [];
                    foreach ($overview['stationed_ships'] as $st) {
                        $parts[] = "{$st['qty']}x {$st['name']}";
                    }
                    echo htmlspecialchars(implode(', ', $parts));
                }
                ?>
            </span>
        </div>
    </div>
</div>

<!-- ALT PANEL: MEVCUT TÜM GEZEGENLERİMİZ / KOLONİLERİMİZ -->
<div class="ov-card">
    <h3>
        <span class="ov-card-title">
            <?php echo renderOverviewIcon(['planet.png', 'galaxy.png'], 'Koloniler', '🪐', 16); ?>
            <span>İmparatorluk Kolonileri (<?php echo count($myPlanetsList); ?> Gezegen)</span>
        </span>
        <span style="font-size:11.5px; color:#94a3b8;">Tüm kolonilerinin anlık kaynak ve üretim özeti</span>
    </h3>
    <div style="overflow-x:auto;">
        <table class="planet-table">
            <thead>
                <tr>
                    <th>Gezegen Adı</th>
                    <th>Koordinat</th>
                    <th>Mevcut Kaynaklar (M / K / S / H3)</th>
                    <th>Saatlik Üretim (M / K / S / H3)</th>
                    <th>Yaşam Alanı</th>
                    <th>İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($myPlanetsList as $col):
                    $isCurr   = ((int)$col['id'] === $planetId);
                    $colData  = $isCurr ? $planet : ($economyEngine->syncPlanetResources((int)$col['id']) ?? $col);
                    $colRates = $economyEngine->getHourlyProduction($colData);
                    $colVis   = resolveOverviewPlanetVisual($colData);
                    $colXY    = formatOverviewGridCoord((int)$colData['position']);
                ?>
                    <tr class="<?php echo $isCurr ? 'current-row' : ''; ?>">
                        <td>
                            <span class="col-mini-cell">
                                <?php if ($colVis['src'] !== null): ?>
                                    <img src="<?php echo htmlspecialchars($colVis['src']); ?>" alt="" class="col-mini-img">
                                <?php endif; ?>
                                <strong><?php echo htmlspecialchars($colData['planet_name']); ?></strong>
                                <?php if ($isCurr): ?><span style="color:#38bdf8; font-size:11px;">(Aktif)</span><?php endif; ?>
                            </span>
                        </td>
                        <td>[<?php echo $colData['galaxy']; ?>:<?php echo $colData['system']; ?>] (Kare <?php echo $colXY; ?>)</td>
                        <td>
                            <span class="ov-inline-ico">
                                <?php echo renderOverviewIcon(['metal.png', 'demir.png'], 'Metal', '🔹', 13); ?> <?php echo number_format($colData['metal']); ?> |
                                <?php echo renderOverviewIcon(['carbon.png', 'karbon.png'], 'Karbon', '🟢', 13); ?> <?php echo number_format($colData['carbon']); ?> |
                                <?php echo renderOverviewIcon(['silicon.png', 'silisyum.png'], 'Silisyum', '🟣', 13); ?> <?php echo number_format($colData['silicon']); ?> |
                                <?php echo renderOverviewIcon(['helium3.png', 'helyum3.png', 'helyum.png'], 'Helyum-3', '⛽', 13); ?> <?php echo number_format($colData['helium3'] ?? 0); ?>
                            </span>
                        </td>
                        <td class="pos">
                            +<?php echo number_format($colRates['metal'], 0); ?> /
                            +<?php echo number_format($colRates['carbon'], 0); ?> /
                            +<?php echo number_format($colRates['silicon'], 0); ?> /
                            <?php echo ($colRates['helium3'] >= 0 ? '+' : '') . number_format($colRates['helium3'], 0); ?>
                        </td>
                        <td>Sv.<?php echo (int)($colData['living_quarters'] ?? 0); ?></td>
                        <td>
                            <?php if (!$isCurr): ?>
                                <a class="btn-sm" href="?switch_planet=<?php echo $colData['id']; ?>">Yönet</a>
                            <?php else: ?>
                                <span style="color:#34d399; font-weight:700;">Seçili</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
const renameBtn = document.getElementById('ov-rename-btn');
const renameForm = document.getElementById('ov-rename-form');
if (renameBtn && renameForm) {
    renameBtn.addEventListener('click', function() {
        renameForm.classList.toggle('open');
        const inp = renameForm.querySelector('input[name="new_planet_name"]');
        if (renameForm.classList.contains('open') && inp) {
            inp.focus();
            inp.select();
        }
    });
}

setInterval(function() {
    const now = Math.floor(Date.now() / 1000);
    let reloadNeeded = false;
    document.querySelectorAll('.timer-badge[data-end]').forEach(function(el) {
        const end = parseInt(el.getAttribute('data-end'), 10);
        const diff = end - now;
        if (diff <= 0) {
            el.textContent = 'Tamamlanıyor...';
            reloadNeeded = true;
        } else {
            el.textContent = diff + ' sn';
        }
    });
    if (reloadNeeded) {
        setTimeout(() => window.location.reload(), 800);
    }
}, 1000);
</script>

    </main>
</div>
</body>
</html>