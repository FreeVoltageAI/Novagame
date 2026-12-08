<?php
// research.php - NovaSektör v2 Araştırma Laboratuvarı ve Teknoloji Ağacı Sayfası
require_once __DIR__ . '/includes/header.php';

$feedbackMsg  = '';
$feedbackType = '';

// =========================================================================
// === [resolveResearchVisual] BAŞLANGICI: Araştırma görseli ve fallback ===
// =========================================================================
function resolveResearchVisual(string $key, ?string $imgField): array {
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
        $rel = 'assets/researches/' . $file;
        if (is_file(__DIR__ . '/' . $rel)) {
            return ['src' => $rel, 'is_missing' => false];
        }
    }

    if (is_file(__DIR__ . '/assets/icons/eksik.png')) {
        return ['src' => 'assets/icons/eksik.png', 'is_missing' => true];
    }

    return ['src' => null, 'is_missing' => true];
}
// =========================================================================
// === [resolveResearchVisual] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [renderResourceIcon] BAŞLANGICI: Kaynak ikonunu HTML olarak basar ===
// =========================================================================
function renderResourceIcon(string $resKey, string $label): string {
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
// === [renderResourceIcon] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [handleResearchPost] BAŞLANGICI: Teknoloji başlatma/iptal isteklerini işler ===
// =========================================================================
function handleResearchPost(PDO $pdo, TechShipEngine $techShipEngine, QueueEngine $queueEngine, int $userId, int $planetId): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return ['msg' => '', 'type' => ''];
    }

    if (isset($_POST['cancel_research_queue'])) {
        $qId = (int)$_POST['cancel_research_queue'];

        $cancelledKey = null;
        try {
            $stmtKey = $pdo->prepare("SELECT research_key FROM research_queue WHERE id = ? AND user_id = ? LIMIT 1");
            $stmtKey->execute([$qId, $userId]);
            $foundKey = $stmtKey->fetchColumn();
            if ($foundKey !== false) {
                $cancelledKey = (string)$foundKey;
            }
        } catch (Exception $e) {
            $cancelledKey = null;
        }

        $result = $techShipEngine->cancelResearchQueue($userId, $planetId, $qId);

        if (!empty($result['ok']) && $cancelledKey !== null && $cancelledKey !== '') {
            $queueEngine->recalculateResearchQueue($userId, $cancelledKey);
        }

        return [
            'msg'  => $result['msg'],
            'type' => $result['ok'] ? 'success' : 'error'
        ];
    }

    if (isset($_POST['start_research'])) {
        $rKey   = preg_replace('/[^a-z0-9_]/', '', (string)$_POST['start_research']);
        $result = $techShipEngine->startResearch($userId, $planetId, $rKey);
        return [
            'msg'  => $result['msg'],
            'type' => $result['ok'] ? 'success' : 'error'
        ];
    }

    return ['msg' => '', 'type' => ''];
}
// =========================================================================
// === [handleResearchPost] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getResearchPageData] BAŞLANGICI: Teknoloji kataloğu ve çoklu kuyruk verisi ===
// =========================================================================
function getResearchPageData(PDO $pdo, TechShipEngine $techShipEngine, array $planet, int $userId): array {
    $catalog       = $techShipEngine->getResearchCatalog();
    $userTechs     = $techShipEngine->getUserResearches($userId);
    $labLv         = (int)($planet['research_lab'] ?? 0);
    $queueCapacity = $techShipEngine->getQueueCapacity($userId);
    $maxAutoLv     = TechShipEngine::MAX_AUTOMATION_LEVEL;

    $stmtQ = $pdo->prepare("SELECT * FROM research_queue WHERE user_id = ? ORDER BY end_time ASC, id ASC");
    $stmtQ->execute([$userId]);
    $rawQueue = $stmtQ->fetchAll();

    $queueItems       = [];
    $queuedTechCounts = [];
    $queuedMaxTargets = [];

    foreach ($rawQueue as $idx => $row) {
        $qKey = (string)($row['research_key'] ?? '');
        $row['title']      = $catalog[$qKey]['name'] ?? $qKey;
        $row['is_active']  = ($idx === 0);
        $row['slot_index'] = $idx + 1;
        $queueItems[]      = $row;

        $queuedTechCounts[$qKey] = ($queuedTechCounts[$qKey] ?? 0) + 1;
        $queuedMaxTargets[$qKey] = max($queuedMaxTargets[$qKey] ?? 0, (int)($row['target_level'] ?? 0));
    }

    $activeQueue = $queueItems[0] ?? null;
    $queueFull   = count($queueItems) >= $queueCapacity;

    $categories = [
        'combat'     => ['title' => '⚔️ Savaş ve Silah Teknolojileri',   'items' => []],
        'propulsion' => ['title' => '🚀 İtki ve Hiperuzay Sürücüleri',    'items' => []],
        'intel'      => ['title' => '🛰️ İstihbarat ve Tarama Sistemleri', 'items' => []],
        'expansion'  => ['title' => '🪐 Astrofizik ve Otomasyon',        'items' => []],
        'energy'     => ['title' => '⚡ Enerji ve Altyapı Teknolojileri', 'items' => []],
    ];

    foreach ($catalog as $key => $spec) {
        $catKey      = $spec['category'] ?? 'combat';
        $currLevel   = (int)($userTechs[$key] ?? 0);
        $effectiveLv = max($currLevel, (int)($queuedMaxTargets[$key] ?? 0));
        $isAutoTech  = ($key === 'automation_tech');
        $maxCapLv    = $isAutoTech ? $maxAutoLv : null;
        $atMaxLevel  = $isAutoTech && ($effectiveLv >= $maxAutoLv);
        $reqLab      = (int)($spec['req_lab'] ?? 1);
        $cost        = $techShipEngine->getResearchCost($key, $effectiveLv, max(1, $labLv));
        $visual      = resolveResearchVisual($key, $spec['img'] ?? null);

        $canAfford = (
            $planet['metal']   >= $cost['metal'] &&
            $planet['carbon']  >= $cost['carbon'] &&
            $planet['silicon'] >= $cost['silicon']
        );

        $item = [
            'key'          => $key,
            'name'         => $spec['name'],
            'desc'         => $spec['desc'] ?? '',
            'img_src'      => $visual['src'],
            'img_missing'  => $visual['is_missing'],
            'level'        => $currLevel,
            'max_level'    => $maxCapLv,
            'at_max_level' => $atMaxLevel,
            'queued_count' => (int)($queuedTechCounts[$key] ?? 0),
            'next_level'   => $effectiveLv + 1,
            'req_lab'      => $reqLab,
            'lab_ok'       => $labLv >= $reqLab,
            'cost'         => $cost,
            'can_afford'   => $canAfford,
        ];

        if (!isset($categories[$catKey])) {
            $categories[$catKey] = ['title' => 'Diğer Teknolojiler', 'items' => []];
        }
        $categories[$catKey]['items'][] = $item;
    }

    return [
        'lab_level'      => $labLv,
        'active_queue'   => $activeQueue,
        'queue_items'    => $queueItems,
        'queue_count'    => count($queueItems),
        'queue_capacity' => $queueCapacity,
        'queue_full'     => $queueFull,
        'categories'     => $categories,
    ];
}
// =========================================================================
// === [getResearchPageData] BİTİŞİ ===
// =========================================================================


$postRes = handleResearchPost($pdo, $techShipEngine, $queueEngine, $userId, $planetId);
if ($postRes['msg'] !== '') {
    $feedbackMsg  = $postRes['msg'];
    $feedbackType = $postRes['type'];
    $planet = $economyEngine->syncPlanetResources($planetId) ?? $planet;
}

$pageData    = getResearchPageData($pdo, $techShipEngine, $planet, $userId);
$activeQueue = $pageData['active_queue'];
$mults       = $techShipEngine->getCombatMultipliers($userId);
$now         = time();
?>

<style>
    .res-header-bar { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .res-header-bar h2 { margin: 0; font-size: 17px; font-weight: 700; color: #f1f5f9; }
    .queue-banner { background: #0f172a; border: 1px solid #6366f1; border-radius: 8px; padding: 12px 16px; margin-bottom: 18px; display: flex; flex-direction: column; gap: 10px; }
    .queue-banner-top { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .queue-timer { background: #090d16; border: 1px solid #1e293b; color: #a5b4fc; font-size: 14px; font-weight: 700; padding: 5px 12px; border-radius: 6px; font-variant-numeric: tabular-nums; }
    .queue-list { display: flex; flex-wrap: wrap; gap: 8px; border-top: 1px solid #1e293b; padding-top: 10px; }
    .queue-pill { background: #090d16; border: 1px solid #334155; border-radius: 6px; padding: 5px 10px; font-size: 12px; color: #cbd5e1; display: inline-flex; align-items: center; gap: 8px; }
    .queue-pill.active { border-color: #6366f1; color: #e0e7ff; font-weight: 700; }
    .btn-cancel-q { background: rgba(239, 68, 68, 0.14); color: #fca5a5; border: 1px solid rgba(239, 68, 68, 0.35); border-radius: 4px; padding: 2px 7px; font-size: 11px; font-weight: 700; cursor: pointer; }
    .btn-cancel-q:hover { background: rgba(239, 68, 68, 0.28); color: #fff; }
    .cat-section { margin-bottom: 24px; }
    .cat-title { font-size: 14px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 12px 0; padding-bottom: 6px; border-bottom: 1px solid #1e293b; }
    .tech-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(255px, 1fr)); gap: 12px; }
    .tech-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 12px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px; transition: border-color 0.15s ease; }
    .tech-card:hover { border-color: #334155; }
    .tech-hero { display: flex; gap: 12px; align-items: flex-start; }
    .tech-thumb { width: 100px; height: 100px; border-radius: 8px; object-fit: cover; border: 1px solid #1e293b; background: #090d16; flex-shrink: 0; }
    .tech-thumb-fallback { width: 100px; height: 100px; border-radius: 8px; border: 1px dashed #334155; background: #090d16; display: inline-flex; align-items: center; justify-content: center; font-size: 36px; flex-shrink: 0; }
    .tech-meta { flex: 1; min-width: 0; }
    .tech-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 6px; }
    .tech-name { font-size: 14px; font-weight: 700; color: #f8fafc; margin: 0; line-height: 1.25; }
    .tech-lv { color: #a5b4fc; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 5px; background: rgba(129, 140, 248, 0.1); border: 1px solid rgba(129, 140, 248, 0.25); white-space: nowrap; flex-shrink: 0; }
    .tech-desc { font-size: 11.5px; color: #94a3b8; line-height: 1.38; margin: 6px 0 0 0; }
    .tech-costs { border-top: 1px solid #1e293b; padding-top: 8px; margin-bottom: 8px; display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 11px; align-items: center; }
    .cost-item { display: inline-flex; align-items: center; gap: 4px; }
    .res-icon { width: 14px; height: 14px; object-fit: contain; flex-shrink: 0; }
    .res-icon-fb { display: inline-flex; align-items: center; justify-content: center; width: 14px; height: 14px; border-radius: 3px; font-size: 9px; font-weight: 800; background: #1e293b; color: #cbd5e1; flex-shrink: 0; }
    .ok-res { color: #cbd5e1; font-weight: 600; }
    .no-res { color: #f87171; font-weight: 700; }
    .btn-tech { width: 100%; border: none; padding: 8px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; transition: background-color 0.15s ease; }
    .btn-tech.ready { background: #4f46e5; color: #fff; }
    .btn-tech.ready:hover { background: #6366f1; }
    .btn-tech.disabled { background: #1e293b; color: #64748b; cursor: not-allowed; }
</style>

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<div class="res-header-bar">
    <div>
        <h2>🔬 Bilim ve Teknoloji Araştırma Merkezi</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Aktif Koloni Laboratuvarı: <strong>Sv.<?php echo $pageData['lab_level']; ?></strong> |
            Kuyruk Kapasitesi: <strong style="color:#a5b4fc;"><?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?></strong> |
            Savaş Gücü: <strong style="color:#34d399;">x<?php echo $mults['attack']; ?></strong> |
            Filo Hızı: <strong style="color:#38bdf8;">x<?php echo $mults['speed']; ?></strong> |
            Enerji Bonusu: <strong style="color:#fbbf24;">+%<?php echo (int)($energyStatus['energy_bonus_pct'] ?? 0); ?></strong>
        </span>
    </div>
    <?php if ($pageData['lab_level'] === 0): ?>
        <a href="buildings.php" style="background:#b91c1c; color:#fff; padding:6px 12px; border-radius:6px; font-size:12px; font-weight:bold; text-decoration:none;">
            ⚠️ Önce Araştırma Laboratuvarı İnşa Et
        </a>
    <?php endif; ?>
</div>

<?php if ($activeQueue): $remSec = max(0, (int)$activeQueue['end_time'] - $now); ?>
    <div class="queue-banner">
        <div class="queue-banner-top">
            <div>
                <span style="font-size:12px; color:#c7d2fe; text-transform:uppercase; font-weight:bold;">
                    🧬 Aktif Araştırma Süreci (Kuyruk: <?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?>)
                </span>
                <div style="font-size:16px; font-weight:800; color:#ffffff; margin-top:2px;">
                    <?php echo htmlspecialchars($activeQueue['title']); ?> → Seviye <?php echo (int)$activeQueue['target_level']; ?>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:8px;">
                <div class="queue-timer" id="main-research-timer" data-end="<?php echo (int)$activeQueue['end_time']; ?>">
                    <?php echo formatDurationHms($remSec); ?>
                </div>
                <form method="POST" action="research.php" style="margin:0;">
                    <input type="hidden" name="cancel_research_queue" value="<?php echo (int)$activeQueue['id']; ?>">
                    <button type="submit" class="btn-cancel-q">İptal</button>
                </form>
            </div>
        </div>
        <?php if (count($pageData['queue_items']) > 1): ?>
            <div class="queue-list">
                <?php foreach ($pageData['queue_items'] as $qi): ?>
                    <div class="queue-pill <?php echo $qi['is_active'] ? 'active' : ''; ?>">
                        <span>#<?php echo (int)$qi['slot_index']; ?> <?php echo htmlspecialchars($qi['title']); ?> (Sv.<?php echo (int)$qi['target_level']; ?>)</span>
                        <form method="POST" action="research.php" style="margin:0; display:inline;">
                            <input type="hidden" name="cancel_research_queue" value="<?php echo (int)$qi['id']; ?>">
                            <button type="submit" class="btn-cancel-q">İptal</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php foreach ($pageData['categories'] as $cat): ?>
    <?php if (empty($cat['items'])) continue; ?>
    <section class="cat-section">
        <h3 class="cat-title"><?php echo htmlspecialchars($cat['title']); ?></h3>
        <div class="tech-grid">
            <?php foreach ($cat['items'] as $t): ?>
                <div class="tech-card">
                    <div class="tech-hero">
                        <?php if ($t['img_src'] !== null): ?>
                            <img src="<?php echo htmlspecialchars($t['img_src']); ?>"
                                 alt="<?php echo htmlspecialchars($t['name']); ?>"
                                 class="tech-thumb"
                                 title="<?php echo htmlspecialchars($t['name'] . ($t['img_missing'] ? ' (eksik.png)' : '')); ?>">
                        <?php else: ?>
                            <div class="tech-thumb-fallback" title="<?php echo htmlspecialchars($t['name']); ?>">🔬</div>
                        <?php endif; ?>

                        <div class="tech-meta">
                            <div class="tech-top">
                                <h4 class="tech-name"><?php echo htmlspecialchars($t['name']); ?></h4>
                                <span class="tech-lv">
                                    Sv.<?php echo $t['level']; ?><?php if ($t['max_level'] !== null): ?>/<?php echo $t['max_level']; ?><?php endif; ?>
                                </span>
                            </div>
                            <p class="tech-desc"><?php echo htmlspecialchars($t['desc']); ?></p>
                        </div>
                    </div>

                    <div>
                        <div class="tech-costs">
                            <span class="cost-item">
                                <?php echo renderResourceIcon('metal', 'Metal'); ?>
                                <span class="<?php echo $planet['metal'] >= $t['cost']['metal'] ? 'ok-res' : 'no-res'; ?>">
                                    <?php echo number_format($t['cost']['metal']); ?>
                                </span>
                            </span>
                            <span class="cost-item">
                                <?php echo renderResourceIcon('carbon', 'Karbon'); ?>
                                <span class="<?php echo $planet['carbon'] >= $t['cost']['carbon'] ? 'ok-res' : 'no-res'; ?>">
                                    <?php echo number_format($t['cost']['carbon']); ?>
                                </span>
                            </span>
                            <?php if ($t['cost']['silicon'] > 0): ?>
                                <span class="cost-item">
                                    <?php echo renderResourceIcon('silicon', 'Silisyum'); ?>
                                    <span class="<?php echo $planet['silicon'] >= $t['cost']['silicon'] ? 'ok-res' : 'no-res'; ?>">
                                        <?php echo number_format($t['cost']['silicon']); ?>
                                    </span>
                                </span>
                            <?php endif; ?>
                            <span class="cost-item" style="color:#94a3b8; margin-left:auto; font-variant-numeric:tabular-nums;">
                                ⏱️ <?php echo formatDurationHms((int)$t['cost']['duration']); ?> ·
                                <span style="color:<?php echo $t['lab_ok'] ? '#34d399' : '#f87171'; ?>;">Lab <?php echo $t['req_lab']; ?></span>
                            </span>
                        </div>

                        <form method="POST" action="research.php">
                            <input type="hidden" name="start_research" value="<?php echo htmlspecialchars($t['key']); ?>">
                            <?php if ($t['at_max_level']): ?>
                                <button type="button" class="btn-tech disabled" disabled>Maksimum Sv.<?php echo $t['max_level']; ?></button>
                            <?php elseif ($pageData['queue_full']): ?>
                                <button type="button" class="btn-tech disabled" disabled>Kuyruk Dolu (<?php echo $pageData['queue_capacity']; ?>/<?php echo $pageData['queue_capacity']; ?>)</button>
                            <?php elseif (!$t['lab_ok']): ?>
                                <button type="button" class="btn-tech disabled" disabled>Lab Sv.<?php echo $t['req_lab']; ?> Gerekli</button>
                            <?php elseif (!$t['can_afford']): ?>
                                <button type="button" class="btn-tech disabled" disabled>Yetersiz Hammadde</button>
                            <?php else: ?>
                                <button type="submit" class="btn-tech ready">
                                    <?php echo $activeQueue ? 'Kuyruğa Ekle (Sv.' . $t['next_level'] . ')' : 'Sv.' . $t['next_level'] . ' Araştır'; ?>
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
    const timerEl = document.getElementById('main-research-timer');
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
            setTimeout(function() { window.location.href = 'research.php'; }, 700);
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