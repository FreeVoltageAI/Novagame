<?php

// overview.php - NovaSektör v2 Komuta Merkezi: Mevcut Gezegenler, Üretim Hızları ve Kuyruk Özeti

require_once __DIR__ . '/includes/header.php';



// =========================================================================

// === [getOverviewData] BAŞLANGICI: Aktif kuyrukları ve filo özetini çeker ===

// =========================================================================

function getOverviewData(PDO $pdo, int $userId, int $planetId, BuildEngine $buildEngine, TechShipEngine $techShipEngine): array {

$bCatalog = $buildEngine->getBuildingCatalog();

$rCatalog = $techShipEngine->getResearchCatalog();

$sCatalog = $techShipEngine->getShipCatalog();



// Aktif inşaat

$stmtB = $pdo->prepare("SELECT * FROM building_queue WHERE planet_id = ? ORDER BY end_time ASC LIMIT 1");

$stmtB->execute([$planetId]);

$activeBuild = $stmtB->fetch();

if ($activeBuild) {

$activeBuild['title'] = $bCatalog[$activeBuild['building_key']]['name'] ?? $activeBuild['building_key'];

}



// Aktif araştırma

$stmtR = $pdo->prepare("SELECT * FROM research_queue WHERE user_id = ? ORDER BY end_time ASC LIMIT 1");

$stmtR->execute([$userId]);

$activeResearch = $stmtR->fetch();

if ($activeResearch) {

$activeResearch['title'] = $rCatalog[$activeResearch['research_key']]['name'] ?? $activeResearch['research_key'];

}



// Aktif tersane üretimi

$stmtS = $pdo->prepare("SELECT * FROM shipyard_queue WHERE planet_id = ? ORDER BY end_time ASC LIMIT 1");

$stmtS->execute([$planetId]);

$activeShip = $stmtS->fetch();

if ($activeShip) {

$activeShip['title'] = $sCatalog[$activeShip['ship_key']]['name'] ?? $activeShip['ship_key'];

}



// Gezegende konuşlu gemiler

$stmtOwnedShips = $pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0");

$stmtOwnedShips->execute([$planetId]);

$stationedShips = [];

foreach ($stmtOwnedShips->fetchAll() as $row) {

$sKey = $row['ship_key'];

$stationedShips[] = [

'name' => $sCatalog[$sKey]['name'] ?? $sKey,

'qty' => (int)$row['quantity']

];

}



return [

'active_build' => $activeBuild,

'active_research' => $activeResearch,

'active_ship' => $activeShip,

'stationed_ships' => $stationedShips

];

}

// =========================================================================

// === [getOverviewData] BİTİŞİ ===

// =========================================================================



$overview = getOverviewData($pdo, $userId, $planetId, $buildEngine, $techShipEngine);

$now = time();

?>



<style>

.ov-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; margin-bottom: 22px; }

.ov-card { background: #111827; border: 1px solid #1e293b; border-radius: 10px; padding: 18px; box-shadow: 0 4px 10px rgba(0,0,0,0.35); }

.ov-card h3 { margin: 0 0 12px 0; font-size: 15px; color: #38bdf8; border-bottom: 1px solid #1e293b; padding-bottom: 8px; display: flex; justify-content: space-between; align-items: center; }

.stat-row { display: flex; justify-content: space-between; padding: 7px 0; border-bottom: 1px dashed #1e293b; font-size: 13px; }

.stat-row:last-child { border-bottom: none; }

.stat-val { font-weight: 700; color: #f8fafc; }

.pos { color: #34d399; }

.neg { color: #f87171; }

.planet-table { width: 100%; border-collapse: collapse; font-size: 13px; }

.planet-table th { text-align: left; color: #94a3b8; font-size: 11px; text-transform: uppercase; padding: 10px; border-bottom: 1px solid #1e293b; background: #0f172a; }

.planet-table td { padding: 10px; border-bottom: 1px solid #1e293b; }

.planet-table tr.current-row { background: rgba(29, 78, 216, 0.16); }

.btn-sm { background: #1d4ed8; color: #fff; text-decoration: none; padding: 5px 10px; border-radius: 5px; font-size: 12px; font-weight: 600; display: inline-block; }

.btn-sm:hover { background: #2563eb; }

.timer-badge { background: #1e293b; border: 1px solid #38bdf8; color: #38bdf8; padding: 3px 8px; border-radius: 5px; font-weight: bold; font-size: 12px; }

</style>



<!-- ÜST KARTLAR: SAATLİK ÜRETİM + NÜFUS & ENERJİ + AKTİF İŞLEMLER -->

<div class="ov-grid">



<!-- 1. SAATLİK ÜRETİM HIZLARI -->

<div class="ov-card">

<h3>

<span>📈 Saatlik Kaynak Üretimi</span>

<span style="font-size:11px; color:#94a3b8;">Çarpan: x<?php echo $hourlyRates['total_mult']; ?></span>

</h3>

<div class="stat-row">

<span>🔹 Metal Madeni (Sv.<?php echo (int)$planet['metal_mine']; ?>)</span>

<span class="stat-val pos">+<?php echo number_format($hourlyRates['metal'], 1); ?> / sa</span>

</div>

<div class="stat-row">

<span>🟢 Karbon Sentezleyicisi (Sv.<?php echo (int)$planet['carbon_mine']; ?>)</span>

<span class="stat-val pos">+<?php echo number_format($hourlyRates['carbon'], 1); ?> / sa</span>

</div>

<div class="stat-row">

<span>🟣 Silisyum Ocağı (Sv.<?php echo (int)$planet['silicon_mine']; ?>)</span>

<span class="stat-val pos">+<?php echo number_format($hourlyRates['silicon'], 1); ?> / sa</span>

</div>

<div class="stat-row">

<span>⛽ Helyum-3 Net Üretim (Sv.<?php echo (int)$planet['helium_plant']; ?>)</span>

<span class="stat-val <?php echo $hourlyRates['helium3'] >= 0 ? 'pos' : 'neg'; ?>">

<?php echo ($hourlyRates['helium3'] >= 0 ? '+' : '') . number_format($hourlyRates['helium3'], 1); ?> / sa

</span>

</div>

</div>



<!-- 2. YAŞAM ALANI (NÜFUS) & ENERJİ DENGESİ -->

<div class="ov-card">

<h3>

<span>👥 Nüfus & Enerji Durumu</span>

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

<span>Enerji Verimliliği</span>

<span class="stat-val" style="color: <?php echo $energyColor; ?>;">%<?php echo $effPercent; ?> (Net: <?php echo ($netEnergy > 0 ? '+' : '') . $netEnergy; ?>)</span>

</div>

</div>



<!-- 3. AKTİF İNŞAAT, ARAŞTIRMA VE TERSANE DURUMU -->

<div class="ov-card">

<h3><span>⏱️ Aktif Operasyonlar</span></h3>

<div class="stat-row">

<span>🏗️ İnşaat:</span>

<?php if ($overview['active_build']): $rem = max(0, $overview['active_build']['end_time'] - $now); ?>

<span>

<strong><?php echo htmlspecialchars($overview['active_build']['title']); ?></strong> (Sv.<?php echo $overview['active_build']['target_level']; ?>)

<span class="timer-badge" data-end="<?php echo $overview['active_build']['end_time']; ?>"><?php echo $rem; ?>s</span>

</span>

<?php else: ?>

<span style="color:#64748b;">Boşta (<a href="buildings.php" style="color:#38bdf8;">İnşa Et</a>)</span>

<?php endif; ?>

</div>



<div class="stat-row">

<span>🔬 Araştırma:</span>

<?php if ($overview['active_research']): $rem = max(0, $overview['active_research']['end_time'] - $now); ?>

<span>

<strong><?php echo htmlspecialchars($overview['active_research']['title']); ?></strong> (Sv.<?php echo $overview['active_research']['target_level']; ?>)

<span class="timer-badge" data-end="<?php echo $overview['active_research']['end_time']; ?>"><?php echo $rem; ?>s</span>

</span>

<?php else: ?>

<span style="color:#64748b;">Boşta (<a href="research.php" style="color:#38bdf8;">Araştır</a>)</span>

<?php endif; ?>

</div>



<div class="stat-row">

<span>🚀 Tersane:</span>

<?php if ($overview['active_ship']): $rem = max(0, $overview['active_ship']['end_time'] - $now); ?>

<span>

<strong><?php echo $overview['active_ship']['quantity']; ?>x <?php echo htmlspecialchars($overview['active_ship']['title']); ?></strong>

<span class="timer-badge" data-end="<?php echo $overview['active_ship']['end_time']; ?>"><?php echo $rem; ?>s</span>

</span>

<?php else: ?>

<span style="color:#64748b;">Boşta (<a href="ship_production.php" style="color:#38bdf8;">Üret</a>)</span>

<?php endif; ?>

</div>



<div class="stat-row">

<span>🛡️ Üsteki Gemiler:</span>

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

<span>🪐 İmparatorluk Kolonileri (<?php echo count($myPlanetsList); ?> Gezegen)</span>

<span style="font-size:12px; color:#94a3b8;">Tüm kolonilerinin anlık kaynak ve üretim özeti</span>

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

$isCurr = ((int)$col['id'] === $planetId);

$colData = $isCurr ? $planet : ($economyEngine->syncPlanetResources((int)$col['id']) ?? $col);

$colRates = $economyEngine->getHourlyProduction($colData);

?>

<tr class="<?php echo $isCurr ? 'current-row' : ''; ?>">

<td>

<strong>🪐 <?php echo htmlspecialchars($colData['planet_name']); ?></strong>

<?php if ($isCurr): ?><span style="color:#38bdf8; font-size:11px;"> (Aktif)</span><?php endif; ?>

</td>

<td>[<?php echo $colData['galaxy']; ?>:<?php echo $colData['system']; ?>:<?php echo $colData['position']; ?>]</td>

<td>

🔹 <?php echo number_format($colData['metal']); ?> |

🟢 <?php echo number_format($colData['carbon']); ?> |

🟣 <?php echo number_format($colData['silicon']); ?> |

⛽ <?php echo number_format($colData['helium3'] ?? 0); ?>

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

<span style="color:#34d399; font-weight:bold;">Seçili</span>

<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

</div>



<script>

// Canlı geri sayım sayacı (Süre bitince sayfayı yenileyip QueueEngine'i tetikler)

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