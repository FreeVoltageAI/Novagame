<?php
declare(strict_types=1);

$lockFile   = __DIR__ . '/install.lock';
$configDir  = __DIR__ . '/config';
$configFile = $configDir . '/db_config.json';

if (file_exists($lockFile) || is_file($configFile)) {
    die('Kurulum daha önce tamamlanmış. Yeniden kurulum için config/db_config.json ve install.lock dosyalarını silmelisiniz.');
}

$error       = '';
$success     = false;
$selfDeleted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost     = trim($_POST['db_host'] ?? 'localhost');
    $dbName     = trim($_POST['db_name'] ?? '');
    $dbUser     = trim($_POST['db_user'] ?? '');
    $dbPass     = $_POST['db_pass'] ?? '';
    $siteName   = trim($_POST['site_name'] ?? 'NovaSektör v2');
    $adminUser  = trim($_POST['admin_user'] ?? 'administrator');
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPass  = $_POST['admin_pass'] ?? '';

    if ($dbHost === '' || $dbName === '' || $dbUser === '' || $adminUser === '' || $adminEmail === '' || $adminPass === '') {
        $error = 'Lütfen veritabanı şifresi hariç tüm alanları eksiksiz doldurun.';
    } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Geçerli bir yönetici e-posta adresi girin.';
    } elseif (strlen($adminPass) < 6) {
        $error = 'Yönetici şifresi en az 6 karakter olmalıdır.';
    } else {
        try {
            $dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            $tables = [
                "CREATE TABLE IF NOT EXISTS `ai_bots` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `personality` varchar(20) NOT NULL DEFAULT 'balanced',
                  `tick_interval` int(11) NOT NULL DEFAULT 180,
                  `last_tick_at` bigint(20) NOT NULL DEFAULT 0,
                  `is_active` tinyint(1) NOT NULL DEFAULT 1,
                  `last_action` varchar(255) NOT NULL DEFAULT 'Henüz hamle yapmadı',
                  `created_at` datetime DEFAULT current_timestamp(),
                  `attack_cooldown` int(11) NOT NULL DEFAULT 7200,
                  `attack_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT 25,
                  `last_attack_at` bigint(20) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `user_id` (`user_id`),
                  KEY `is_active` (`is_active`,`last_tick_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `building_queue` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `planet_id` int(11) NOT NULL,
                  `building_key` varchar(50) NOT NULL,
                  `target_level` int(11) NOT NULL DEFAULT 1,
                  `end_time` bigint(20) NOT NULL,
                  PRIMARY KEY (`id`),
                  KEY `planet_id` (`planet_id`,`end_time`),
                  KEY `idx_bq_end_time` (`end_time`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `build_queue` (
                  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                  `planet_id` int(10) UNSIGNED NOT NULL,
                  `user_id` int(10) UNSIGNED NOT NULL,
                  `building_key` varchar(64) NOT NULL,
                  `target_level` int(11) NOT NULL DEFAULT 1,
                  `start_time` bigint(20) NOT NULL,
                  `end_time` bigint(20) NOT NULL,
                  PRIMARY KEY (`id`),
                  KEY `idx_bq_planet` (`planet_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `combat_logs` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `attacker_user_id` int(11) NOT NULL,
                  `attacker_name` varchar(100) NOT NULL,
                  `defender_user_id` int(11) NOT NULL,
                  `defender_name` varchar(100) NOT NULL,
                  `origin_planet_id` int(11) NOT NULL,
                  `origin_planet_name` varchar(100) NOT NULL,
                  `origin_coord` varchar(50) NOT NULL,
                  `target_planet_id` int(11) NOT NULL,
                  `target_planet_name` varchar(100) NOT NULL,
                  `target_coord` varchar(50) NOT NULL,
                  `outcome` varchar(50) NOT NULL,
                  `attacker_units_summary` text DEFAULT NULL,
                  `defender_units_summary` text DEFAULT NULL,
                  `attacker_losses_summary` text DEFAULT NULL,
                  `defender_losses_summary` text DEFAULT NULL,
                  `attacker_units_json` longtext DEFAULT NULL,
                  `defender_units_json` longtext DEFAULT NULL,
                  `attacker_losses_json` longtext DEFAULT NULL,
                  `defender_losses_json` longtext DEFAULT NULL,
                  `loot_metal` bigint(20) NOT NULL DEFAULT 0,
                  `loot_carbon` bigint(20) NOT NULL DEFAULT 0,
                  `loot_silicon` bigint(20) NOT NULL DEFAULT 0,
                  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_attacker` (`attacker_user_id`),
                  KEY `idx_defender` (`defender_user_id`),
                  KEY `idx_created` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `daily_quests` (
                  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` int(10) UNSIGNED NOT NULL,
                  `quest_key` varchar(64) NOT NULL,
                  `quest_date` date NOT NULL,
                  `progress` int(11) NOT NULL DEFAULT 0,
                  `target` int(11) NOT NULL DEFAULT 1,
                  `claimed` tinyint(1) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uniq_user_quest_date` (`user_id`,`quest_key`,`quest_date`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `fleet_missions` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `mission_type` varchar(30) NOT NULL DEFAULT 'transport',
                  `origin_planet_id` int(11) NOT NULL,
                  `target_planet_id` int(11) DEFAULT NULL,
                  `target_galaxy` int(11) NOT NULL DEFAULT 1,
                  `target_system` int(11) NOT NULL DEFAULT 1,
                  `target_position` int(11) NOT NULL DEFAULT 1,
                  `fleet_json` text NOT NULL,
                  `metal` double NOT NULL DEFAULT 0,
                  `carbon` double NOT NULL DEFAULT 0,
                  `silicon` double NOT NULL DEFAULT 0,
                  `helium3` double NOT NULL DEFAULT 0,
                  `arrival_time` bigint(20) NOT NULL,
                  `return_time` bigint(20) NOT NULL DEFAULT 0,
                  `status` varchar(20) NOT NULL DEFAULT 'traveling',
                  PRIMARY KEY (`id`),
                  KEY `user_id` (`user_id`,`status`,`arrival_time`),
                  KEY `idx_status_arrival` (`status`,`arrival_time`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `game_config` (
                  `config_key` varchar(60) NOT NULL,
                  `config_value` varchar(255) NOT NULL,
                  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                  PRIMARY KEY (`config_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `game_overrides` (
                  `category` varchar(20) NOT NULL,
                  `item_key` varchar(50) NOT NULL,
                  `data_json` text NOT NULL,
                  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                  PRIMARY KEY (`category`,`item_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `login_streaks` (
                  `user_id` int(10) UNSIGNED NOT NULL,
                  `streak_day` int(11) NOT NULL DEFAULT 1,
                  `last_claim_date` date DEFAULT NULL,
                  PRIMARY KEY (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `logistics_logs` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `origin_planet_id` int(11) NOT NULL,
                  `target_planet_id` int(11) DEFAULT NULL,
                  `action_type` varchar(40) NOT NULL,
                  `metal` bigint(20) NOT NULL DEFAULT 0,
                  `carbon` bigint(20) NOT NULL DEFAULT 0,
                  `silicon` bigint(20) NOT NULL DEFAULT 0,
                  `helium3` bigint(20) NOT NULL DEFAULT 0,
                  `ships_summary` varchar(255) NOT NULL DEFAULT '',
                  `note` varchar(255) NOT NULL DEFAULT '',
                  `created_at` int(11) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  KEY `idx_log_logs_user_id` (`user_id`,`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `logistics_missions` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `origin_planet_id` int(11) NOT NULL,
                  `target_planet_id` int(11) NOT NULL,
                  `status` enum('going','returning') NOT NULL DEFAULT 'going',
                  `metal` bigint(20) NOT NULL DEFAULT 0,
                  `carbon` bigint(20) NOT NULL DEFAULT 0,
                  `silicon` bigint(20) NOT NULL DEFAULT 0,
                  `helium3` bigint(20) NOT NULL DEFAULT 0,
                  `ships_json` text DEFAULT NULL,
                  `ships_summary` varchar(255) NOT NULL DEFAULT '',
                  `leg_duration` int(11) NOT NULL DEFAULT 30,
                  `arrival_time` int(11) NOT NULL DEFAULT 0,
                  `created_at` int(11) NOT NULL DEFAULT 0,
                  `fleet_json` text DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  KEY `idx_log_missions_user_status` (`user_id`,`status`),
                  KEY `idx_log_missions_arrival` (`arrival_time`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `messages` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `sender_id` int(11) DEFAULT NULL,
                  `recipient_id` int(11) NOT NULL,
                  `subject` varchar(160) NOT NULL,
                  `body` text NOT NULL,
                  `type` varchar(30) NOT NULL DEFAULT 'system',
                  `is_read` tinyint(1) NOT NULL DEFAULT 0,
                  `created_at` datetime DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `recipient_id` (`recipient_id`,`is_read`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `mobile_tokens` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `token` varchar(64) NOT NULL,
                  `expires_at` datetime NOT NULL,
                  `created_at` datetime DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `token` (`token`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `pirate_daily_raids` (
                  `raid_date` date NOT NULL,
                  `target_user_id` int(11) NOT NULL,
                  `target_planet_id` int(11) NOT NULL,
                  `pirate_victory` tinyint(1) NOT NULL DEFAULT 0,
                  `summary_text` varchar(255) NOT NULL DEFAULT '',
                  `created_at` timestamp NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`raid_date`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `planets` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `planet_name` varchar(60) NOT NULL DEFAULT 'Ana Koloni',
                  `galaxy` int(11) NOT NULL DEFAULT 1,
                  `system` int(11) NOT NULL DEFAULT 1,
                  `position` int(11) NOT NULL DEFAULT 1,
                  `metal` double NOT NULL DEFAULT 500,
                  `carbon` double NOT NULL DEFAULT 500,
                  `silicon` double NOT NULL DEFAULT 250,
                  `helium3` double NOT NULL DEFAULT 100,
                  `energy_max` int(11) NOT NULL DEFAULT 0,
                  `energy_used` int(11) NOT NULL DEFAULT 0,
                  `last_update` datetime DEFAULT current_timestamp(),
                  `metal_mine` int(11) NOT NULL DEFAULT 0,
                  `carbon_mine` int(11) NOT NULL DEFAULT 0,
                  `silicon_mine` int(11) NOT NULL DEFAULT 0,
                  `helium_plant` int(11) NOT NULL DEFAULT 0,
                  `solar_plant` int(11) NOT NULL DEFAULT 0,
                  `fusion_reactor` int(11) NOT NULL DEFAULT 0,
                  `metal_storage` int(11) NOT NULL DEFAULT 0,
                  `carbon_storage` int(11) NOT NULL DEFAULT 0,
                  `silicon_storage` int(11) NOT NULL DEFAULT 0,
                  `helium_storage` int(11) NOT NULL DEFAULT 0,
                  `living_quarters` int(11) NOT NULL DEFAULT 0,
                  `robot_factory` int(11) NOT NULL DEFAULT 0,
                  `shipyard` int(11) NOT NULL DEFAULT 0,
                  `research_lab` int(11) NOT NULL DEFAULT 0,
                  `command_center` int(11) NOT NULL DEFAULT 0,
                  `sensor_phalanx` int(11) NOT NULL DEFAULT 0,
                  `shield_dome` int(11) NOT NULL DEFAULT 0,
                  `defense_turret` int(11) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uniq_coords` (`galaxy`,`system`,`position`),
                  KEY `user_id` (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `planet_logistics` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `planet_id` int(11) NOT NULL,
                  `user_id` int(11) NOT NULL,
                  `building_level` int(11) NOT NULL DEFAULT 0,
                  `is_main_hub` tinyint(1) NOT NULL DEFAULT 0,
                  `target_planet_id` int(11) DEFAULT NULL,
                  `is_auto_enabled` tinyint(1) NOT NULL DEFAULT 1,
                  `auto_pull_enabled` tinyint(1) NOT NULL DEFAULT 1,
                  `stored_metal` bigint(20) NOT NULL DEFAULT 0,
                  `stored_carbon` bigint(20) NOT NULL DEFAULT 0,
                  `stored_silicon` bigint(20) NOT NULL DEFAULT 0,
                  `stored_helium3` bigint(20) NOT NULL DEFAULT 0,
                  `suboptimal_efficiency` tinyint(1) NOT NULL DEFAULT 0,
                  `efficiency_note` varchar(255) NOT NULL DEFAULT '',
                  `updated_at` int(11) NOT NULL DEFAULT 0,
                  `limit_metal` int(11) NOT NULL DEFAULT 0,
                  `limit_carbon` int(11) NOT NULL DEFAULT 0,
                  `limit_silicon` int(11) NOT NULL DEFAULT 0,
                  `limit_helium3` int(11) NOT NULL DEFAULT 0,
                  `last_dispatched_at` int(11) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uq_planet_logistics_planet` (`planet_id`),
                  KEY `idx_planet_logistics_user` (`user_id`),
                  KEY `idx_planet_logistics_target` (`target_planet_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `planet_ships` (
                  `planet_id` int(11) NOT NULL,
                  `ship_key` varchar(50) NOT NULL,
                  `quantity` int(11) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`planet_id`,`ship_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `research_queue` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `research_key` varchar(50) NOT NULL,
                  `target_level` int(11) NOT NULL DEFAULT 1,
                  `end_time` bigint(20) NOT NULL,
                  PRIMARY KEY (`id`),
                  KEY `user_id` (`user_id`,`end_time`),
                  KEY `idx_rq_end_time` (`end_time`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `shipyard_queue` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `planet_id` int(11) NOT NULL,
                  `priority` int(11) NOT NULL DEFAULT 0,
                  `ship_key` varchar(50) NOT NULL,
                  `quantity` int(11) NOT NULL DEFAULT 1,
                  `start_time` int(10) UNSIGNED DEFAULT NULL,
                  `end_time` bigint(20) NOT NULL,
                  PRIMARY KEY (`id`),
                  KEY `planet_id` (`planet_id`,`end_time`),
                  KEY `idx_sq_end_time` (`end_time`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `site_settings` (
                  `setting_key` varchar(64) NOT NULL,
                  `setting_value` text NOT NULL,
                  PRIMARY KEY (`setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `users` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `username` varchar(50) NOT NULL,
                  `email` varchar(120) NOT NULL,
                  `password` varchar(255) NOT NULL,
                  `role` varchar(20) NOT NULL DEFAULT 'player',
                  `created_at` datetime DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `username` (`username`),
                  UNIQUE KEY `email` (`email`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `user_daily_quests` (
                  `user_id` int(11) NOT NULL,
                  `quest_date` date NOT NULL,
                  `quest_key` varchar(40) NOT NULL,
                  `progress` int(11) NOT NULL DEFAULT 0,
                  `is_claimed` tinyint(1) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`user_id`,`quest_date`,`quest_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `user_daily_rewards` (
                  `user_id` int(11) NOT NULL,
                  `streak_day` int(11) NOT NULL DEFAULT 1,
                  `last_claim_date` date NOT NULL,
                  PRIMARY KEY (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `user_daily_trades` (
                  `user_id` int(11) NOT NULL,
                  `trade_date` date NOT NULL,
                  `trade_count` int(11) NOT NULL DEFAULT 0,
                  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                  PRIMARY KEY (`user_id`,`trade_date`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

                "CREATE TABLE IF NOT EXISTS `user_research` (
                  `user_id` int(11) NOT NULL,
                  `research_key` varchar(50) NOT NULL,
                  `level` int(11) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`user_id`,`research_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;"
            ];

            foreach ($tables as $sql) {
                $pdo->exec($sql);
            }

            // Site ayarlarını kaydet (database.php ile tam uyumlu anahtarlar)
            $stmtSite = $pdo->prepare("
                INSERT INTO `site_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            $stmtSite->execute(['site_name', $siteName]);
            $stmtSite->execute(['site_logo', 'assets/logo.png']);

            // Yönetici hesabı yoksa oluştur
            $userCount = (int)$pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
            if ($userCount === 0) {
                $hashedPass = password_hash($adminPass, PASSWORD_BCRYPT);
                $stmtUser = $pdo->prepare("INSERT INTO `users` (`username`, `email`, `password`, `role`) VALUES (?, ?, ?, 'admin')");
                $stmtUser->execute([$adminUser, $adminEmail, $hashedPass]);
                $adminId = (int)$pdo->lastInsertId();

                $stmtPlanet = $pdo->prepare("INSERT INTO `planets` (`user_id`, `planet_name`, `galaxy`, `system`, `position`) VALUES (?, 'Komuta Merkezi', 1, 1, 1)");
                $stmtPlanet->execute([$adminId]);
            }

            // config/ klasörünü ve db_config.json dosyasını oluştur
            if (!is_dir($configDir) && !mkdir($configDir, 0755, true) && !is_dir($configDir)) {
                throw new RuntimeException('config/ klasörü oluşturulamadı.');
            }

            $jsonPayload = json_encode([
                'db_host' => $dbHost,
                'db_name' => $dbName,
                'db_user' => $dbUser,
                'db_pass' => $dbPass,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if (file_put_contents($configFile, $jsonPayload . "\n") === false) {
                throw new RuntimeException('config/db_config.json dosyası yazılamadı. Klasör izinlerini (CHMOD 755) kontrol edin.');
            }

            // JSON dosyasının dışarıdan doğrudan okunmasını engelle
            $htaccessFile = $configDir . '/.htaccess';
            if (!file_exists($htaccessFile)) {
                @file_put_contents($htaccessFile, "<Files \"db_config.json\">\n    Require all denied\n</Files>\n");
            }

            file_put_contents($lockFile, date('Y-m-d H:i:s'));
            $success     = true;
            $selfDeleted = @unlink(__FILE__);
        } catch (Throwable $e) {
            $error = 'Kurulum hatası: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NovaSektör v2 - Kurulum Sihirbazı</title>
    <style>
        body { background: #0b0f19; color: #e2e8f0; font-family: system-ui, -apple-system, sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .box { background: #131b2e; border: 1px solid #1e293b; border-radius: 12px; padding: 28px; width: 100%; max-width: 460px; box-shadow: 0 15px 35px rgba(0,0,0,0.5); }
        h1 { margin: 0 0 6px; font-size: 22px; color: #38bdf8; }
        p.sub { margin: 0 0 20px; font-size: 13px; color: #94a3b8; }
        label { display: block; font-size: 12px; color: #cbd5e1; margin: 12px 0 4px; }
        input { width: 100%; box-sizing: border-box; padding: 10px 12px; background: #0f172a; border: 1px solid #334155; border-radius: 6px; color: #f8fafc; font-size: 14px; }
        input:focus { outline: none; border-color: #38bdf8; }
        hr { border: 0; border-top: 1px solid #1e293b; margin: 18px 0; }
        button { width: 100%; margin-top: 20px; padding: 12px; background: #0284c7; color: #fff; border: 0; border-radius: 6px; font-weight: 600; font-size: 15px; cursor: pointer; }
        button:hover { background: #0369a1; }
        .alert { padding: 12px; border-radius: 6px; font-size: 13px; margin-bottom: 16px; line-height: 1.5; }
        .err { background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; }
        .ok { background: rgba(34, 197, 94, 0.15); border: 1px solid #22c55e; color: #86efac; }
        a.btn { display: block; text-align: center; text-decoration: none; margin-top: 14px; padding: 11px; background: #16a34a; color: #fff; border-radius: 6px; font-weight: 600; }
    </style>
</head>
<body>
<div class="box">
    <h1>NovaSektör v2 Kurulum</h1>
    <p class="sub">Veritabanı tablolarını ve yönetici hesabını otomatik oluşturun.</p>

    <?php if ($error !== ''): ?>
        <div class="alert err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert ok">
            Kurulum başarıyla tamamlandı! 25 tablo oluşturuldu ve <code>config/db_config.json</code> kaydedildi.
            <?php if (!$selfDeleted): ?>
                <br><br><strong>Uyarı:</strong> Sunucu izinleri nedeniyle <code>kurulum.php</code> otomatik silinemedi, lütfen FTP üzerinden manuel silin.
            <?php endif; ?>
        </div>
        <a href="index.php" class="btn">Oyuna Giriş Yap</a>
    <?php else: ?>
        <form method="post">
            <label>Veritabanı Sunucusu (Host)</label>
            <input type="text" name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost', ENT_QUOTES, 'UTF-8') ?>" required>

            <label>Veritabanı Adı</label>
            <input type="text" name="db_name" value="<?= htmlspecialchars($_POST['db_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>

            <label>Veritabanı Kullanıcı Adı</label>
            <input type="text" name="db_user" value="<?= htmlspecialchars($_POST['db_user'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>

            <label>Veritabanı Şifresi</label>
            <input type="password" name="db_pass">

            <hr>

            <label>Oyun / Site Adı</label>
            <input type="text" name="site_name" value="<?= htmlspecialchars($_POST['site_name'] ?? 'NovaSektör v2', ENT_QUOTES, 'UTF-8') ?>" required>

            <label>Yönetici Kullanıcı Adı</label>
            <input type="text" name="admin_user" value="<?= htmlspecialchars($_POST['admin_user'] ?? 'administrator', ENT_QUOTES, 'UTF-8') ?>" required>

            <label>Yönetici E-posta</label>
            <input type="email" name="admin_email" value="<?= htmlspecialchars($_POST['admin_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>

            <label>Yönetici Şifresi</label>
            <input type="password" name="admin_pass" required>

            <button type="submit">Kurulumu Başlat</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>