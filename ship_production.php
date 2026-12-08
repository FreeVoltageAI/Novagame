<?php
// ship_production.php - NovaSektör v2 Uzay Tersanesi ve Filo Üretim Sayfası
require_once __DIR__ . '/includes/header.php';

$feedbackMsg  = '';
$feedbackType = '';

function resolveShipVisual(string $key, ?string $imgField): array {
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
        if ($cleanKey === 'espionage_probe') {
            $candidates[] = 'espionage_prob.png';
        }
    }

    foreach ($candidates as $file) {
        $rel = 'assets/ships/' . $file;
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
    ];

    $cfg = $map[$resKey] ?? ['src' => 'assets/icons/' . $resKey . '.png', 'fallback' => strtoupper(substr($resKey, 0, 1))];
    $safeSrc = htmlspecialchars($cfg['src'], ENT_QUOTES, 'UTF-8');
    $safeAlt = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $safeFb  = htmlspecialchars($cfg['fallback'], ENT_QUOTES, 'UTF-8');

    return '<img src="' . $safeSrc . '" alt="' . $safeAlt . '" title="' . $safeAlt . '" class="res-icon" loading="lazy" '
         . 'onerror="this.outerHTML=\'<span class=&quot;res-icon-fb&quot;>' . $safeFb . '</span>\';">';
}

function handleShipyardPost(PDO $pdo, TechShipEngine $techShipEngine, QueueEngine $queueEngine, int $planetId, int $userId): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return ['msg' => '', 'type' => ''];
    }

    if (isset($_POST['move_ship_queue'], $_POST['move_dir'])) {
        $qId = (int)$_POST['move_ship_queue'];
        $dir = $_POST['move_dir'] === 'up' ? 'up' : ($_POST['move_dir'] === 'down' ? 'down' : '');

        if ($qId <= 0 || $dir === '') {
            return ['msg' => 'Geçersiz sıralama isteği.', 'type' => 'error'];
        }

        try {
            $pdo->beginTransaction();

            $stmtP = $pdo->prepare("SELECT id FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            if (!$stmtP->fetch()) {
                $pdo->rollBack();
                return ['msg' => 'Gezegen bulunamadı.', 'type' => 'error'];
            }

            $qCols = $pdo->query("SHOW COLUMNS FROM shipyard_queue")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('priority', $qCols, true)) {
                $pdo->rollBack();
                return ['msg' => 'shipyard_queue tablosunda priority sütunu bulunamadı.', 'type' => 'error'];
            }

            // Mevcut kuyruğu öncelik sırasıyla çek ve gerekiyorsa 1..N normalize et
            $stmtAll = $pdo->prepare("SELECT id, priority FROM shipyard_queue WHERE planet_id = ? ORDER BY priority ASC, id ASC FOR UPDATE");
            $stmtAll->execute([$planetId]);
            $rows = $stmtAll->fetchAll();

            $idxFound = -1;
            foreach ($rows as $i => $r) {
                $expectedPrio = $i + 1;
                if ((int)$r['priority'] !== $expectedPrio) {
                    $pdo->prepare("UPDATE shipyard_queue SET priority = ? WHERE id = ?")->execute([$expectedPrio, (int)$r['id']]);
                    $rows[$i]['priority'] = $expectedPrio;
                }
                if ((int)$r['id'] === $qId) {
                    $idxFound = $i;
                }
            }

            if ($idxFound === -1) {
                $pdo->rollBack();
                return ['msg' => 'Sipariş bulunamadı veya tamamlandı.', 'type' => 'error'];
            }

            $swapIdx = ($dir === 'up') ? ($idxFound - 1) : ($idxFound + 1);
            if ($swapIdx < 0 || $swapIdx >= count($rows)) {
                $pdo->rollBack();
                return ['msg' => 'Sipariş zaten listenin en ucunda.', 'type' => 'success'];
            }

            $curId   = (int)$rows[$idxFound]['id'];
            $curPrio = (int)$rows[$idxFound]['priority'];
            $swpId   = (int)$rows[$swapIdx]['id'];
            $swpPrio = (int)$rows[$swapIdx]['priority'];

            $upd = $pdo->prepare("UPDATE shipyard_queue SET priority = ? WHERE id = ?");
            $upd->execute([$swpPrio, $curId]);
            $upd->execute([$curPrio, $swpId]);

            $pdo->commit();
            $queueEngine->recalculateShipyardQueue($planetId);

            return ['msg' => 'Üretim kuyruğu önceliği güncellendi.', 'type' => 'success'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['msg' => 'Sıralama güncellenirken hata oluştu.', 'type' => 'error'];
        }
    }

    if (isset($_POST['cancel_ship_queue'])) {
        $qId    = (int)$_POST['cancel_ship_queue'];
        $result = $techShipEngine->cancelShipyardQueue($planetId, $userId, $qId);
        if (!empty($result['ok'])) {
            $queueEngine->recalculateShipyardQueue($planetId);
        }
        return [
            'msg'  => $result['msg'],
            'type' => $result['ok'] ? 'success' : 'error'
        ];
    }

    if (isset($_POST['build_ship_key'])) {
        $shipKey  = preg_replace('/[^a-z0-9_]/', '', (string)$_POST['build_ship_key']);
        $quantity = max(1, min(10000, (int)($_POST['quantity'] ?? 1)));

        $result = $techShipEngine->buildShips($planetId, $userId, $shipKey, $quantity);
        return [
            'msg'  => $result['msg'],
            'type' => $result['ok'] ? 'success' : 'error'
        ];
    }

    return ['msg' => '', 'type' => ''];
}

function getShipyardPageData(PDO $pdo, TechShipEngine $techShipEngine, array $planet, int $planetId, int $userId): array {
    $catalog       = $techShipEngine->getShipCatalog();
    $shipyardLv    = (int)($planet['shipyard'] ?? 0);
    $speedMult     = 1.0 + (max(0, $shipyardLv - 1) * 0.12);
    $queueCapacity = $techShipEngine->getQueueCapacity($userId);

    $stmtOwned = $pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ?");
    $stmtOwned->execute([$planetId]);
    $ownedMap = [];
    foreach ($stmtOwned->fetchAll() as $row) {
        $ownedMap[$row['ship_key']] = (int)$row['quantity'];
    }

    $qCols   = $pdo->query("SHOW COLUMNS FROM shipyard_queue")->fetchAll(PDO::FETCH_COLUMN);
    $orderBy = in_array('priority', $qCols, true) ? "priority ASC, id ASC" : "end_time ASC, id ASC";

    $stmtQ = $pdo->prepare("SELECT * FROM shipyard_queue WHERE planet_id = ? ORDER BY {$orderBy}");
    $stmtQ->execute([$planetId]);
    $queueList = $stmtQ->fetchAll();
    foreach ($queueList as &$qItem) {
        $qItem['title'] = $catalog[$qItem['ship_key']]['name'] ?? $qItem['ship_key'];
    }
    unset($qItem);

    $queueFull = count($queueList) >= $queueCapacity;

    $roles = [
        'combat'    => ['title' => '⚔️ Savaş Filosu Gemileri',             'items' => []],
        'transport' => ['title' => '📦 Nakliye ve Lojistik Gemileri',     'items' => []],
        'mining'    => ['title' => '⛏️ Madencilik ve Kaynak Gemileri',     'items' => []],
        'espionage' => ['title' => '🛰️ İstihbarat Sondaları',             'items' => []],
        'colonize'  => ['title' => '🪐 Kolonizasyon Gemileri',             'items' => []],
    ];

    foreach ($catalog as $key => $spec) {
        $roleKey  = $spec['role'] ?? 'combat';
        $reqYard  = (int)($spec['req_shipyard'] ?? 1);
        $unitTime = max(2, (int)round($spec['time'] / $speedMult));
        $visual   = resolveShipVisual($key, $spec['img'] ?? null);

        $maxM = $spec['metal']   > 0 ? (int)floor($planet['metal']   / $spec['metal'])   : 9999;
        $maxC = $spec['carbon']  > 0 ? (int)floor($planet['carbon']  / $spec['carbon'])  : 9999;
        $maxS = $spec['silicon'] > 0 ? (int)floor($planet['silicon'] / $spec['silicon']) : 9999;
        $maxBuildable = max(0, min($maxM, $maxC, $maxS, 10000));

        $item = [
            'key'           => $key,
            'name'          => $spec['name'],
            'desc'          => $spec['desc'],
            'img_src'       => $visual['src'],
            'img_missing'   => $visual['is_missing'],
            'owned'         => $ownedMap[$key] ?? 0,
            'metal'         => $spec['metal'],
            'carbon'        => $spec['carbon'],
            'silicon'       => $spec['silicon'],
            'att'           => $spec['att'],
            'def'           => $spec['def'],
            'cargo'         => $spec['cargo'],
            'fuel'          => $spec['fuel'],
            'unit_time'     => $unitTime,
            'req_shipyard'  => $reqYard,
            'yard_ok'       => $shipyardLv >= $reqYard,
            'max_buildable' => $maxBuildable,
        ];

        if (!isset($roles[$roleKey])) {
            $roles[$roleKey] = ['title' => 'Diğer Gemiler', 'items' => []];
        }
        $roles[$roleKey]['items'][] = $item;
    }

    return [
        'shipyard_level' => $shipyardLv,
        'queue_list'     => $queueList,
        'queue_count'    => count($queueList),
        'queue_capacity' => $queueCapacity,
        'queue_full'     => $queueFull,
        'roles'          => $roles,
    ];
}

$postRes = handleShipyardPost($pdo, $techShipEngine, $queueEngine, $planetId, $userId);
if ($postRes['msg'] !== '') {
    $feedbackMsg  = $postRes['msg'];
    $feedbackType = $postRes['type'];
    $planet = $economyEngine->syncPlanetResources($planetId) ?? $planet;
}

$pageData  = getShipyardPageData($pdo, $techShipEngine, $planet, $planetId, $userId);
$queueList = $pageData['queue_list'];
$now       = time();
?>

<style>
    .yard-header { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .yard-header h2 { margin: 0; font-size: 17px; font-weight: 700; color: #f1f5f9; }
    .queue-box { background: #0f172a; border: 1px solid #0284c7; border-radius: 8px; padding: 12px 16px; margin-bottom: 18px; }
    .queue-box h4 { margin: 0 0 8px 0; color: #38bdf8; font-size: 13px; }
    .q-row { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 6px 10px; background: #090d16; border: 1px solid #1e293b; border-radius: 6px; margin-bottom: 5px; font-size: 12.5px; }
    .q-row:last-child { margin-bottom: 0; }
    .q-right { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .q-badge { background: rgba(2, 132, 199, 0.2); border: 1px solid rgba(56, 189, 248, 0.35); color: #38bdf8; padding: 2px 9px; border-radius: 5px; font-weight: 700; font-size: 11.5px; font-variant-numeric: tabular-nums; }
    .btn-move-q { background: rgba(56, 189, 248, 0.12); color: #bae6fd; border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 4px; padding: 2px 6px; font-size: 11px; font-weight: 700; cursor: pointer; line-height: 1.2; }
    .btn-move-q:hover:not(:disabled) { background: rgba(56, 189, 248, 0.26); color: #fff; }
    .btn-move-q:disabled { opacity: 0.3; cursor: not-allowed; }
    .btn-cancel-q { background: rgba(239, 68, 68, 0.14); color: #fca5a5; border: 1px solid rgba(239, 68, 68, 0.35); border-radius: 4px; padding: 2px 7px; font-size: 11px; font-weight: 700; cursor: pointer; }
    .btn-cancel-q:hover { background: rgba(239, 68, 68, 0.28); color: #fff; }
    .cat-section { margin-bottom: 24px; }
    .cat-title { font-size: 14px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 12px 0; padding-bottom: 6px; border-bottom: 1px solid #1e293b; }
    .ship-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(265px, 1fr)); gap: 12px; }
    .ship-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 12px; display: flex; flex-direction: column; justify-content: space-between; gap: 9px; transition: border-color 0.15s ease; }
    .ship-card:hover { border-color: #334155; }
    .ship-hero { display: flex; gap: 12px; align-items: flex-start; }
    .ship-thumb { width: 100px; height: 100px; border-radius: 8px; object-fit: cover; border: 1px solid #1e293b; background: #090d16; flex-shrink: 0; }
    .ship-thumb-fallback { width: 100px; height: 100px; border-radius: 8px; border: 1px dashed #334155; background: #090d16; display: inline-flex; align-items: center; justify-content: center; font-size: 36px; flex-shrink: 0; }
    .ship-meta { flex: 1; min-width: 0; }
    .ship-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 6px; }
    .ship-name { font-size: 14px; font-weight: 700; color: #f8fafc; margin: 0; line-height: 1.25; }
    .ship-owned { color: #34d399; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 5px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.25); white-space: nowrap; flex-shrink: 0; }
    .ship-desc { font-size: 11.5px; color: #94a3b8; line-height: 1.38; margin: 6px 0 0 0; }
    .ship-specs { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; border-top: 1px solid #1e293b; border-bottom: 1px solid #1e293b; padding: 6px 2px; text-align: center; font-size: 10.5px; }
    .ship-specs span { color: #64748b; display: block; }
    .ship-specs strong { color: #e2e8f0; font-size: 11.5px; }
    .ship-costs { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 11px; margin-bottom: 8px; align-items: center; }
    .cost-item { display: inline-flex; align-items: center; gap: 4px; }
    .res-icon { width: 14px; height: 14px; object-fit: contain; flex-shrink: 0; }
    .res-icon-fb { display: inline-flex; align-items: center; justify-content: center; width: 14px; height: 14px; border-radius: 3px; font-size: 9px; font-weight: 800; background: #1e293b; color: #cbd5e1; flex-shrink: 0; }
    .ok-res { color: #cbd5e1; font-weight: 600; }
    .no-res { color: #f87171; font-weight: 700; }
    .order-form { display: flex; gap: 6px; align-items: center; }
    .qty-input { width: 68px; background: #090d16; border: 1px solid #334155; color: #fff; padding: 7px 6px; border-radius: 6px; font-size: 12px; font-weight: 700; text-align: center; }
    .btn-order { flex: 1; background: #0284c7; color: #fff; border: none; padding: 8px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; transition: background-color 0.15s ease; }
    .btn-order:hover { background: #0369a1; }
    .btn-order:disabled { background: #1e293b; color: #64748b; cursor: not-allowed; }
</style>

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<div class="yard-header">
    <div>
        <h2>🚀 Uzay Tersanesi ve Gemi İnşa Hangarı</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Aktif Tersane Seviyesi: <strong>Sv.<?php echo $pageData['shipyard_level']; ?></strong> |
            Kuyruk: <strong style="color:#38bdf8;"><?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?></strong>
        </span>
    </div>
    <?php if ($pageData['shipyard_level'] === 0): ?>
        <a href="buildings.php" style="background:#b91c1c; color:#fff; padding:6px 12px; border-radius:6px; font-size:12px; font-weight:bold; text-decoration:none;">
            ⚠️ Önce Uzay Tersanesi İnşa Et
        </a>
    <?php endif; ?>
</div>

<?php if (!empty($queueList)): ?>
    <?php $qTotal = count($queueList); ?>
    <div class="queue-box">
        <h4>🔨 Tersane Üretim Kuyruğu (<?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?> Sipariş)</h4>
        <?php foreach ($queueList as $idx => $q): $rem = max(0, (int)$q['end_time'] - $now); ?>
            <div class="q-row">
                <span>
                    <strong>#<?php echo $idx + 1; ?> · <?php echo (int)$q['quantity']; ?>x <?php echo htmlspecialchars($q['title']); ?></strong>
                </span>
                <div class="q-right">
                    <span class="q-badge ship-timer" data-end="<?php echo (int)$q['end_time']; ?>">
                        <?php echo formatDurationHms($rem); ?>
                    </span>

                    <form method="POST" action="ship_production.php" style="margin:0; display:inline;">
                        <input type="hidden" name="move_ship_queue" value="<?php echo (int)$q['id']; ?>">
                        <input type="hidden" name="move_dir" value="up">
                        <button type="submit" class="btn-move-q" title="Yukarı Taşı" <?php echo $idx === 0 ? 'disabled' : ''; ?>>▲</button>
                    </form>

                    <form method="POST" action="ship_production.php" style="margin:0; display:inline;">
                        <input type="hidden" name="move_ship_queue" value="<?php echo (int)$q['id']; ?>">
                        <input type="hidden" name="move_dir" value="down">
                        <button type="submit" class="btn-move-q" title="Aşağı Taşı" <?php echo $idx === $qTotal - 1 ? 'disabled' : ''; ?>>▼</button>
                    </form>

                    <form method="POST" action="ship_production.php" style="margin:0; display:inline;">
                        <input type="hidden" name="cancel_ship_queue" value="<?php echo (int)$q['id']; ?>">
                        <button type="submit" class="btn-cancel-q">İptal</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php foreach ($pageData['roles'] as $role): ?>
    <?php if (empty($role['items'])) continue; ?>
    <section class="cat-section">
        <h3 class="cat-title"><?php echo htmlspecialchars($role['title']); ?></h3>
        <div class="ship-grid">
            <?php foreach ($role['items'] as $s): ?>
                <div class="ship-card">
                    <div class="ship-hero">
                        <?php if ($s['img_src'] !== null): ?>
                            <img src="<?php echo htmlspecialchars($s['img_src']); ?>"
                                 alt="<?php echo htmlspecialchars($s['name']); ?>"
                                 class="ship-thumb"
                                 title="<?php echo htmlspecialchars($s['name'] . ($s['img_missing'] ? ' (eksik.png)' : '')); ?>">
                        <?php else: ?>
                            <div class="ship-thumb-fallback" title="<?php echo htmlspecialchars($s['name']); ?>">🚀</div>
                        <?php endif; ?>

                        <div class="ship-meta">
                            <div class="ship-top">
                                <h4 class="ship-name"><?php echo htmlspecialchars($s['name']); ?></h4>
                                <span class="ship-owned"><?php echo number_format($s['owned']); ?></span>
                            </div>
                            <p class="ship-desc"><?php echo htmlspecialchars($s['desc']); ?></p>
                        </div>
                    </div>

                    <div class="ship-specs">
                        <div><span>Saldırı</span><strong><?php echo number_format($s['att']); ?></strong></div>
                        <div><span>Zırh</span><strong><?php echo number_format($s['def']); ?></strong></div>
                        <div><span>Kargo</span><strong><?php echo number_format($s['cargo']); ?></strong></div>
                        <div><span>Yakıt</span><strong><?php echo number_format($s['fuel']); ?></strong></div>
                    </div>

                    <div>
                        <div class="ship-costs">
                            <span class="cost-item">
                                <?php echo renderResourceIcon('metal', 'Metal'); ?>
                                <span class="<?php echo $planet['metal'] >= $s['metal'] ? 'ok-res' : 'no-res'; ?>">
                                    <?php echo number_format($s['metal']); ?>
                                </span>
                            </span>
                            <span class="cost-item">
                                <?php echo renderResourceIcon('carbon', 'Karbon'); ?>
                                <span class="<?php echo $planet['carbon'] >= $s['carbon'] ? 'ok-res' : 'no-res'; ?>">
                                    <?php echo number_format($s['carbon']); ?>
                                </span>
                            </span>
                            <?php if ($s['silicon'] > 0): ?>
                                <span class="cost-item">
                                    <?php echo renderResourceIcon('silicon', 'Silisyum'); ?>
                                    <span class="<?php echo $planet['silicon'] >= $s['silicon'] ? 'ok-res' : 'no-res'; ?>">
                                        <?php echo number_format($s['silicon']); ?>
                                    </span>
                                </span>
                            <?php endif; ?>
                            <span class="cost-item" style="color:#94a3b8; margin-left:auto; font-variant-numeric:tabular-nums;">
                                ⏱️ <?php echo formatDurationHms((int)$s['unit_time']); ?> ·
                                <span style="color:<?php echo $s['yard_ok'] ? '#34d399' : '#f87171'; ?>;">Tersane <?php echo $s['req_shipyard']; ?></span>
                            </span>
                        </div>

                        <?php if (!$s['yard_ok']): ?>
                            <button type="button" class="btn-order" style="width:100%;" disabled>
                                Tersane Sv.<?php echo $s['req_shipyard']; ?> Gerekli
                            </button>
                        <?php elseif ($pageData['queue_full']): ?>
                            <button type="button" class="btn-order" style="width:100%;" disabled>
                                Kuyruk Dolu (<?php echo $pageData['queue_count']; ?>/<?php echo $pageData['queue_capacity']; ?>)
                            </button>
                        <?php elseif ($s['max_buildable'] < 1): ?>
                            <button type="button" class="btn-order" style="width:100%;" disabled>
                                Yetersiz Hammadde
                            </button>
                        <?php else: ?>
                            <form method="POST" action="ship_production.php" class="order-form">
                                <input type="hidden" name="build_ship_key" value="<?php echo htmlspecialchars($s['key']); ?>">
                                <input type="number" name="quantity" class="qty-input" value="1" min="1" max="<?php echo $s['max_buildable']; ?>" title="Maksimum: <?php echo $s['max_buildable']; ?>">
                                <button type="submit" class="btn-order">Üret (Max: <?php echo $s['max_buildable']; ?>)</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<script>
(function() {
    const timers = document.querySelectorAll('.ship-timer[data-end]');
    if (!timers.length) return;

    function formatHms(totalSec) {
        const s = Math.max(0, Math.floor(totalSec));
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const r = s % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    const interval = setInterval(function() {
        const now = Math.floor(Date.now() / 1000);
        let completed = false;

        timers.forEach(function(el) {
            const endTs = parseInt(el.getAttribute('data-end'), 10);
            const diff = endTs - now;
            if (diff <= 0) {
                el.textContent = '00:00:00';
                completed = true;
            } else {
                el.textContent = formatHms(diff);
            }
        });

        if (completed) {
            clearInterval(interval);
            setTimeout(function() { window.location.href = 'ship_production.php'; }, 700);
        }
    }, 1000);
})();
</script>

    </main>
</div>
</body>
</html>