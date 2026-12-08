<?php
// core/SchemaManager.php - NovaSektör v2 Önbellekli Veritabanı Şema Yöneticisi

class SchemaManager {
    private PDO $pdo;
    private const SCHEMA_VERSION = 'v2.0.4';

    // =========================================================================
    // === [__construct] BAŞLANGICI: Veritabanı bağlantısını alır ===
    // =========================================================================
    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }
    // =========================================================================
    // === [__construct] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [ensureSchema] BAŞLANGICI: Oturum başına 1 kez şemayı doğrular ===
    // =========================================================================
    public function ensureSchema(bool $force = false): void {
        if (!$force && isset($_SESSION['ns_schema_ver']) && $_SESSION['ns_schema_ver'] === self::SCHEMA_VERSION) {
            return;
        }

        try {
            $this->createCoreTables();
            $this->syncPlanetColumns();
            $this->syncFleetMissionColumns();
            $this->cleanLegacyForeignKeys();
            $_SESSION['ns_schema_ver'] = self::SCHEMA_VERSION;
        } catch (Exception $e) {
            $this->logError('SchemaManager Hatası: ' . $e->getMessage());
        }
    }
    // =========================================================================
    // === [ensureSchema] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [createCoreTables] BAŞLANGICI: Temel oyun tablolarını oluşturur ===
    // =========================================================================
    private function createCoreTables(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `users` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `username` VARCHAR(50) NOT NULL UNIQUE,
                `email` VARCHAR(120) NOT NULL UNIQUE,
                `password` VARCHAR(255) NOT NULL,
                `role` VARCHAR(20) NOT NULL DEFAULT 'player',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `planets` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `planet_name` VARCHAR(60) NOT NULL DEFAULT 'Ana Koloni',
                `galaxy` INT NOT NULL DEFAULT 1,
                `system` INT NOT NULL DEFAULT 1,
                `position` INT NOT NULL DEFAULT 1,
                `metal` DOUBLE NOT NULL DEFAULT 500,
                `carbon` DOUBLE NOT NULL DEFAULT 500,
                `silicon` DOUBLE NOT NULL DEFAULT 250,
                `helium3` DOUBLE NOT NULL DEFAULT 100,
                `energy_max` INT NOT NULL DEFAULT 0,
                `energy_used` INT NOT NULL DEFAULT 0,
                `last_update` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX (`user_id`),
                UNIQUE KEY `uniq_coords` (`galaxy`, `system`, `position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `building_queue` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `planet_id` INT NOT NULL,
                `building_key` VARCHAR(50) NOT NULL,
                `target_level` INT NOT NULL DEFAULT 1,
                `end_time` BIGINT NOT NULL,
                INDEX (`planet_id`, `end_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `research_queue` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `research_key` VARCHAR(50) NOT NULL,
                `target_level` INT NOT NULL DEFAULT 1,
                `end_time` BIGINT NOT NULL,
                INDEX (`user_id`, `end_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `user_research` (
                `user_id` INT NOT NULL,
                `research_key` VARCHAR(50) NOT NULL,
                `level` INT NOT NULL DEFAULT 0,
                PRIMARY KEY (`user_id`, `research_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `shipyard_queue` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `planet_id` INT NOT NULL,
                `ship_key` VARCHAR(50) NOT NULL,
                `quantity` INT NOT NULL DEFAULT 1,
                `end_time` BIGINT NOT NULL,
                INDEX (`planet_id`, `end_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `planet_ships` (
                `planet_id` INT NOT NULL,
                `ship_key` VARCHAR(50) NOT NULL,
                `quantity` INT NOT NULL DEFAULT 0,
                PRIMARY KEY (`planet_id`, `ship_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `fleet_missions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `mission_type` VARCHAR(30) NOT NULL DEFAULT 'transport',
                `origin_planet_id` INT NOT NULL,
                `target_planet_id` INT NULL DEFAULT NULL,
                `target_galaxy` INT NOT NULL DEFAULT 1,
                `target_system` INT NOT NULL DEFAULT 1,
                `target_position` INT NOT NULL DEFAULT 1,
                `fleet_json` TEXT NOT NULL,
                `metal` DOUBLE NOT NULL DEFAULT 0,
                `carbon` DOUBLE NOT NULL DEFAULT 0,
                `silicon` DOUBLE NOT NULL DEFAULT 0,
                `helium3` DOUBLE NOT NULL DEFAULT 0,
                `arrival_time` BIGINT NOT NULL,
                `return_time` BIGINT NOT NULL DEFAULT 0,
                `status` VARCHAR(20) NOT NULL DEFAULT 'traveling',
                INDEX (`user_id`, `status`, `arrival_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `sender_id` INT NULL DEFAULT NULL,
                `recipient_id` INT NOT NULL,
                `subject` VARCHAR(160) NOT NULL,
                `body` TEXT NOT NULL,
                `type` VARCHAR(30) NOT NULL DEFAULT 'system',
                `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX (`recipient_id`, `is_read`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Admin Paneli Tabloları
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `game_config` (
                `config_key` VARCHAR(60) PRIMARY KEY,
                `config_value` VARCHAR(255) NOT NULL,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `game_overrides` (
                `category` VARCHAR(20) NOT NULL,
                `item_key` VARCHAR(50) NOT NULL,
                `data_json` TEXT NOT NULL,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`category`, `item_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Günlük Giriş Ödülü ve Günlük Görev Tabloları
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `user_daily_rewards` (
                `user_id` INT PRIMARY KEY,
                `streak_day` INT NOT NULL DEFAULT 1,
                `last_claim_date` DATE NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `user_daily_quests` (
                `user_id` INT NOT NULL,
                `quest_date` DATE NOT NULL,
                `quest_key` VARCHAR(40) NOT NULL,
                `progress` INT NOT NULL DEFAULT 0,
                `is_claimed` TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (`user_id`, `quest_date`, `quest_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }
    // =========================================================================
    // === [createCoreTables] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [syncPlanetColumns] BAŞLANGICI: Tüm bina sütunlarını gezegenlere ekler ===
    // =========================================================================
    private function syncPlanetColumns(): void {
        $requiredCols = [
            'metal_mine', 'carbon_mine', 'silicon_mine', 'helium_plant',
            'solar_plant', 'fusion_reactor',
            'metal_storage', 'carbon_storage', 'silicon_storage', 'helium_storage',
            'living_quarters', 'robot_factory', 'shipyard', 'research_lab', 'command_center',
            'sensor_phalanx', 'shield_dome', 'defense_turret'
        ];

        $existing = $this->pdo->query("SHOW COLUMNS FROM planets")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($requiredCols as $col) {
            if (!in_array($col, $existing, true)) {
                $this->pdo->exec("ALTER TABLE planets ADD COLUMN `{$col}` INT NOT NULL DEFAULT 0");
            }
        }
    }
    // =========================================================================
    // === [syncPlanetColumns] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [syncFleetMissionColumns] BAŞLANGICI: Filo sefer sütunlarını doğrular ===
    // =========================================================================
    private function syncFleetMissionColumns(): void {
        $existing = $this->pdo->query("SHOW COLUMNS FROM fleet_missions")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('helium3', $existing, true)) {
            $this->pdo->exec("ALTER TABLE fleet_missions ADD COLUMN `helium3` DOUBLE NOT NULL DEFAULT 0 AFTER `silicon`");
        }
        if (!in_array('return_time', $existing, true)) {
            $this->pdo->exec("ALTER TABLE fleet_missions ADD COLUMN `return_time` BIGINT NOT NULL DEFAULT 0 AFTER `arrival_time`");
        }
    }
    // =========================================================================
    // === [syncFleetMissionColumns] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [cleanLegacyForeignKeys] BAŞLANGICI: Eski FK kilitlerini temizler ===
    // =========================================================================
    private function cleanLegacyForeignKeys(): void {
        $fkRows = $this->pdo->query("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'fleet_missions'
              AND REFERENCED_TABLE_NAME IS NOT NULL
        ")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($fkRows as $fk) {
            $safe = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$fk);
            if ($safe !== '') {
                $this->pdo->exec("ALTER TABLE `fleet_missions` DROP FOREIGN KEY `{$safe}`");
            }
        }
    }
    // =========================================================================
    // === [cleanLegacyForeignKeys] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [logError] BAŞLANGICI: Şema hatalarını logs/system.log'a yazar ===
    // =========================================================================
    private function logError(string $msg): void {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/system.log', date('[Y-m-d H:i:s] ') . $msg . PHP_EOL, FILE_APPEND);
    }
    // =========================================================================
    // === [logError] BİTİŞİ ===
    // =========================================================================
}