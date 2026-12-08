<?php
// login.php - NovaSektör v2 Komutan Giriş Sayfası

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
// === [findAvailableHomeSlot] BAŞLANGICI: 10x8 haritada boş kare seçer ===
// =========================================================================
function findAvailableHomeSlot(PDO $pdo): array {
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $g = mt_rand(1, 5);
        $s = mt_rand(1, 50);
        $p = mt_rand(1, 80); // 10x8 sektör ızgarası (1-80)

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM planets WHERE galaxy = ? AND system = ? AND position = ?");
        $stmt->execute([$g, $s, $p]);
        if ((int)$stmt->fetchColumn() === 0) {
            return [$g, $s, $p];
        }
    }
    return [1, 1, mt_rand(1, 80)];
}
// =========================================================================
// === [findAvailableHomeSlot] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [authenticatePlayer] BAŞLANGICI: Kullanıcıyı doğrular ve aktif gezegeni seçer ===
// =========================================================================
function authenticatePlayer(PDO $pdo, string $loginInput, string $password): array {
    $loginInput = trim($loginInput);
    if ($loginInput === '' || $password === '') {
        return ['ok' => false, 'msg' => 'Lütfen komutan adı/e-posta ve şifrenizi giriniz.'];
    }

    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->execute([$loginInput, $loginInput]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            return ['ok' => false, 'msg' => 'Komutan adı veya şifre hatalı!'];
        }

        $userId = (int)$user['id'];

        // Kullanıcının ilk gezegenini bul (Yoksa 10x8 haritada boş kareye ana koloni kur)
        $stmtPlanet = $pdo->prepare("SELECT id FROM planets WHERE user_id = ? ORDER BY id ASC LIMIT 1");
        $stmtPlanet->execute([$userId]);
        $planetId = (int)($stmtPlanet->fetchColumn() ?: 0);

        if ($planetId === 0) {
            [$g, $s, $p] = findAvailableHomeSlot($pdo);
            $pdo->prepare("
                INSERT INTO planets (user_id, planet_name, galaxy, system, position, metal, carbon, silicon, helium3, living_quarters, last_update)
                VALUES (?, 'Ana Koloni', ?, ?, ?, 800, 600, 350, 150, 1, NOW())
            ")->execute([$userId, $g, $s, $p]);
            $planetId = (int)$pdo->lastInsertId();
        }

        return [
            'ok'        => true,
            'user_id'   => $userId,
            'planet_id' => $planetId,
            'username'  => $user['username']
        ];
    } catch (Exception $e) {
        return ['ok' => false, 'msg' => 'Giriş sırasında sistem hatası oluştu.'];
    }
}
// =========================================================================
// === [authenticatePlayer] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [LOGIN POST İŞLEYİCİSİ] BAŞLANGICI ===
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $auth = authenticatePlayer($pdo, $_POST['login'] ?? '', $_POST['password'] ?? '');

    if ($auth['ok']) {
        session_regenerate_id(true);
        $_SESSION['user_id']   = $auth['user_id'];
        $_SESSION['planet_id'] = $auth['planet_id'];
        $_SESSION['username']  = $auth['username'];
        header("Location: overview.php");
        exit;
    } else {
        $errorMsg = $auth['msg'];
    }
}
// =========================================================================
// === [LOGIN POST İŞLEYİCİSİ] BİTİŞİ ===
// =========================================================================
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($siteTitle); ?> - Komutan Girişi</title>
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
            max-width: 400px;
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
    <p class="auth-sub">Komuta merkezine bağlan</p>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert-err">⚠️ <?php echo htmlspecialchars($errorMsg); ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php">
        <div class="form-group">
            <label>Komutan Adı veya E-Posta</label>
            <input type="text" name="login" required placeholder="KaptanVega" value="<?php echo htmlspecialchars($_POST['login'] ?? ''); ?>">
        </div>
        <div class="form-group">
            <label>Şifre</label>
            <input type="password" name="password" required placeholder="••••••••">
        </div>
        <button type="submit" class="btn-primary">🔓 Komuta Merkezine Gir</button>
    </form>

    <div class="auth-footer">
        Henüz bir kolonin yok mu? <a href="register.php">Hemen Kayıt Ol</a>
    </div>
</div>

</body>
</html>