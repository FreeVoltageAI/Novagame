<?php
// wiki.php - NovaSektör v2 Dinamik Oyun Kılavuzu ve Ansiklopedisi
session_start();

// Olası veritabanı bağlantı dosyalarını kontrol et
$dbCandidates = [
    __DIR__ . '/config/database.php',
    __DIR__ . '/config/db.php',
    __DIR__ . '/db.php',
    __DIR__ . '/includes/db.php',
    __DIR__ . '/core/db.php',
];

foreach ($dbCandidates as $dbFile) {
    if (file_exists($dbFile)) {
        require_once $dbFile;
        break;
    }
}

// Veritabanı henüz kurulmamışsa katalogları varsayılan değerlerle yüklemek için güvenli fallback
if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = new PDO('sqlite::memory:');
}

require_once __DIR__ . '/core/BuildEngine.php';
require_once __DIR__ . '/core/TechShipEngine.php';

$buildEngine    = new BuildEngine($pdo);
$techShipEngine = new TechShipEngine($pdo);

$buildings   = $buildEngine->getBuildingCatalog();
$researches  = $techShipEngine->getResearchCatalog();
$ships       = $techShipEngine->getShipCatalog();

$bCatLabels = [
    'production' => 'Üretim',
    'energy'     => 'Enerji',
    'storage'    => 'Depolama',
    'facility'   => 'Tesis & Nüfus',
    'defense'    => 'Savunma',
];

$rCatLabels = [
    'energy'     => 'Enerji',
    'economy'    => 'Ekonomi & Lojistik',
    'combat'     => 'Savaş & Silah',
    'propulsion' => 'İtki & Hız',
    'intel'      => 'Komuta & İstihbarat',
    'expansion'  => 'Genişleme & Mühendislik',
];

$sRoleLabels = [
    'combat'    => 'Savaş Filosu',
    'transport' => 'Kargo & Nakliye',
    'mining'    => 'Asteroid Madenciliği',
    'espionage' => 'Keşif & Casusluk',
    'colonize'  => 'Kolonizasyon',
];

$newTechKeys = ['mining_tech', 'fuel_tech', 'logistics_tech', 'plasma_tech', 'computer_tech', 'nanotech'];
$newShipKeys = ['interceptor', 'bomber', 'destroyer', 'dreadnought', 'heavy_miner'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NovaSektör v2 — Oyun Kılavuzu & Wiki</title>
    <style>
        :root {
            --bg: #070b14;
            --card: #0f172a;
            --card-alt: #131c31;
            --border: #1e293b;
            --accent: #38bdf8;
            --accent-2: #818cf8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #f43f5e;
            --text: #f1f5f9;
            --muted: #94a3b8;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: radial-gradient(circle at top, #0f172a 0%, #070b14 60%);
            color: var(--text);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            line-height: 1.55;
        }
        .topbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background: rgba(7, 11, 20, 0.92);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border);
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .brand {
            font-weight: 800;
            font-size: 18px;
            color: var(--accent);
            letter-spacing: 0.4px;
        }
        .nav-links {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .nav-links a {
            color: var(--muted);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            padding: 6px 12px;
            border-radius: 6px;
            border: 1px solid transparent;
            transition: 0.2s;
        }
        .nav-links a:hover {
            color: var(--text);
            border-color: var(--border);
            background: var(--card);
        }
        .btn-back {
            background: #2563eb !important;
            color: #fff !important;
        }
        .container {
            max-width: 1220px;
            margin: 0 auto;
            padding: 28px 20px 60px;
        }
        .hero {
            background: linear-gradient(135deg, #0f172a 0%, #172554 100%);
            border: 1px solid #1e3a8a;
            border-radius: 14px;
            padding: 26px;
            margin-bottom: 28px;
        }
        .hero h1 {
            margin: 0 0 8px;
            font-size: 26px;
            color: #fff;
        }
        .hero p {
            margin: 0;
            color: #cbd5e1;
            font-size: 14px;
        }
        .stats-bar {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-top: 18px;
        }
        .stat-pill {
            background: rgba(15, 23, 42, 0.75);
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 13px;
        }
        .stat-pill strong {
            display: block;
            font-size: 18px;
            color: var(--accent);
        }
        section {
            margin-top: 38px;
            scroll-margin-top: 76px;
        }
        .sec-title {
            font-size: 20px;
            font-weight: 800;
            margin: 0 0 6px;
            color: var(--accent);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .sec-sub {
            color: var(--muted);
            font-size: 13px;
            margin: 0 0 16px;
        }
        .table-wrap {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        th {
            background: #0b1222;
            color: var(--muted);
            text-align: left;
            padding: 12px 14px;
            font-weight: 700;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        td {
            padding: 12px 14px;
            border-bottom: 1px solid #162033;
            vertical-align: middle;
        }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: rgba(56, 189, 248, 0.04); }
        .item-cell {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 220px;
        }
        .item-icon {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            border: 1px solid #334155;
            background: #050811;
            object-fit: cover;
            flex-shrink: 0;
        }
        .badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 999px;
            background: #1e293b;
            color: #cbd5e1;
        }
        .badge-new {
            background: rgba(16, 185, 129, 0.18);
            color: #34d399;
            border: 1px solid rgba(16, 185, 129, 0.4);
            margin-left: 6px;
        }
        .res-line {
            font-family: Consolas, monospace;
            font-size: 12px;
            white-space: nowrap;
        }
        .m { color: #94a3b8; }
        .c { color: #38bdf8; }
        .s { color: #c084fc; }
        .mech-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 16px;
        }
        .mech-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 18px;
        }
        .mech-card h3 {
            margin: 0 0 8px;
            font-size: 16px;
            color: #fff;
        }
        .mech-card p, .mech-card li {
            font-size: 13px;
            color: #cbd5e1;
        }
        .mech-card ul {
            margin: 8px 0 0;
            padding-left: 18px;
        }
    </style>
</head>
<body>

<div class="topbar">
    <div class="brand">📘 NOVASEKTÖR v2 — STRATEJİ KILAVUZU</div>
    <div class="nav-links">
        <a href="#mekanikler">⚙️ Temel Mekanikler</a>
        <a href="#lojistik">📦 Lojistik Merkezi</a>
        <a href="#binalar">🏗️ Binalar (<?= count($buildings) ?>)</a>
        <a href="#arastirmalar">🔬 Araştırmalar (<?= count($researches) ?>)</a>
        <a href="#gemiler">🚀 Uzay Tersanesi (<?= count($ships) ?>)</a>
        <a href="#gorevler">🎯 Görev & Seri Ödülleri</a>
        <a href="index.php" class="btn-back">← Komuta Merkezine Dön</a>
    </div>
</div>

<div class="container">
    <div class="hero">
        <h1>NovaSektör v2 Komutan El Kitabı</h1>
        <p>Koloni ekonomisi, enerji-nüfus dengesi, otomatik koloni lojistiği, 14 aşamalı teknoloji ağacı, 14 uzay gemisi sınıfı ve 6 turluk filo savaş sisteminin güncel teknik verileri.</p>
        <div class="stats-bar">
            <div class="stat-pill"><strong><?= count($buildings) ?></strong>Koloni Binası</div>
            <div class="stat-pill"><strong><?= count($researches) ?></strong>Teknoloji Araştırması</div>
            <div class="stat-pill"><strong><?= count($ships) ?></strong>Uzay Gemisi Sınıfı</div>
            <div class="stat-pill"><strong>6 Tur</strong>Gerçek Zamanlı Çatışma</div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- === 1. TEMEL MEKANİKLER === -->
    <!-- ===================================================================== -->
    <section id="mekanikler">
        <h2 class="sec-title">⚙️ Temel Koloni & Filo Mekanikleri</h2>
        <p class="sec-sub">Kaynak üretimi, enerji verimliliği ve sefer kurallarının çalışma formülleri.</p>
        <div class="mech-grid">
            <div class="mech-card">
                <h3>⚡ Enerji & İş Gücü Dengesi</h3>
                <ul>
                    <li><strong>Enerji Verimliliği:</strong> Üretilen enerji tüketimi karşılamazsa maden üretimi orantılı düşer (en düşük <strong>%25</strong>).</li>
                    <li><strong>Yaşam Alanı Nüfusu:</strong> Tesis seviyeleri arttıkça iş gücü ihtiyacı artar. Nüfus yeterliyse <strong>+%25'e kadar</strong> üretim bonusu verir; yetersizse verim <strong>%50'ye</strong> kadar düşebilir.</li>
                    <li><strong>Enerji Teknolojisi:</strong> Her seviye toplam enerji üretimini <strong>+%6</strong> artırır.</li>
                </ul>
            </div>
            <div class="mech-card">
                <h3>🛰️ Aktif Filo & Koloni Limitleri</h3>
                <ul>
                    <li><strong>Eşzamanlı Filo Slotu:</strong> Taban <strong>2 filo</strong> + <em>Kuantum Bilgisayar Ağı</em> seviyesi kadar aynı anda sefer yönetilebilir.</li>
                    <li><strong>Koloni Sınırı:</strong> Ana gezegene ek olarak her <strong>2 Astrofizik</strong> seviyesinde +1 yeni koloni kurulabilir.</li>
                    <li><strong>Yakıt Tasarrufu:</strong> <em>Plazma Yakıt Rafinasyonu</em> her seviyede Helyum-3 tüketimini <strong>-%3</strong> (maks. %50) azaltır.</li>
                </ul>
            </div>
            <div class="mech-card">
                <h3>⚔️ 6 Turluk Savaş & Kuşatma Sistemi</h3>
                <ul>
                    <li>Çatışmalar en fazla <strong>6 tur</strong> sürer. Saldırı gücü <em>Lazer (+%10/sv)</em> ve <em>Plazma Silah (+%6/sv)</em> teknolojileriyle çarpanlanır.</li>
                    <li><strong>Kuşatma Bonusu:</strong> Hedef gezegende <em>Savunma Bataryası</em> veya <em>Kalkan Kubbesi</em> varsa <strong>Plazma Bombardıman Gemileri +%40</strong> ekstra hasar verir.</li>
                    <li><strong>Yağma:</strong> Saldıran kazanırsa sağ kalan gemilerin toplam kargo kapasitesi kadar hedefin kaynaklarının en fazla <strong>%45'i</strong> yağmalanır.</li>
                </ul>
            </div>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- === 2. LOJİSTİK MERKEZİ & OTOMATİK KONVOY SİSTEMİ === -->
    <!-- ===================================================================== -->
    <section id="lojistik">
        <h2 class="sec-title">📦 Lojistik Merkezi & Otomatik Konvoy Sistemi</h2>
        <p class="sec-sub">Koloniler arası tam otomatik kaynak aktarımı, taşma koruması ve radar konvoy takibi kuralları.</p>
        <div class="mech-grid">
            <div class="mech-card">
                <h3>🏭 Tampon Depo & Tam Otomasyon</h3>
                <ul>
                    <li><strong>Kapasite Formülü:</strong> Her Lojistik Merkezi seviyesi <strong>+30.000</strong> birim ortak tampon depo sağlar (Sv.1 = 30.000, Sv.2 = 60.000).</li>
                    <li><strong>Otomatik Taşma Aktarımı:</strong> Gezegen ana deposu %100 dolduğunda taşan üretim kaybolmadan Lojistik Deposu'na aktarılır; elle kaynak girişi yapılmaz.</li>
                    <li><strong>Otomatik Geri Çekim:</strong> Ana depoda boş yer açıldığında Lojistik Deposu'ndaki kaynaklar otomatik olarak gezegen envanterine çekilir.</li>
                    <li><strong>Arka Plan Çalışması:</strong> İlgili gezegene girmenize gerek kalmadan diğer ekranlarda gezerken tüm kolonilerin lojistiği otomatik işler.</li>
                </ul>
            </div>
            <div class="mech-card">
                <h3>🚚 Kargo Seçimi, Rota & Ana Merkez</h3>
                <ul>
                    <li><strong>Hedef Koloni Şartı:</strong> Otomatik sevkiyat yapılabilmesi için hedef seçilen kolonide de en az Sv.1 Lojistik Merkezi kurulu olmalıdır.</li>
                    <li><strong>Kargo Gemisi Önceliği:</strong> Depo dolduğunda sistem önce <strong>Büyük Kargo (25.000)</strong>, kalan yük için <strong>Küçük Kargo (5.000)</strong> gemilerini seçer.</li>
                    <li><strong>Tam Verim Uyarısı:</strong> Gezegendeki kargo gemisi kapasitesi toplam yükten azsa mevcut gemilerle kısmi sefer çıkarılır ve tam verim uyarısı gösterilir.</li>
                    <li><strong>Ana Merkez (Main Hub):</strong> Kaynakların toplandığı merkez gezegen <em>Ana Merkez</em> işaretlenebilir; Ana Merkez'de kargo gemisi olmasa bile verimlilik uyarısı verilmez.</li>
                </ul>
            </div>
            <div class="mech-card">
                <h3>🛰️ Gidiş-Dönüş & Radar Takibi</h3>
                <ul>
                    <li><strong>Çift Yönlü Sefer:</strong> Yola çıkan konvoy hedef gezegene ulaştığında kaynakları teslim eder ve gemiler boş olarak çıkış gezegenine geri döner.</li>
                    <li><strong>Son 10 Hareket Kaydı:</strong> Lojistik Merkezi ekranındaki hareket geçmişinden konvoy çıkışı, teslimat, dönüş, taşma ve çekim işlemleri izlenebilir.</li>
                    <li><strong>Radar Görünürlüğü:</strong> Aktif gidiş ve dönüş konvoyları Radar ekranında tüm oyuncular tarafından görülebilir; konvoya tıklandığında <strong>kaptan adı</strong>, <strong>çıkış</strong> ve <strong>hedef gezegen</strong> bilgileri görüntülenir.</li>
                </ul>
            </div>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- === 3. ARAŞTIRMALAR (14 TEKNOLOJİ) === -->
    <!-- ===================================================================== -->
    <section id="arastirmalar">
        <h2 class="sec-title">🔬 Teknoloji Araştırma Ağacı (<?= count($researches) ?> Teknoloji)</h2>
        <p class="sec-sub">Araştırma Laboratuvarı seviyesi yükseldikçe araştırma süreleri seviye başına <strong>+%15</strong> hızlanır.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Teknoloji</th>
                        <th>Kategori</th>
                        <th>Gereksinim</th>
                        <th>Seviye 1 Maliyet</th>
                        <th>Artış Çarpanı</th>
                        <th>Etki & Açıklama</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($researches as $key => $r): ?>
                    <?php $isNew = in_array($key, $newTechKeys, true); ?>
                    <tr>
                        <td>
                            <div class="item-cell">
                                <img src="assets/researches/<?= htmlspecialchars($r['img']) ?>" alt="" class="item-icon" onerror="this.style.opacity='0.25'">
                                <div>
                                    <strong><?= htmlspecialchars($r['name']) ?></strong>
                                    <?php if ($isNew): ?><span class="badge badge-new">YENİ</span><?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td><span class="badge"><?= htmlspecialchars($rCatLabels[$r['category']] ?? $r['category']) ?></span></td>
                        <td>Lab Sv. <?= (int)$r['req_lab'] ?></td>
                        <td class="res-line">
                            <span class="m">M: <?= number_format((int)$r['base_m']) ?></span> |
                            <span class="c">K: <?= number_format((int)$r['base_c']) ?></span> |
                            <span class="s">S: <?= number_format((int)$r['base_s']) ?></span>
                        </td>
                        <td><?= number_format((float)$r['factor'], 2) ?>x</td>
                        <td><?= htmlspecialchars($r['desc']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- === 4. UZAY TERSANESİ & GEMİ SINIFLARI (14 GEMİ) === -->
    <!-- ===================================================================== -->
    <section id="gemiler">
        <h2 class="sec-title">🚀 Uzay Tersanesi & Gemi Sınıfları (<?= count($ships) ?> Gemi)</h2>
        <p class="sec-sub">Uzay Tersanesi (+%12/sv) ve Nanoteknoloji (+%6/sv) gemi inşa sürelerini kısaltır.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Gemi Sınıfı</th>
                        <th>Rol</th>
                        <th>Tersane</th>
                        <th>Birim Maliyet</th>
                        <th>Saldırı / Zırh</th>
                        <th>Kargo / Yakıt</th>
                        <th>Özellikler</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ships as $key => $s): ?>
                    <?php $isNew = in_array($key, $newShipKeys, true); ?>
                    <tr>
                        <td>
                            <div class="item-cell">
                                <img src="assets/ships/<?= htmlspecialchars($s['img']) ?>" alt="" class="item-icon" onerror="this.style.opacity='0.25'">
                                <div>
                                    <strong><?= htmlspecialchars($s['name']) ?></strong>
                                    <?php if ($isNew): ?><span class="badge badge-new">YENİ</span><?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td><span class="badge"><?= htmlspecialchars($sRoleLabels[$s['role']] ?? $s['role']) ?></span></td>
                        <td>Sv. <?= (int)$s['req_shipyard'] ?></td>
                        <td class="res-line">
                            <span class="m">M: <?= number_format((int)$s['metal']) ?></span> |
                            <span class="c">K: <?= number_format((int)$s['carbon']) ?></span> |
                            <span class="s">S: <?= number_format((int)$s['silicon']) ?></span>
                        </td>
                        <td class="res-line">
                            ⚔️ <?= number_format((int)$s['att']) ?> / 🛡️ <?= number_format((int)$s['def']) ?>
                        </td>
                        <td class="res-line">
                            📦 <?= number_format((int)$s['cargo']) ?> / ⛽ <?= number_format((int)$s['fuel']) ?>
                        </td>
                        <td><?= htmlspecialchars($s['desc']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- === 5. KOLONİ BİNALARI (18 BİNA) === -->
    <!-- ===================================================================== -->
    <section id="binalar">
        <h2 class="sec-title">🏗️ Koloni Binaları (<?= count($buildings) ?> Bina)</h2>
        <p class="sec-sub">Robot Fabrikası (+%12/sv) ve Nanoteknoloji (+%6/sv) inşaat sürelerini kısaltır.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Bina</th>
                        <th>Kategori</th>
                        <th>Seviye 1 Maliyet</th>
                        <th>Artış Çarpanı</th>
                        <th>Açıklama</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($buildings as $b): ?>
                    <tr>
                        <td>
                            <div class="item-cell">
                                <img src="assets/buildings/<?= htmlspecialchars($b['img']) ?>" alt="" class="item-icon" onerror="this.style.opacity='0.25'">
                                <strong><?= htmlspecialchars($b['name']) ?></strong>
                            </div>
                        </td>
                        <td><span class="badge"><?= htmlspecialchars($bCatLabels[$b['category']] ?? $b['category']) ?></span></td>
                        <td class="res-line">
                            <span class="m">M: <?= number_format((int)$b['base_m']) ?></span> |
                            <span class="c">K: <?= number_format((int)$b['base_c']) ?></span> |
                            <span class="s">S: <?= number_format((int)$b['base_s']) ?></span>
                        </td>
                        <td><?= number_format((float)$b['factor'], 2) ?>x</td>
                        <td><?= htmlspecialchars($b['desc']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- === 6. GÜNLÜK SERİ & GÖREV ÖDÜLLERİ === -->
    <!-- ===================================================================== -->
    <section id="gorevler">
        <h2 class="sec-title">🎯 7 Günlük Giriş Serisi & Günlük Görev Sistemi</h2>
        <p class="sec-sub">Her gün oyuna giriş yaparak kesintisiz 7 günlük seri sandıklarını ve günlük görev ödüllerini ana gezegeninize aktarabilirsiniz.</p>
        <div class="mech-grid">
            <div class="mech-card">
                <h3>🔥 7 Günlük Giriş Serisi</h3>
                <ul>
                    <li>Ardışık her giriş günü ödül katlanarak büyür; <strong>7. Gün Büyük Komutan Sandığı</strong> yüksek miktarda Metal, Karbon, Silisyum ve Helyum-3 kazandırır.</li>
                    <li>Bir gün giriş yapılmazsa seri 1. günden yeniden başlar.</li>
                </ul>
            </div>
            <div class="mech-card">
                <h3>📋 Günlük Görevler</h3>
                <ul>
                    <li><strong>Altyapı Gelişimi (`daily_build`):</strong> Kolonide bina inşaatı başlatarak tamamlanır.</li>
                    <li><strong>Tersane Seferberliği (`daily_ship`):</strong> Tersanede gemi üretimi kuyruğa ekleyerek ilerler.</li>
                    <li>Tamamlanan görevlerin ödülleri tek tıkla aktif gezegen depolarına aktarılır.</li>
                </ul>
            </div>
        </div>
    </section>
</div>

</body>
</html>