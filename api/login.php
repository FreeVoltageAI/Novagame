<?php
// api/login.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '[]', true);
if (!is_array($data) || empty($data)) {
    $data = $_POST;
}

$loginInput = trim((string)($data['username'] ?? ''));
$password = (string)($data['password'] ?? '');

if ($loginInput === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Kullanıcı adı/e-posta ve şifre gerekli.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Hem username hem email kontrolü, sütunları dinamik alıyoruz
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
    $stmt->execute([$loginInput, $loginInput]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Tablodaki şifre sütunu password_hash veya password olabilir
    $hash = $user['password_hash'] ?? ($user['password'] ?? '');
    if (!$user || $hash === '' || !password_verify($password, $hash)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Hatalı bilgi veya şifre.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', time() + 86400 * 7);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mobile_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token VARCHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $ins = $pdo->prepare("INSERT INTO mobile_tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
    $ins->execute([(int)$user['id'], $token, $expiresAt]);

    echo json_encode([
        'ok' => true,
        'token' => $token,
        'user_id' => (int)$user['id'],
        'username' => $user['username'],
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    // Gerçek hatayı ekranda görmek için geçici olarak mesajı ekledik:
    echo json_encode(['ok' => false, 'error' => 'Hata: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}