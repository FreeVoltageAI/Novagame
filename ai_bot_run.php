<?php
// ai_bot_run.php - NovaSektör v2 Cron Job Bot Tetikleyici & Otomatik Bakım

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

/**
 * Veritabanı şişmesini önlemek için periyodik log temizliği (6 saatte bir çalışır)
 */
function runPeriodicDbCleanup(PDO $pdo, int $intervalSeconds = 21600): ?array {
    $stampFile = __DIR__ . '/logs/.last_db_cleanup';
    $now       = time();
    $lastRun   = is_file($stampFile) ? (int)trim((string)@file_get_contents($stampFile)) : 0;

    if ($lastRun > 0 && ($now - $lastRun) < $intervalSeconds) {
        return null;
    }

    // Eşzamanlı cron çakışmasını önlemek için zaman damgasını baştan güncelle
    if (!is_dir(__DIR__ . '/logs')) {
        @mkdir(__DIR__ . '/logs', 0755, true);
    }
    @file_put_contents($stampFile, (string)$now, LOCK_EX);

    $stats = [
        'logistics_logs' => 0,
        'bot_messages'   => 0,
        'combat_logs'    => 0,
        'expired_tokens' => 0,
    ];

    try {
        // 1. 7 günden eski lojistik kayıtlarını sil (created_at Unix timestamp)
        $stmtLog = $pdo->prepare("DELETE FROM `logistics_logs` WHERE `created_at` < ?");
        $stmtLog->execute([$now - (7 * 86400)]);
        $stats['logistics_logs'] = $stmtLog->rowCount();

        // 2. Botların gelen kutusundaki 3 günden eski sistem/savaş mesajlarını sil
        $stmtMsg = $pdo->exec("
            DELETE FROM `messages`
            WHERE `recipient_id` IN (SELECT `user_id` FROM `ai_bots`)
              AND `created_at` < DATE_SUB(NOW(), INTERVAL 3 DAY)
        ");
        $stats['bot_messages'] = (int)$stmtMsg;

        // 3. 14 günden eski savaş raporlarını sil
        $stmtCombat = $pdo->exec("
            DELETE FROM `combat_logs`
            WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 14 DAY)
        ");
        $stats['combat_logs'] = (int)$stmtCombat;

        // 4. Süresi dolmuş mobil oturum tokenlarını sil
        $stmtTokens = $pdo->exec("DELETE FROM `mobile_tokens` WHERE `expires_at` < NOW()");
        $stats['expired_tokens'] = (int)$stmtTokens;
    } catch (Throwable $e) {
        $stats['error'] = $e->getMessage();
    }

    return $stats;
}

$botEngine    = new AiBotEngine($pdo);
$result       = $botEngine->runNextDueBot();
$cleanupStats = runPeriodicDbCleanup($pdo);

if ($cleanupStats !== null) {
    $result['db_cleanup'] = $cleanupStats;
}

$isDirectCli = ($sapi === 'cli');

if ($isDirectCli) {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . ($result['username'] ?? '-') . ': ' . ($result['summary'] ?? $result['msg'] ?? '');
    if ($cleanupStats !== null) {
        $line .= ' | Bakım: ' . json_encode($cleanupStats, JSON_UNESCAPED_UNICODE);
    }
    echo $line . PHP_EOL;
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
}