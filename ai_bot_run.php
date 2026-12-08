<?php
// ai_bot_run.php - NovaSektör v2 Cron Job Bot Tetikleyici

$dbCandidates = [
    __DIR__ . '/config/database.php',
    __DIR__ . '/config/db.php',
    __DIR__ . '/db.php',
    __DIR__ . '/includes/db.php',
];

foreach ($dbCandidates as $dbFile) {
    if (file_exists($dbFile)) {
        require_once $dbFile;
        break;
    }
}

if (!isset($pdo) && isset($db) && ($db instanceof PDO)) {
    $pdo = $db;
} elseif (!isset($pdo) && isset($conn) && ($conn instanceof PDO)) {
    $pdo = $conn;
}

require_once __DIR__ . '/core/AiBotEngine.php';

// Güvenlik: CLI / CGI Cron veya doğru secret key ile çalışsın
$cronSecret = 'NS_BOT_CRON_2026';
$sapi       = strtolower((string)php_sapi_name());
$isCronSapi = in_array($sapi, ['cli', 'cgi-fcgi', 'litespeed', 'fpm-fcgi'], true);
$cliKey     = (string)($argv[1] ?? '');
$hasSecret  = (
    (isset($_GET['key']) && hash_equals($cronSecret, (string)$_GET['key']))
    || ($cliKey !== '' && hash_equals($cronSecret, $cliKey))
);

if (!$isCronSapi && !$hasSecret) {
    http_response_code(403);
    exit('Forbidden');
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    exit('PDO baglantisi bulunamadi.');
}

$botEngine = new AiBotEngine($pdo);
$result    = $botEngine->runNextDueBot();

$isDirectCli = ($sapi === 'cli');

if ($isDirectCli) {
    echo '[' . date('Y-m-d H:i:s') . '] ' . ($result['username'] ?? '-') . ': ' . ($result['summary'] ?? $result['msg'] ?? '') . PHP_EOL;
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
}