<?php
// profile.php - NovaSektör v2 Sade Oyuncu Paneli (Kaptan Bilgileri & Şifre Değiştirme)
require_once __DIR__ . '/includes/header.php';

$feedbackMsg  = '';
$feedbackType = '';

// Kaptan kullanıcı kaydını çek
$stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmtUser->execute([$userId]);
$userRow = $stmtUser->fetch() ?: [];

$captainName = (string)($userRow['username'] ?? ($_SESSION['username'] ?? 'Komutan'));
$captainRole = (string)($userRow['role'] ?? ($userRole ?? 'player'));
$roleLabel   = ($captainRole === 'admin') ? 'Sistem Yöneticisi (Admin)' : 'Komutan (Oyuncu)';

// users tablosundaki şifre sütununu tespit et
$passwordCol = null;
foreach (['password_hash', 'password'] as $colCandidate) {
    if (array_key_exists($colCandidate, $userRow)) {
        $passwordCol = $colCandidate;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'change_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass     = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        $storedHash = $passwordCol ? (string)($userRow[$passwordCol] ?? '') : '';

        if ($currentPass === '' || $newPass === '' || $confirmPass === '') {
            $feedbackMsg  = 'Lütfen mevcut şifre, yeni şifre ve şifre tekrarı alanlarını doldurun.';
            $feedbackType = 'error';
        } elseif (!$passwordCol || $storedHash === '' || !password_verify($currentPass, $storedHash)) {
            $feedbackMsg  = 'Mevcut şifreniz hatalı.';
            $feedbackType = 'error';
        } elseif (mb_strlen($newPass) < 6) {
            $feedbackMsg  = 'Yeni şifre en az 6 karakter olmalıdır.';
            $feedbackType = 'error';
        } elseif ($newPass !== $confirmPass) {
            $feedbackMsg  = 'Yeni şifre ile şifre tekrarı uyuşmuyor.';
            $feedbackType = 'error';
        } elseif (password_verify($newPass, $storedHash)) {
            $feedbackMsg  = 'Yeni şifre mevcut şifrenizle aynı olamaz.';
            $feedbackType = 'error';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $sqlUpd  = "UPDATE users SET {$passwordCol} = ? WHERE id = ?";
            $stmtUpd = $pdo->prepare($sqlUpd);
            $stmtUpd->execute([$newHash, $userId]);

            $userRow[$passwordCol] = $newHash;
            $feedbackMsg  = 'Şifreniz başarıyla güncellendi.';
            $feedbackType = 'success';
        }
    }
}

$colonyCount = is_array($myPlanetsList) ? count($myPlanetsList) : 0;
$activePName = (string)($planet['planet_name'] ?? 'Bilinmeyen Gezegen');
$activeCoord = '[' . (int)($planet['galaxy'] ?? 1) . ':' . (int)($planet['system'] ?? 1) . ':' . (int)($planet['position'] ?? 1) . ']';
?>

<style>
    .panel-grid { display: grid; grid-template-columns: 1fr 1.15fr; gap: 16px; margin-bottom: 18px; }
    @media (max-width: 900px) { .panel-grid { grid-template-columns: 1fr; } }
    .panel-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 16px; }
    .panel-card h3 { margin: 0 0 12px 0; font-size: 15px; font-weight: 700; color: #f1f5f9; border-bottom: 1px solid #1e293b; padding-bottom: 8px; }
    .info-row { display: flex; justify-content: space-between; align-items: center; padding: 9px 11px; background: #090d16; border: 1px solid #1e293b; border-radius: 6px; margin-bottom: 8px; font-size: 12.5px; }
    .info-row span { color: #94a3b8; }
    .info-row strong { color: #f8fafc; }
    .form-group { margin-bottom: 11px; }
    .form-group label { display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600; }
    .form-group input { width: 100%; background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 8px 10px; border-radius: 6px; font-size: 13px; }
    .form-group input:focus { outline: none; border-color: #38bdf8; }
    .btn-panel { background: #2563eb; color: #fff; border: none; padding: 9px 15px; border-radius: 6px; font-weight: 700; font-size: 12.5px; cursor: pointer; width: 100%; }
    .btn-panel:hover { background: #3b82f6; }
</style>

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<div class="panel-grid">
    <div class="panel-card">
        <h3>🧑‍🚀 Kaptan Bilgileri</h3>

        <div class="info-row">
            <span>Kaptan Adı</span>
            <strong><?php echo htmlspecialchars($captainName); ?></strong>
        </div>

        <div class="info-row">
            <span>Hesap Rolü</span>
            <strong><?php echo htmlspecialchars($roleLabel); ?></strong>
        </div>

        <div class="info-row">
            <span>Toplam Koloni</span>
            <strong><?php echo number_format($colonyCount); ?> Gezegen</strong>
        </div>

        <div class="info-row">
            <span>Aktif Gezegen</span>
            <strong><?php echo htmlspecialchars($activePName); ?> <?php echo htmlspecialchars($activeCoord); ?></strong>
        </div>
    </div>

    <div class="panel-card">
        <h3>🔐 Şifre Değiştir</h3>

        <form method="POST">
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label for="current_password">Mevcut Şifre</label>
                <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
            </div>

            <div class="form-group">
                <label for="new_password">Yeni Şifre (En az 6 karakter)</label>
                <input type="password" id="new_password" name="new_password" minlength="6" required autocomplete="new-password">
            </div>

            <div class="form-group">
                <label for="confirm_password">Yeni Şifre (Tekrar)</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="6" required autocomplete="new-password">
            </div>

            <button type="submit" class="btn-panel">🔑 Şifreyi Güncelle</button>
        </form>
    </div>
</div>

<?php
if (is_file(__DIR__ . '/includes/footer.php')) {
    require_once __DIR__ . '/includes/footer.php';
} else {
    echo '</main></div></body></html>';
}