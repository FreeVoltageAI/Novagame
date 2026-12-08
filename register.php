<?php
// register.php - NovaSektör v2 Oyuncu Kayıt ve Otomatik Ana Koloni Oluşturma Sayfası

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/core/SchemaManager.php';

// =========================================================================
// === [OTURUM & ŞEMA KONTROLÜ] BAŞLANGICI ===
// =========================================================================
$schemaManager = new SchemaManager($pdo);
$schemaManager->ensureSchema();

if (isset($_SESSION['user_id'])) {
    header("Location: overview.php");
    exit;
}

$errorMsg  = '';
$siteTitle = defined('GAME_NAME') ? GAME_NAME : 'NovaSektör v2';
$siteLogo  = defined('GAME_LOGO') ? GAME_LOGO : 'assets/logo.png';
// =========================================================================
// === [OTURUM & ŞEMA KONTROLÜ] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [findFreePlanetCoords] BAŞLANGICI: 10x8 haritada boş kare bulur ===
// =========================================================================
function findFreePlanetCoords(PDO $pdo): array {
    // 1..5 Galaksi, 1..50 Sistem, 1..80 (10x8 ızgara) kare taraması
    for ($attempt = 0; $attempt < 150; $attempt++) {
        $g = mt_rand(1, 5);
        $s = mt_rand(1, 50);
        $p = mt_rand(1, 80);

        $stmt = $pdo->prepare("SELECT id FROM planets WHERE galaxy = ? AND system = ? AND position = ? LIMIT 1");
        $stmt->execute([$g, $s, $p]);
        if (!$stmt->fetch()) {
            return ['galaxy' => $g, 'system' => $s, 'position' => $p];
        }
    }

    // Rastgele taramada bulunamazsa sıralı ilk boş kareyi bul
    for ($g = 1; $g <= 9; $g++) {
        for ($s = 1; $s <= 99; $s++) {
            for ($p = 1; $p <= 80; $p++) {
                $stmt = $pdo->prepare("SELECT id FROM planets WHERE galaxy = ? AND system = ? AND position = ? LIMIT 1");
                $stmt->execute([$g, $s, $p]);
                if (!$stmt->fetch()) {
                    return ['galaxy' => $g, 'system' => $s, 'position' => $p];
                }
            }
        }
    }

    return ['galaxy' => 1, 'system' => 1, 'position' => 1];
}
// =========================================================================
// === [findFreePlanetCoords] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [registerPlayer] BAŞLANGICI: Hesabı ve başlangıç gezegenini oluşturur ===
// =========================================================================
function registerPlayer(PDO $pdo, string $username, string $email, string $password, string $planetName): array {
    $username   = trim($username);
    $email      = trim($email);
    $planetName = trim($planetName) !== '' ? trim($planetName) : 'Ana Koloni';

    if (strlen($username) < 3 || strlen($username) > 25) {
        return ['ok' => false, 'msg' => 'Komutan adı 3 ile 25 karakter arasında olmalıdır.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'msg' => 'Geçerli bir e-posta adresi giriniz.'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'msg' => 'Şifreniz en az 6 karakter olmalıdır.'];
    }

    try {
        // Kullanıcı adı veya e-posta daha önce alınmış mı kontrol et
        $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmtCheck->execute([$username, $email]);
        if ($stmtCheck->fetch()) {
            return ['ok' => false, 'msg' => 'Bu komutan adı veya e-posta adresi zaten kullanılıyor.'];
        }

        $pdo->beginTransaction();

        $hashedPass = password_hash($password, PASSWORD_DEFAULT);
        $stmtUser = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'player')");
        $stmtUser->execute([$username, $email, $hashedPass]);
        $newUserId = (int)$pdo->lastInsertId();

        // 10x8 haritada boş kare bul ve başlangıç kaynaklarıyla Ana Koloni kur
        $coords = findFreePlanetCoords($pdo);
        $stmtPlanet = $pdo->prepare("
            INSERT INTO planets (
                user_id, planet_name, galaxy, system, position,
                metal, carbon, silicon, helium3, living_quarters, last_update
            ) VALUES (?, ?, ?, ?, ?, 800, 600, 350, 150, 1, NOW())
        ");
        $stmtPlanet->execute([
            $newUserId,
            $planetName,
            $coords['galaxy'],
            $coords['system'],
            $coords['position']
        ]);
        $newPlanetId = (int)$pdo->lastInsertId();

        // 10x8 X:Y koordinatını hesapla ve hoş geldiniz mesajı gönder
        $idx      = max(0, min(79, ((int)$coords['position']) - 1));
        $xyStr    = (($idx % 10) + 1) . ':' . (intdiv($idx, 10) + 1);
        $coordStr = "[{$coords['galaxy']}:{$coords['system']}] (Kare {$xyStr})";
        $gameName = defined('GAME_NAME') ? GAME_NAME : 'NovaSektör v2';

        $pdo->prepare("
            INSERT INTO messages (sender_id, recipient_id, subject, body, type)
            VALUES (NULL, ?, ?, ?, 'system')
        ")->execute([
            $newUserId,
            "🌌 {$gameName} Evrenine Hoş Geldin Komutan {$username}!",
            "İlk üssün {$planetName} {$coordStr} koordinatında kuruldu. Başlangıç olarak 1. seviye Yaşam Alanı ve temel kaynaklar kolonine aktarıldı. Oyun Kılavuzu sayfasından tüm mekanikleri inceleyebilirsin!"
        ]);

        $pdo->commit();

        return [
            'ok'        => true,
            'user_id'   => $newUserId,
            'planet_id' => $newPlanetId,
            'username'  => $username
        ];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'Kayıt sırasında sistem hatası oluştu: ' . $e->getMessage()];
    }
}
// =========================================================================
// === [registerPlayer] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [FORM POST İŞLEYİCİSİ] BAŞLANGICI ===
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = registerPlayer(
        $pdo,
        $_POST['username']    ?? '',
        $_POST['email']       ?? '',
        $_POST['password']    ?? '',
        $_POST['planet_name'] ?? 'Ana Koloni'
    );

    if ($res['ok']) {
        session_regenerate_id(true);
        $_SESSION['user_id']   = $res['user_id'];
        $_SESSION['planet_id'] = $res['planet_id'];
        $_SESSION['username']  = $res['username'];
        header("Location: overview.php");
        exit;
    } else {
        $errorMsg = $res['msg'];
    }
}
// =========================================================================
// === [FORM POST İŞLEYİCİSİ] BİTİŞİ ===
// =========================================================================
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($siteTitle); ?> - Yeni Komutan Kaydı</title>
    <style>
        * { box-sizing: border-box; }
        body {
            background:
                linear-gradient(rgba(9, 13, 22, 0.72), rgba(9, 13, 22, 0.84)),
                url('assets/bg.png') center center / cover no-repeat fixed;
            background-color: #090d16;
            color: #e2e8f0;
            font-family: 'Segoe UI', Tahoma, sans-serif;
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .auth-box {
            background: rgba(15, 23, 42, 0.88);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(148, 163, 184, 0.22);
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.55);
            border-radius: 10px;
            width: 100%;
            max-width: 420px;
            padding: 28px;
        }
        .auth-logo { display: block; max-height: 64px; max-width: 200px; margin: 0 auto 12px; border-radius: 8px; object-fit: contain; }
        .auth-title { text-align: center; font-size: 22px; font-weight: 800; color: #38bdf8; margin: 0 0 6px; letter-spacing: 0.8px; }
        .auth-sub { text-align: center; font-size: 13px; color: #94a3b8; margin-bottom: 22px; }
        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 5px; font-weight: 600; }
        .form-group input { width: 100%; background: rgba(9, 13, 22, 0.85); border: 1px solid #334155; color: #f8fafc; padding: 10px 12px; border-radius: 6px; font-size: 14px; outline: none; }
        .form-group input:focus { border-color: #38bdf8; }
        .btn-primary { width: 100%; background: #1d4ed8; color: #fff; border: none; padding: 11px; border-radius: 6px; font-size: 14px; font-weight: 700; cursor: pointer; margin-top: 6px; }
        .btn-primary:hover { background: #2563eb; }
        .alert-err { background: rgba(127, 29, 29, 0.9); border: 1px solid #991b1b; color: #fecaca; padding: 10px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 15px; }
        .auth-footer { text-align: center; margin-top: 18px; font-size: 13px; color: #94a3b8; }
        .auth-footer a { color: #38bdf8; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>

<div class="auth-box">
    <?php if ($siteLogo !== '' && (str_starts_with($siteLogo, 'http') || is_file(__DIR__ . '/' . $siteLogo))): ?>
        <img src="<?php echo htmlspecialchars($siteLogo); ?>" alt="<?php echo htmlspecialchars($siteTitle); ?>" class="auth-logo">
    <?php endif; ?>
    <h1 class="auth-title">🌌 <?php echo htmlspecialchars($siteTitle); ?></h1>
    <p class="auth-sub">İmparatorluğunu kur ve ilk kolonini yönet</p>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert-err">⚠️ <?php echo htmlspecialchars($errorMsg); ?></div>
    <?php endif; ?>

    <form method="POST" action="register.php">
        <div class="form-group">
            <label>Komutan Adı</label>
            <input type="text" name="username" required minlength="3" maxlength="25" placeholder="Örn: KaptanVega" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
        </div>
        <div class="form-group">
            <label>E-Posta Adresi</label>
            <input type="email" name="email" required placeholder="komutan@oyunadi.com" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
        </div>
        <div class="form-group">
            <label>Başlangıç Koloni Adı</label>
            <input type="text" name="planet_name" maxlength="30" placeholder="Ana Koloni" value="<?php echo htmlspecialchars($_POST['planet_name'] ?? 'Ana Koloni'); ?>">
        </div>
        <div class="form-group">
            <label>Şifre (En az 6 karakter)</label>
            <input type="password" name="password" required minlength="6" placeholder="••••••••">
        </div>
        <button type="submit" class="btn-primary">🚀 Koloniyi Kur ve Başla</button>
    </form>

    <div class="auth-footer">
        Zaten bir kolonin var mı? <a href="login.php">Giriş Yap</a>
    </div>
</div>

</body>
</html>