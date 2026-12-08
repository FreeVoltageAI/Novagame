<?php
// config/database.php - Kurulum Destekli Veritabanı Bağlantısı

// =========================================================================
// === [Ortam & Hata Ayarları] BAŞLANGICI ===
// =========================================================================
$isLocal = in_array($_SERVER['SERVER_NAME'] ?? 'localhost', ['localhost', '127.0.0.1'], true);

if ($isLocal) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_probability', '0');
    @session_start();
}
// =========================================================================
// === [Ortam & Hata Ayarları] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getDbConnection] BAŞLANGICI: db_config.json üzerinden PDO bağlantısı döndürür ===
// =========================================================================
function getDbConnection(): PDO {
    $customConfigFile = __DIR__ . '/db_config.json';

    if (!is_file($customConfigFile)) {
        $currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if ($currentScript !== 'kurulum.php' && is_file('kurulum.php')) {
            header('Location: kurulum.php');
            exit;
        }
        throw new RuntimeException('Veritabanı yapılandırması (config/db_config.json) bulunamadı. Lütfen kurulumu tamamlayın.');
    }

    $cfg = json_decode((string)file_get_contents($customConfigFile), true);
    if (!is_array($cfg) || empty($cfg['db_name']) || empty($cfg['db_user'])) {
        throw new RuntimeException('config/db_config.json dosyası geçersiz veya eksik.');
    }

    $host = (string)($cfg['db_host'] ?? 'localhost');
    $db   = (string)$cfg['db_name'];
    $user = (string)$cfg['db_user'];
    $pass = (string)($cfg['db_pass'] ?? '');

    $dsn = "mysql:host={$host};dbname={$db};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    return new PDO($dsn, $user, $pass, $options);
}
// =========================================================================
// === [getDbConnection] BİTİŞİ ===
// =========================================================================

$pdo = getDbConnection();


// =========================================================================
// === [Site Ayarları Yükleyici] BAŞLANGICI: Oyun adı ve logosunu okur ===
// =========================================================================
$GAME_NAME = 'NovaSektör v2';
$GAME_LOGO = 'assets/logo.png';

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `site_settings` (
            `setting_key` VARCHAR(64) NOT NULL,
            `setting_value` TEXT NOT NULL,
            PRIMARY KEY (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
        ('site_name', 'NovaSektör v2'),
        ('site_logo', 'assets/logo.png')
    ");

    $stmtSettings = $pdo->query("SELECT setting_key, setting_value FROM site_settings");
    foreach ($stmtSettings->fetchAll() as $row) {
        if ($row['setting_key'] === 'site_name' && trim((string)$row['setting_value']) !== '') {
            $GAME_NAME = (string)$row['setting_value'];
        } elseif ($row['setting_key'] === 'site_logo' && trim((string)$row['setting_value']) !== '') {
            $GAME_LOGO = (string)$row['setting_value'];
        }
    }
} catch (Exception $e) {
    // Bağlantı veya tablo erişim hatasında mevcut oyun varsayılanlarıyla devam eder
}

if (!defined('GAME_NAME')) define('GAME_NAME', $GAME_NAME);
if (!defined('GAME_LOGO')) define('GAME_LOGO', $GAME_LOGO);
// =========================================================================
// === [Site Ayarları Yükleyici] BİTİŞİ ===
// =========================================================================