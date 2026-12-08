<?php
// galaxy.php - NovaSektör v2 10x8 Uzay Sektör Haritası ve Hover Bilgi Penceresi
require_once __DIR__ . '/includes/header.php';

// =========================================================================
// === [resolveSectorVisual] BAŞLANGICI: Varyant destekli görsel çözücü ===
// =========================================================================
function resolveSectorVisual(array $candidates, string $fallbackEmoji = '🪐', int $variantSeed = 0): array {
    static $availableFiles = null;

    if ($availableFiles === null) {
        $availableFiles = [];
        $dir = __DIR__ . '/assets/planets';
        if (is_dir($dir)) {
            foreach (scandir($dir) as $f) {
                if (str_ends_with(strtolower($f), '.png')) {
                    $availableFiles[strtolower($f)] = $f;
                }
            }
        }
    }

    // 1. Önce aday listesinden tüm mevcut varyantları topla
    $exactPool = [];
    foreach ($candidates as $file) {
        $clean = strtolower(basename(trim($file)));
        if ($clean === '') continue;
        if (!str_ends_with($clean, '.png')) {
            $clean .= '.png';
        }
        if (isset($availableFiles[$clean])) {
            $exactPool[] = $availableFiles[$clean];
        }
    }
    if (!empty($exactPool)) {
        $pick = $exactPool[abs($variantSeed) % count($exactPool)];
        return ['src' => 'assets/planets/' . $pick, 'is_missing' => false, 'emoji' => $fallbackEmoji];
    }

    // 2. Kısmi anahtar kelime eşleşmesi (klasördeki tüm varyantları havuza al)
    $stemPool = [];
    foreach ($candidates as $file) {
        $stem = preg_replace('/\.png$/i', '', strtolower(basename(trim($file))));
        $stem = preg_replace('/[0-9_]+$/', '', $stem);
        if ($stem === '' || str_starts_with($stem, 'pirate_outpost') || $stem === 'unexplored') continue;

        foreach ($availableFiles as $lowerName => $realName) {
            if (str_contains($lowerName, $stem) && !in_array($realName, $stemPool, true)) {
                $stemPool[] = $realName;
            }
        }
    }
    if (!empty($stemPool)) {
        sort($stemPool);
        $pick = $stemPool[abs($variantSeed) % count($stemPool)];
        return ['src' => 'assets/planets/' . $pick, 'is_missing' => false, 'emoji' => $fallbackEmoji];
    }

    // 3. Genel gezegen görseli havuzu (korsan ve anomali dosyaları hariç)
    $isSpecial = false;
    foreach ($candidates as $c) {
        if (str_contains(strtolower($c), 'pirate') || str_contains(strtolower($c), 'unexplored')) {
            $isSpecial = true;
            break;
        }
    }

    if (!$isSpecial && !empty($availableFiles)) {
        $genericPlanets = [];
        foreach ($availableFiles as $lowerName => $realName) {
            if (!str_contains($lowerName, 'pirate') && !str_contains($lowerName, 'unexplored')) {
                $genericPlanets[] = $realName;
            }
        }
        if (!empty($genericPlanets)) {
            sort($genericPlanets);
            $pick = $genericPlanets[abs($variantSeed) % count($genericPlanets)];
            return ['src' => 'assets/planets/' . $pick, 'is_missing' => false, 'emoji' => $fallbackEmoji];
        }
    }

    if (is_file(__DIR__ . '/assets/icons/eksik.png')) {
        return ['src' => 'assets/icons/eksik.png', 'is_missing' => true, 'emoji' => $fallbackEmoji];
    }

    return ['src' => null, 'is_missing' => true, 'emoji' => $fallbackEmoji];
}
// =========================================================================
// === [resolveSectorVisual] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getSectorProfile] BAŞLANGICI: Sektör koordinatına göre sınıf profili ===
// =========================================================================
function getSectorProfile(int $x, int $y, int $seed): array {
    $profiles = [
        [
            'class_name' => 'Volkanik / Sıcak Kuşak',
            'temp'       => '+160°C / +310°C',
            'fields'     => 140 + ($seed % 35),
            'bonus'      => '+%25 Güneş Enerjisi · +%10 Metal',
            'candidates' => ['volcanic.png', 'volcanic1.png', 'volcanic2.png', 'volcanic3.png', 'lava.png', 'lava1.png', 'lava2.png', 'desert.png', 'desert1.png', 'desert2.png'],
        ],
        [
            'class_name' => 'Karasal / Yaşanabilir Dünya',
            'temp'       => '+15°C / +28°C',
            'fields'     => 195 + ($seed % 50),
            'bonus'      => '+%20 Nüfus Kapasitesi · Dengeli Üretim',
            'candidates' => ['terran.png', 'terran1.png', 'terran2.png', 'terran3.png', 'earth.png', 'continental.png', 'continental1.png', 'continental2.png', 'gaia.png'],
        ],
        [
            'class_name' => 'Okyanus / Tropikal Gezegen',
            'temp'       => '+18°C / +34°C',
            'fields'     => 180 + ($seed % 45),
            'bonus'      => '+%20 Karbon · +%10 Helyum-3',
            'candidates' => ['oceanic.png', 'oceanic1.png', 'oceanic2.png', 'ocean.png', 'ocean1.png', 'ocean2.png', 'jungle.png', 'jungle1.png', 'swamp.png'],
        ],
        [
            'class_name' => 'Gaz Devi / Halkalı Gezegen',
            'temp'       => '-110°C / -45°C',
            'fields'     => 160 + ($seed % 40),
            'bonus'      => '+%30 Helyum-3 Sentezi',
            'candidates' => ['gas_giant.png', 'gas_giant1.png', 'gas_giant2.png', 'gas.png', 'gas1.png', 'gas2.png', 'jupiter.png', 'saturn.png'],
        ],
        [
            'class_name' => 'Buzul / Kristal Kaya Gezegeni',
            'temp'       => '-175°C / -70°C',
            'fields'     => 155 + ($seed % 40),
            'bonus'      => '+%20 Silisyum · +%15 Helyum-3',
            'candidates' => ['ice.png', 'ice1.png', 'ice2.png', 'ice3.png', 'tundra.png', 'tundra1.png', 'barren.png', 'barren1.png', 'moon.png'],
        ],
    ];

    return $profiles[($seed + ($x * 3) + $y) % count($profiles)];
}
// =========================================================================
// === [getSectorProfile] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getSelectedCoords] BAŞLANGICI: Görüntülenecek galaksi ve sistemi belirler ===
// =========================================================================
function getSelectedCoords(array $planet): array {
    $g = isset($_GET['g']) ? max(1, min(9, (int)$_GET['g'])) : (int)($planet['galaxy'] ?? 1);
    $s = isset($_GET['s']) ? max(1, min(99, (int)$_GET['s'])) : (int)($planet['system'] ?? 1);
    return ['galaxy' => $g, 'system' => $s];
}
// =========================================================================
// === [getSelectedCoords] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getSectorMatrix] BAŞLANGICI: 10x8 (80 hücre) uzay haritasını üretir ===
// =========================================================================
function getSectorMatrix(PDO $pdo, int $galaxy, int $system, int $currentUserId): array {
    $stmt = $pdo->prepare("
        SELECT p.*, u.username 
        FROM planets p 
        LEFT JOIN users u ON u.id = p.user_id 
        WHERE p.galaxy = ? AND p.system = ?
    ");
    $stmt->execute([$galaxy, $system]);

    $occupied = [];
    foreach ($stmt->fetchAll() as $row) {
        $rawPos = (int)$row['position'];
        if ($rawPos >= 1 && $rawPos <= 8) {
            $cx = 1;
            $cy = $rawPos;
        } else {
            $idx = max(0, min(79, $rawPos - 1));
            $cx  = ($idx % 10) + 1;
            $cy  = intdiv($idx, 10) + 1;
        }
        $occupied[$cx . ':' . $cy] = $row;
    }

    // Sistem genelinde nadir 'unexplored' anomali (her sistemde çıkmaz, ~%25 ihtimalle tek karede)
    $sysSeed    = ($galaxy * 997) + ($system * 61);
    $hasAnomaly = ($sysSeed % 4 === 1);
    $anomalyX   = 3 + ($sysSeed % 6);
    $anomalyY   = 2 + (($sysSeed >> 2) % 6);

    $grid = [];
    for ($y = 1; $y <= 8; $y++) {
        for ($x = 1; $x <= 10; $x++) {
            $coordKey = $x . ':' . $y;
            $posNum   = (($y - 1) * 10) + $x;
            $seed     = abs(crc32("g{$galaxy}_s{$system}_x{$x}_y{$y}"));
            $profile  = getSectorProfile($x, $y, $seed);

            // 1. Oyuncu Kolonisi
            if (isset($occupied[$coordKey])) {
                $p       = $occupied[$coordKey];
                $isOwn   = ((int)$p['user_id'] === $currentUserId);
                $imgCand = !empty($p['planet_img']) ? [$p['planet_img']] : $profile['candidates'];
                $visual  = resolveSectorVisual($imgCand, $isOwn ? '🪐' : '🌍', $seed);

                $grid[$coordKey] = [
                    'x'          => $x,
                    'y'          => $y,
                    'pos'        => $posNum,
                    'coord'      => $coordKey,
                    'type'       => $isOwn ? 'own_planet' : 'enemy_planet',
                    'label'      => $p['planet_name'],
                    'title'      => $p['planet_name'],
                    'owner'      => $p['username'] ?? 'Bilinmeyen Komutan',
                    'planet_id'  => (int)$p['id'],
                    'class_name' => $profile['class_name'],
                    'temp'       => $profile['temp'],
                    'fields'     => (int)($p['max_fields'] ?? $profile['fields']),
                    'bonus'      => $profile['bonus'],
                    'extra_note' => $isOwn ? 'Aktif imparatorluk kolonisi.' : 'Casusluk sondası veya saldırı filosu gönderilebilir.',
                    'visual'     => $visual,
                ];
                continue;
            }

            // 2. Nadir Unexplored Anomali
            if ($hasAnomaly && $x === $anomalyX && $y === $anomalyY) {
                $visual = resolveSectorVisual(['unexplored.png'], '🌀', $seed);
                $grid[$coordKey] = [
                    'x'          => $x,
                    'y'          => $y,
                    'pos'        => $posNum,
                    'coord'      => $coordKey,
                    'type'       => 'unexplored',
                    'label'      => 'Anomali Alanı',
                    'title'      => 'Keşfedilmemiş Anomali',
                    'owner'      => 'Kuantum Yankı Bölgesi',
                    'class_name' => 'Sınıf-X Hasar Testi Alanı',
                    'temp'       => 'Belirsiz',
                    'fields'     => 0,
                    'bonus'      => 'Ganimet Vermez · Toplam Hasar Ölçer',
                    'extra_note' => 'Bu nadir anomali kaynak veya ganimet vermez; gönderilen filonun verdiği toplam hasarı ölçüp raporlar.',
                    'visual'     => $visual,
                ];
                continue;
            }

            // 3. Prosedürel Uzay Dağılımı
            $roll = $seed % 100;

            if ($roll < 64) {
                $grid[$coordKey] = [
                    'x'     => $x,
                    'y'     => $y,
                    'pos'   => $posNum,
                    'coord' => $coordKey,
                    'type'  => 'void',
                ];
            } elseif ($roll < 74) {
                $visual = resolveSectorVisual(['asteroid.png', 'asteroid1.png', 'asteroid2.png', 'asteroid_belt.png', 'meteor.png'], '☄️', $seed);
                $grid[$coordKey] = [
                    'x'          => $x,
                    'y'          => $y,
                    'pos'        => $posNum,
                    'coord'      => $coordKey,
                    'type'       => 'asteroid',
                    'label'      => 'Maden Kuşağı',
                    'title'      => 'Zengin Maden Kuşağı',
                    'owner'      => 'Serbest Maden Sahası',
                    'class_name' => 'Yoğun Asteroid & Cevher Alanı',
                    'temp'       => '-125°C',
                    'fields'     => 0,
                    'bonus'      => 'Maden Gemileri ile Hammadde Çıkarımı',
                    'extra_note' => 'Kolonize edilemez; madencilik filosu göndererek serbest kaynak toplayabilirsin.',
                    'visual'     => $visual,
                ];
            } elseif ($roll < 81) {
                $pirateLv   = (($seed >> 3) % 5) + 1;
                $pirateFile = ($pirateLv === 1) ? 'pirate_outpost.png' : ('pirate_outpost' . $pirateLv . '.png');
                $visual     = resolveSectorVisual([$pirateFile, 'pirate_outpost.png'], '🏴‍☠️', $seed);

                $grid[$coordKey] = [
                    'x'            => $x,
                    'y'            => $y,
                    'pos'          => $posNum,
                    'coord'        => $coordKey,
                    'type'         => 'pirate',
                    'pirate_level' => $pirateLv,
                    'label'        => 'Korsan Filosu',
                    'title'        => 'Korsan Filosu (Sv.' . $pirateLv . ')',
                    'owner'        => 'Sektör Korsanları (PvE)',
                    'class_name'   => 'Tehdit Seviyesi ' . $pirateLv . ' / 5',
                    'temp'         => $profile['temp'],
                    'fields'       => 0,
                    'bonus'        => 'Tahmini Güç: ~' . number_format($pirateLv * 3500) . ' · Ganimet Sv.' . $pirateLv,
                    'extra_note'   => 'Baskın kazanılırsa Seviye ' . $pirateLv . ' korsan ganimeti ele geçirilir.',
                    'visual'       => $visual,
                ];
            } else {
                $visual = resolveSectorVisual($profile['candidates'], '🪐', $seed);
                $grid[$coordKey] = [
                    'x'          => $x,
                    'y'          => $y,
                    'pos'        => $posNum,
                    'coord'      => $coordKey,
                    'type'       => 'empty',
                    'label'      => 'Boş Gezegen',
                    'title'      => 'Keşfedilmemiş Gezegen',
                    'owner'      => 'Kolonize Edilebilir',
                    'class_name' => $profile['class_name'],
                    'temp'       => $profile['temp'],
                    'fields'     => $profile['fields'],
                    'bonus'      => $profile['bonus'],
                    'extra_note' => 'Koloni Gemisi göndererek bu sektörde yeni bir üs kurabilirsin.',
                    'visual'     => $visual,
                ];
            }
        }
    }

    return $grid;
}
// =========================================================================
// === [getSectorMatrix] BİTİŞİ ===
// =========================================================================

$coords       = getSelectedCoords($planet);
$g            = $coords['galaxy'];
$s            = $coords['system'];
$sectorMatrix = getSectorMatrix($pdo, $g, $s, $userId);
?>

<!-- =========================================================================
     === [galaxyMatrixStyle] BAŞLANGICI: 10x8 uzay haritası ve hover penceresi ===
     ========================================================================= -->
<style>
    .gal-nav { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 12px 16px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .gal-nav h2 { margin: 0; font-size: 16px; font-weight: 700; color: #f1f5f9; }
    .coord-form { display: flex; gap: 7px; align-items: center; flex-wrap: wrap; }
    .coord-box { background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 5px 8px; border-radius: 6px; width: 58px; text-align: center; font-weight: 700; font-size: 13px; }
    .btn-nav { background: #1e293b; color: #e2e8f0; border: 1px solid #334155; padding: 5px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 700; }
    .btn-nav:hover { background: #334155; color: #38bdf8; }
    .btn-go { background: #2563eb; color: #fff; border: none; padding: 6px 13px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; }
    .btn-go:hover { background: #3b82f6; }

    /* 10x8 Uzay Sektör Haritası Çerçevesi */
    .sector-board-wrap { background: #060911; border: 1px solid #1e293b; border-radius: 10px; padding: 10px; overflow-x: auto; }
    .sector-matrix { display: grid; grid-template-columns: repeat(10, minmax(94px, 1fr)); gap: 6px; min-width: 980px; }

    .sec-cell { position: relative; height: 92px; background: #090d16; border: 1px solid #151e30; border-radius: 6px; padding: 5px 6px; display: flex; flex-direction: column; align-items: center; justify-content: center; transition: border-color 0.15s ease, background-color 0.15s ease; }
    .sec-coord { position: absolute; top: 4px; left: 6px; font-size: 10px; font-weight: 600; color: #475569; line-height: 1; }

    /* Boş Uzay Hücresi */
    .sec-cell.type-void { background: #070b13; border-color: #111827; }
    .sec-cell.type-void:hover { border-color: #1e293b; }

    /* Dolu Gök Cismi Hücreleri */
    .sec-cell.has-object { cursor: pointer; background: #0b1120; }
    .sec-cell.has-object:hover,
    .sec-cell.has-object:focus-within { z-index: 40; background: #10192e; }

    .sec-cell.type-empty { border: 1px dashed #293548; }
    .sec-cell.type-empty:hover { border-color: #64748b; }
    .sec-cell.type-empty .sec-label { color: #cbd5e1; }

    .sec-cell.type-own_planet { border: 1px solid #10b981; box-shadow: inset 0 0 12px rgba(16, 185, 129, 0.12); }
    .sec-cell.type-own_planet .sec-label { color: #34d399; }

    .sec-cell.type-enemy_planet { border: 1px solid #0ea5e9; box-shadow: inset 0 0 12px rgba(14, 165, 233, 0.12); }
    .sec-cell.type-enemy_planet .sec-label { color: #38bdf8; }

    .sec-cell.type-asteroid { border: 1px solid #b45309; box-shadow: inset 0 0 10px rgba(245, 158, 11, 0.08); }
    .sec-cell.type-asteroid .sec-label { color: #fbbf24; }

    .sec-cell.type-pirate { border: 1px solid #991b1b; box-shadow: inset 0 0 12px rgba(239, 68, 68, 0.12); }
    .sec-cell.type-pirate .sec-label { color: #f87171; }

    .sec-cell.type-unexplored { border: 1px solid #7e22ce; box-shadow: inset 0 0 14px rgba(168, 85, 247, 0.16); }
    .sec-cell.type-unexplored .sec-label { color: #c084fc; }

    .sec-icon { width: 42px; height: 42px; border-radius: 50%; object-fit: cover; margin-top: 6px; margin-bottom: 5px; flex-shrink: 0; }
    .sec-icon-fallback { width: 42px; height: 42px; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; margin-top: 6px; margin-bottom: 5px; }
    .sec-label { font-size: 10.5px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; text-align: center; }

    /* Hover / Focus Bilgi Penceresi */
    .sec-popover { display: none; position: absolute; left: 50%; top: calc(100% + 4px); transform: translateX(-50%); width: 255px; background: #090d16; border: 1px solid #38bdf8; border-radius: 8px; padding: 11px; text-align: left; box-shadow: 0 14px 30px rgba(0, 0, 0, 0.9); z-index: 60; cursor: default; }
    .sec-cell.edge-left .sec-popover { left: 0; transform: none; }
    .sec-cell.edge-right .sec-popover { left: auto; right: 0; transform: none; }
    .sec-cell.edge-bottom .sec-popover { top: auto; bottom: calc(100% + 4px); }

    .sec-cell.has-object:hover .sec-popover,
    .sec-cell.has-object:focus-within .sec-popover { display: block; }

    .pop-title { font-size: 13px; font-weight: 700; color: #f8fafc; margin: 0 0 2px 0; }
    .pop-owner { font-size: 11px; color: #38bdf8; display: block; margin-bottom: 7px; }
    .pop-specs { border-top: 1px solid #1e293b; border-bottom: 1px solid #1e293b; padding: 6px 0; margin-bottom: 7px; font-size: 11px; color: #cbd5e1; display: flex; flex-direction: column; gap: 3px; }
    .pop-specs div { display: flex; justify-content: space-between; gap: 6px; }
    .pop-specs span { color: #64748b; }
    .pop-note { font-size: 10.5px; color: #94a3b8; line-height: 1.35; margin: 0 0 8px 0; }
    .pop-actions { display: flex; flex-wrap: wrap; gap: 5px; }

    .act-btn { flex: 1; text-align: center; padding: 5px 7px; border-radius: 5px; text-decoration: none; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .act-attack { background: #991b1b; color: #fecaca; }
    .act-attack:hover { background: #b91c1c; }
    .act-spy { background: #4338ca; color: #e0e7ff; }
    .act-spy:hover { background: #4f46e5; }
    .act-mine { background: #065f46; color: #a7f3d0; }
    .act-mine:hover { background: #047857; }
    .act-trans { background: #0369a1; color: #e0f2fe; }
    .act-trans:hover { background: #0284c7; }
    .act-col { background: #854d0e; color: #fef08a; }
    .act-col:hover { background: #a16207; }
    .act-anom { background: #6b21a8; color: #f3e8ff; }
    .act-anom:hover { background: #7e22ce; }
</style>
<!-- =========================================================================
     === [galaxyMatrixStyle] BİTİŞİ ===
     ========================================================================= -->

<div class="gal-nav">
    <div>
        <h2>🌌 Galaksi Sektör Haritası [<?php echo $g; ?>:<?php echo $s; ?>]</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Kolonin: <strong><?php echo htmlspecialchars($planet['planet_name']); ?></strong>
            · Detay ve filo emirleri için dolu sektörlerin üzerine gel
        </span>
    </div>

    <form method="GET" action="galaxy.php" class="coord-form">
        <a class="btn-nav" href="?g=<?php echo $g; ?>&s=<?php echo max(1, $s - 1); ?>">◀ Önceki</a>
        <label style="font-size:12px; color:#94a3b8;">Galaksi:</label>
        <input type="number" name="g" class="coord-box" min="1" max="9" value="<?php echo $g; ?>">
        <label style="font-size:12px; color:#94a3b8;">Sistem:</label>
        <input type="number" name="s" class="coord-box" min="1" max="99" value="<?php echo $s; ?>">
        <button type="submit" class="btn-go">Tara</button>
        <a class="btn-nav" href="?g=<?php echo $g; ?>&s=<?php echo min(99, $s + 1); ?>">Sonraki ▶</a>
    </form>
</div>

<!-- =========================================================================
     === [galaxyMatrixRender] BAŞLANGICI: 10x8 uzay ızgarası ve popover ===
     ========================================================================= -->
<div class="sector-board-wrap">
    <div class="sector-matrix">
        <?php foreach ($sectorMatrix as $coordKey => $cell):
            $isVoid = ($cell['type'] === 'void');
            $edgeClasses = [];
            if ($cell['x'] <= 2) $edgeClasses[] = 'edge-left';
            if ($cell['x'] >= 9) $edgeClasses[] = 'edge-right';
            if ($cell['y'] >= 6) $edgeClasses[] = 'edge-bottom';
            $fleetBase = "fleet.php?g={$g}&s={$s}&p=" . (int)$cell['pos'] . "&sx=" . (int)$cell['x'] . "&sy=" . (int)$cell['y'];
        ?>
            <div class="sec-cell type-<?php echo htmlspecialchars($cell['type']); ?> <?php echo $isVoid ? '' : 'has-object'; ?> <?php echo implode(' ', $edgeClasses); ?>"
                 <?php echo $isVoid ? '' : 'tabindex="0"'; ?>>
                <span class="sec-coord"><?php echo htmlspecialchars($cell['coord']); ?></span>

                <?php if (!$isVoid): $vis = $cell['visual']; ?>
                    <?php if ($vis['src'] !== null): ?>
                        <img src="<?php echo htmlspecialchars($vis['src']); ?>"
                             alt="<?php echo htmlspecialchars($cell['title']); ?>"
                             class="sec-icon">
                    <?php else: ?>
                        <div class="sec-icon-fallback"><?php echo $vis['emoji']; ?></div>
                    <?php endif; ?>

                    <div class="sec-label"><?php echo htmlspecialchars($cell['label']); ?></div>

                    <!-- Üzerine Gelince Açılan Bilgi Penceresi -->
                    <div class="sec-popover">
                        <h5 class="pop-title"><?php echo htmlspecialchars($cell['title']); ?> (<?php echo htmlspecialchars($cell['coord']); ?>)</h5>
                        <span class="pop-owner"><?php echo htmlspecialchars($cell['owner']); ?></span>

                        <div class="pop-specs">
                            <div><span>Sınıf / Tür:</span><strong><?php echo htmlspecialchars($cell['class_name']); ?></strong></div>
                            <?php if (!empty($cell['fields'])): ?>
                                <div><span>Yüzey Alanı:</span><strong><?php echo (int)$cell['fields']; ?> Alan</strong></div>
                            <?php endif; ?>
                            <div><span>Sıcaklık:</span><strong><?php echo htmlspecialchars($cell['temp']); ?></strong></div>
                            <div><span>Özellik:</span><strong><?php echo htmlspecialchars($cell['bonus']); ?></strong></div>
                        </div>

                        <p class="pop-note"><?php echo htmlspecialchars($cell['extra_note']); ?></p>

                        <div class="pop-actions">
                            <?php if ($cell['type'] === 'own_planet'): ?>
                                <?php if ((int)$cell['planet_id'] !== $planetId): ?>
                                    <a class="act-btn act-trans" href="<?php echo $fleetBase; ?>&mission=transport">📦 Kaynak Gönder</a>
                                <?php else: ?>
                                    <span style="color:#34d399; font-size:11px; font-weight:700;">✅ Aktif Kolonin</span>
                                <?php endif; ?>

                            <?php elseif ($cell['type'] === 'enemy_planet'): ?>
                                <a class="act-btn act-spy" href="<?php echo $fleetBase; ?>&mission=espionage">🛰️ Casusluk</a>
                                <a class="act-btn act-attack" href="<?php echo $fleetBase; ?>&mission=attack">⚔️ Saldır</a>

                            <?php elseif ($cell['type'] === 'asteroid'): ?>
                                <a class="act-btn act-mine" href="<?php echo $fleetBase; ?>&mission=mining">⛏️ Maden Kazısı</a>

                            <?php elseif ($cell['type'] === 'pirate'): ?>
                                <a class="act-btn act-attack" href="<?php echo $fleetBase; ?>&mission=pirate&pirate_lv=<?php echo (int)$cell['pirate_level']; ?>">
                                    💥 Baskın (Sv.<?php echo (int)$cell['pirate_level']; ?>)
                                </a>

                            <?php elseif ($cell['type'] === 'unexplored'): ?>
                                <a class="act-btn act-anom" href="<?php echo $fleetBase; ?>&mission=anomaly_test">
                                    🌀 Hasar Testi Gönder
                                </a>

                            <?php else: ?>
                                <a class="act-btn act-col" href="<?php echo $fleetBase; ?>&mission=colonize">🪐 Koloni Kur</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<!-- =========================================================================
     === [galaxyMatrixRender] BİTİŞİ ===
     ========================================================================= -->

    </main>
</div>
</body>
</html>