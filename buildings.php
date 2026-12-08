<?php
// buildings.php - NovaSektör v2 Koloni Tesisleri, Madenler ve Yaşam Alanı İnşa Sayfası
require_once __DIR__ . '/includes/header.php';

$feedbackMsg  = '';
$feedbackType = '';

function resolveBuildingVisual(string $key, ?string $imgField): array {
    $candidates = [];

    if ($imgField !== null && trim($imgField) !== '') {
        $cleanImg = basename(trim($imgField));
        $candidates[] = str_ends_with(strtolower($cleanImg), '.png') ? $cleanImg : ($cleanImg . '.png');
    }

    $cleanKey = preg_replace('/[^a-z0-9_]/', '', strtolower($key));
    if ($cleanKey !== '') {
        $keyPng = $cleanKey . '.png';
        if (!in_array($keyPng, $candidates, true)) {
            $candidates[] = $keyPng;
        }
    }

    foreach ($candidates as $file) {
        $rel = 'assets/buildings/' . $file;
        if (is_file(__DIR__ . '/' . $rel)) {
            return ['src' => $rel, 'is_missing' => false];
        }
    }

    if (is_file(__DIR__ . '/assets/icons/eksik.png')) {
        return ['src' => 'assets/icons/eksik.png', 'is_missing' => true];
    }

    return ['src' => null, 'is_missing' => true];
}

function renderResourceIcon(string $resKey, string $label): string {
    $map = [
        'metal'   => ['src' => 'assets/icons/metal.png',   'fallback' => 'M'],
        'carbon'  => ['src' => 'assets/icons/carbon.png',  'fallback' => 'C'],
        'silicon' => ['src' => 'assets/icons/silicon.png', 'fallback' => 'S'],
        'helium3' => ['src' => 'assets/icons/helium3.png', 'fallback' => 'H'],
        'energy'  => ['src' => 'assets/icons/energy.png',  'fallback' => 'E'],
    ];

    $cfg = $map[$resKey] ?? ['src' => 'assets/icons/' . $resKey . '.png', 'fallback' => strtoupper(substr($resKey, 0, 1))];
    $safeSrc = htmlspecialchars($cfg['src'], ENT_QUOTES, 'UTF-8');
    $safeAlt = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $safeFb  = htmlspecialchars($cfg['fallback'], ENT_QUOTES, 'UTF-8');

    return '<img src="' . $safeSrc . '" alt="' . $safeAlt . '" title="' . $safeAlt . '" class="res-icon" loading="lazy" '
         . 'onerror="this.outerHTML=\'<span class=&quot;res-icon-fb&quot;>' . $safeFb . '</span>\';">';
}

function handleBuildingPost(PDO $pdo, BuildEngine $buildEngine, QueueEngine $queueEngine, int $planetId, int $userId): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return ['msg' => '', 'type' => ''];
    }

    if (isset($_POST['cancel_build_queue'])) {
        $qId = (int)$_POST['cancel_build_queue'];

        $cancelledKey = null;
        try {
            $stmtKey = $pdo->prepare("SELECT building_key FROM building_queue WHERE id = ? AND planet_id = ? LIMIT 1");
            $stmtKey->execute([$qId, $planetId]);
            $foundKey = $stmtKey->fetchColumn();
            if ($foundKey !== false) {
                $cancelledKey = (string)$foundKey;
            }
        } catch (Exception $e) {
            $cancelledKey = null;
        }

        $result = $buildEngine->cancelConstruction($planetId, $userId, $qId);

        if (!empty($result['ok']) && $cancelledKey !== null && $cancelledKey !== '') {
            $queueEngine->recalculateBuildingQueue($planetId, $cancelledKey);
        }

        return [
            'msg'  => $result['msg'],
            'type' => $result['ok'] ? 'success' : 'error'
        ];
    }

    if (isset($_POST['upgrade_building'])) {
        $bKey   = preg_replace('/[^a-z0-9_]/', '', (string)$_POST['upgrade_building']);
        $result = $buildEngine->startConstruction($planetId, $userId, $bKey);
        return [
            'msg'  => $result['msg'],
            'type' => $result['ok'] ? 'success' : 'error'
        ];
    }

    return ['msg' => '', 'type' => ''];
}

function getBuildingPageData(PDO $pdo, BuildEngine $buildEngine, array $planet, int $planetId, int $userId): array {
    $catalog = $buildEngine->getBuildingCatalog();
    $robotLv = (int)($planet['robot_factory'] ?? 0);

    $techShipEngine = new TechShipEngine($pdo);
    $queueCapacity  = $techShipEngine->getQueueCapacity($userId);

    $stmtQ = $pdo->prepare("SELECT * FROM building_queue WHERE planet_id = ? ORDER BY end_time ASC, id ASC");
    $stmtQ->execute([$planetId]);
    $rawQueue = $stmtQ->fetchAll();

    $queueItems       = [];
    $queuedMaxTargets = [];

    foreach ($rawQueue as $idx => $row) {
        $qKey = (string)($row['building_key'] ?? '');
        $row['title']      = $catalog[$qKey]['name'] ?? $qKey;
        $row['is_active']  = ($idx === 0);
        $row['slot_index'] = $idx + 1;
        $queueItems[]      = $row;

        $queuedMaxTargets[$qKey] = max($queuedMaxTargets[$qKey] ?? 0, (int)($row['target_level'] ?? 0));
    }

    $activeQueue = $queueItems[0] ?? null;
    $queueFull   = count($queueItems) >= $queueCapacity;

    $categories = [
        'production' => ['title' => '⛏️ Kaynak Üretim Madenleri',       'items' => []],
        'energy'     => ['title' => '⚡ Enerji Santralleri',            'items' => []],
        'facility'   => ['title' => '🏛️ Koloni Tesisleri & Yaşam Alanı', 'items' => []],
        'storage'    => ['title' => '📦 Hammadde Depoları',             'items' => []],
        'defense'    => ['title' => '🛡️ Savunma & İstihbarat',          'items' => []],
    ];

    foreach ($catalog as $key => $spec) {
        $catKey      = $spec['category'] ?? 'facility';
        $currLevel   = (int)($planet[$key] ?? 0);
        $effectiveLv = max($currLevel, (int)($queuedMaxTargets[$key] ?? 0));
        $cost        = $buildEngine->getUpgradeCost($key, $effectiveLv, $robotLv);
        $visual      = resolveBuildingVisual($key, $spec['img'] ?? null);

        $canAfford = (
            $planet['metal']   >= $cost['metal'] &&
            $planet['carbon']  >= $cost['carbon'] &&
            $planet['silicon'] >= $cost['silicon']
        );

        $item = [
            'key'         => $key,
            'name'        => $spec['name'],
            'desc'        => $spec['desc'] ?? '',
            'img'         => $spec['img'] ?? ($key . '.png'),
            'img_src'     => $visual['src'],
            'img_missing' => $visual['is_missing'],
            'level'       => $currLevel,
            'next_level'  => $effectiveLv + 1,
            'cost'        => $cost,
            'energy_use'  => (int)($spec['energy'] ?? 0),
            'can_afford'  => $canAfford,
        ];

        if (!isset($categories[$catKey])) {
            $categories[$catKey] = ['title' => 'Diğer Tesisler', 'items' => []];
        }
        $categories[$catKey]['items'][] = $item;
    }

    return [
        'active_queue'   => $activeQueue,
        'queue_items'    => $queueItems,
        'queue_count'    => count($queueItems),
        'queue_capacity' => $queueCapacity,
        'queue_full'     => $queueFull,
        'categories'     => $categories
    ];
}

$postResult = handleBuildingPost($pdo, $buildEngine, $queueEngine, $planetId, $userId);
if ($postResult['msg'] !== '') {
    $feedbackMsg  = $postResult['msg'];
    $feedbackType = $postResult['type'];
    $planet = $economyEngine->syncPlanetResources($planetId) ?? $planet;
}

$pageData    = getBuildingPageData($pdo, $buildEngine, $planet, $planetId, $userId);
$activeQueue = $pageData['active_queue'];
$now         = time();
?>

<style>
    .bld-header-bar { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .bld-header-bar h2 { margin: 0; font-size: 17px; font-weight: 700; color: #f1f5f9; }
    .queue-banner { background: #0f172a; border: 1px solid #2563eb; border-radius: 8px; padding: 12px 16px; margin-bottom: 18px; display: flex; flex-direction: column; gap: 10px; }
    .queue-banner-top { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .queue-timer { background: #090d16; border: 1px solid #1e293b; color: #38bdf8; font-size: 14px; font-weight: 700; padding: 5px 12px; border-radius: 6px; font-variant-numeric: tabular-nums; }
    .queue-list { display: flex; flex-wrap: wrap; gap: 8px; border-top: 1px solid #1e293b; padding-top: 10px; }
    .queue-pill { background: #090d16; border: 1px solid #334155; border-radius: 6px; padding: 5px 10px; font-size: 12px; color: #cbd5e1; display: inline-flex; align-items: center; gap: 8px; }
    .queue-pill.active { border-color: #2563eb; color: #eff6ff; font-weight: 700; }
    .btn-cancel-q { background: rgba(239, 68, 68, 0.14); color: #fca5a5; border: 1px solid rgba(239, 68, 68, 0.35); border-radius: 4px; padding: 2px 7px; font-size: 11px; font-weight: 700; cursor: pointer; }
    .btn-cancel-q:hover { background: rgba(239, 68, 68, 0.28); color: #fff; }
    .cat-section { margin-bottom: 24px; }
    .cat-title { font-size: 14px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 12px 0; padding-bottom: 6px; border-bottom: 1px solid #1e293b; }
    .bld-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(255px, 1fr)); gap: 12px; }
    .bld-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 12px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px; transition: border-color 0.15s ease; }
    .bld-card:hover { border-color: #334155; }
    .bld-card.highlight-lq { border-color: rgba(16, 185, 129, 0.45); }
    .bld-hero { display: flex; gap: 12px; align-items: flex-start; }
    .bld-thumb { width: 100px; height: 100px; border-radius: 8px; object-fit: cover; border: 1px solid #1e293b; background: #090d16; flex-shrink: 0; }
    .bld-thumb-fallback { width: 100px; height: 100px; border-radius: 8px; border: 1px dashed #334155; background: #090d16; display: inline-flex; align-items: center; justify-content: center; font-size: 36px; flex-shrink: 0; }
    .bld-meta { flex: 1; min-width: 0; }
    .bld-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 6px; }
    .bld-name { font-size: 14px; font-weight: 700; color: #f8fafc; margin: 0; line-height: 1.25; }
    .bld-lv { color: #38bdf8; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 5px; background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.2); white-space: nowrap; flex-shrink: 0; }
    .bld-desc { font-size: 11.5px; color: #94a3b8; line-height: 1.38; margin: 6px 0 0 0; }
    .bld-costs { border-top: 1px solid #1e293b; padding-top: 8px; margin-bottom: 8px; display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 11px; align-items: center; }
    .cost-item { display: inline-flex; align-items: center; gap: 4px; }
    .res-icon { width: 14px; height: 14px; object-fit: contain; flex-shrink: 0; }
    .res-icon-fb { display: inline-flex; align-items: center; justify-content: center; width: 14px; height: 14px; border-radius: 3px; font-size: 9px; font-weight: 800; background: #1e293b; color: #cbd5e1; flex-shrink: 0; }
    .ok-res { color: #cbd5e1; font-weight: 600; }
    .no-res { color: #f87171; font-weight: 700; }
    .btn-build { width: 100%; border: none; padding: 8px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; transition: background-color 0.15s ease; }
    .btn-build.ready { background: #2563eb; color: #fff; }
    .btn-build.ready:hover { background: #3b82f6; }
    .btn-build.disabled { background: #1e293b; color: #64748b; cursor: not-allowed; }
</style>

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<div class="bld-header-bar">
    <div>
        <h2>🏗️ Koloni Tesisleri ve Yapı Yönetimi</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Robot Fabrikası: <strong>Sv.<?php echo (int)$planet['robot_factory']; ?></strong> |
            Yaşam Alanı: <strong style="color:#34d399;">Sv.<?php echo (int)($planet['living_quarters'] ?? 0); ?></strong>
            (Kapasite: <?php echo number_format($popStatus['max_population']); ?> / İhtiyaç: <?php echo number_format($popStatus['required_workers']); ?>) |
            Kuyruk: <strong style="color:#38bdf8;"><?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?></strong>
        </span>
    </div>
    <div style="font-size:12px; color:#cbd5e1;">
        Üretim Çarpanı: <strong style="color:#38bdf8;">x<?php echo $hourlyRates['total_mult']; ?></strong>
    </div>
</div>

<?php if ($activeQueue): $remSec = max(0, (int)$activeQueue['end_time'] - $now); ?>
    <div class="queue-banner">
        <div class="queue-banner-top">
            <div>
                <span style="font-size:12px; color:#93c5fd; text-transform:uppercase; font-weight:bold;">
                    🔨 Aktif İnşaat Devam Ediyor (Kuyruk: <?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?>)
                </span>
                <div style="font-size:16px; font-weight:800; color:#ffffff; margin-top:2px;">
                    <?php echo htmlspecialchars($activeQueue['title']); ?> → Seviye <?php echo (int)$activeQueue['target_level']; ?>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:8px;">
                <div class="queue-timer" id="main-build-timer" data-end="<?php echo (int)$activeQueue['end_time']; ?>">
                    <?php echo formatDurationHms($remSec); ?>
                </div>
                <form method="POST" action="buildings.php" style="margin:0;">
                    <input type="hidden" name="cancel_build_queue" value="<?php echo (int)$activeQueue['id']; ?>">
                    <button type="submit" class="btn-cancel-q">İptal</button>
                </form>
            </div>
        </div>
        <?php if (count($pageData['queue_items']) > 1): ?>
            <div class="queue-list">
                <?php foreach ($pageData['queue_items'] as $qi): ?>
                    <div class="queue-pill <?php echo $qi['is_active'] ? 'active' : ''; ?>">
                        <span>#<?php echo (int)$qi['slot_index']; ?> <?php echo htmlspecialchars($qi['title']); ?> (Sv.<?php echo (int)$qi['target_level']; ?>)</span>
                        <form method="POST" action="buildings.php" style="margin:0; display:inline;">
                            <input type="hidden" name="cancel_build_queue" value="<?php echo (int)$qi['id']; ?>">
                            <button type="submit" class="btn-cancel-q">İptal</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php foreach ($pageData['categories'] as $catKey => $cat): ?>
    <?php if (empty($cat['items'])) continue; ?>
    <section class="cat-section">
        <h3 class="cat-title"><?php echo htmlspecialchars($cat['title']); ?></h3>
        <div class="bld-grid">
            <?php foreach ($cat['items'] as $b):
                $isLQ = ($b['key'] === 'living_quarters');
            ?>
                <div class="bld-card <?php echo $isLQ ? 'highlight-lq' : ''; ?>">
                    <div class="bld-hero">
                        <?php if ($b['img_src'] !== null): ?>
                            <img src="<?php echo htmlspecialchars($b['img_src']); ?>"
                                 alt="<?php echo htmlspecialchars($b['name']); ?>"
                                 class="bld-thumb"
                                 title="<?php echo htmlspecialchars($b['name'] . ($b['img_missing'] ? ' (eksik.png)' : '')); ?>">
                        <?php else: ?>
                            <div class="bld-thumb-fallback" title="<?php echo htmlspecialchars($b['name']); ?>">
                                <?php echo $isLQ ? '🏘️' : '🏗️'; ?>
                            </div>
                        <?php endif; ?>

                        <div class="bld-meta">
                            <div class="bld-top">
                                <h4 class="bld-name"><?php echo htmlspecialchars($b['name']); ?></h4>
                                <span class="bld-lv">Sv.<?php echo $b['level']; ?></span>
                            </div>
                            <p class="bld-desc"><?php echo htmlspecialchars($b['desc']); ?></p>
                        </div>
                    </div>

                    <div>
                        <div class="bld-costs">
                            <span class="cost-item">
                                <?php echo renderResourceIcon('metal', 'Metal'); ?>
                                <span class="<?php echo $planet['metal'] >= $b['cost']['metal'] ? 'ok-res' : 'no-res'; ?>">
                                    <?php echo number_format($b['cost']['metal']); ?>
                                </span>
                            </span>
                            <span class="cost-item">
                                <?php echo renderResourceIcon('carbon', 'Karbon'); ?>
                                <span class="<?php echo $planet['carbon'] >= $b['cost']['carbon'] ? 'ok-res' : 'no-res'; ?>">
                                    <?php echo number_format($b['cost']['carbon']); ?>
                                </span>
                            </span>
                            <?php if ($b['cost']['silicon'] > 0): ?>
                                <span class="cost-item">
                                    <?php echo renderResourceIcon('silicon', 'Silisyum'); ?>
                                    <span class="<?php echo $planet['silicon'] >= $b['cost']['silicon'] ? 'ok-res' : 'no-res'; ?>">
                                        <?php echo number_format($b['cost']['silicon']); ?>
                                    </span>
                                </span>
                            <?php endif; ?>
                            <span class="cost-item" style="color:#94a3b8; margin-left:auto; font-variant-numeric:tabular-nums;">
                                ⏱️ <?php echo formatDurationHms((int)$b['cost']['duration']); ?><?php if ($b['energy_use'] > 0): ?> · <?php echo renderResourceIcon('energy', 'Enerji') . $b['energy_use']; ?><?php endif; ?>
                            </span>
                        </div>

                        <form method="POST" action="buildings.php">
                            <input type="hidden" name="upgrade_building" value="<?php echo htmlspecialchars($b['key']); ?>">
                            <?php if ($pageData['queue_full']): ?>
                                <button type="button" class="btn-build disabled" disabled>Kuyruk Dolu (<?php echo $pageData['queue_capacity']; ?>/<?php echo $pageData['queue_capacity']; ?>)</button>
                            <?php elseif (!$b['can_afford']): ?>
                                <button type="button" class="btn-build disabled" disabled>Yetersiz Hammadde</button>
                            <?php else: ?>
                                <button type="submit" class="btn-build ready">
                                    <?php echo $activeQueue ? 'Kuyruğa Ekle (Sv.' . $b['next_level'] . ')' : ('Sv.' . $b['next_level'] . ' İnşa Et'); ?>
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<script>
(function() {
    const timerEl = document.getElementById('main-build-timer');
    if (!timerEl) return;

    function formatHms(totalSec) {
        const s = Math.max(0, Math.floor(totalSec));
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const r = s % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    const endTs = parseInt(timerEl.getAttribute('data-end'), 10);
    const interval = setInterval(function() {
        const now = Math.floor(Date.now() / 1000);
        const diff = endTs - now;
        if (diff <= 0) {
            timerEl.textContent = '00:00:00';
            clearInterval(interval);
            setTimeout(function() { window.location.href = 'buildings.php'; }, 700);
        } else {
            timerEl.textContent = formatHms(diff);
        }
    }, 1000);
})();
</script>

    </main>
</div>
</body>
</html>