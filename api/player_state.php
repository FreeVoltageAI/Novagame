<?php
// api/player_state.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/database.php';

$token = trim((string)($_GET['token'] ?? ''));
if ($token === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Token eksik.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmtToken = $pdo->prepare("
        SELECT mt.user_id, u.username
        FROM mobile_tokens mt
        JOIN users u ON u.id = mt.user_id
        WHERE mt.token = ? AND mt.expires_at > NOW()
        LIMIT 1
    ");
    $stmtToken->execute([$token]);
    $session = $stmtToken->fetch(PDO::FETCH_ASSOC);

    if (!$session) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Geçersiz veya süresi dolmuş token.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $userId = (int)$session['user_id'];

    $stmtPlanets = $pdo->prepare("
        SELECT *
        FROM planets
        WHERE user_id = ?
        ORDER BY id ASC
    ");
    $stmtPlanets->execute([$userId]);
    $planets = $stmtPlanets->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok' => true,
        'user_id' => $userId,
        'username' => $session['username'],
        'planets' => $planets,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Oyuncu verisi alınamadı: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}