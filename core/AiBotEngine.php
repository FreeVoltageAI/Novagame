<?php
// core/AiBotEngine.php - NovaSektör v2 Yapay Zekâ Bot Komutan Motoru

require_once __DIR__ . '/EconomyEngine.php';
require_once __DIR__ . '/BuildEngine.php';
require_once __DIR__ . '/TechShipEngine.php';
require_once __DIR__ . '/QueueEngine.php';
require_once __DIR__ . '/FleetCombatEngine.php';
require_once __DIR__ . '/QuestRewardEngine.php';

class AiBotEngine {
    private PDO $pdo;
    private EconomyEngine $economy;
    private BuildEngine $buildEngine;
    private TechShipEngine $techShip;
    private QueueEngine $queueEngine;
    private FleetCombatEngine $fleetEngine;
    private QuestRewardEngine $questEngine;

    public function __construct(PDO $pdo) {
        $this->pdo         = $pdo;
        $this->economy     = new EconomyEngine($pdo);
        $this->techShip    = new TechShipEngine($pdo);
        $this->buildEngine = new BuildEngine($pdo, $this->techShip);
        $this->queueEngine = new QueueEngine($pdo, $this->buildEngine, $this->techShip);
        $this->fleetEngine = new FleetCombatEngine($pdo, $this->economy, $this->techShip);
        $this->questEngine = new QuestRewardEngine($pdo);
    }

    // =========================================================================
    // === Bot yönetim tablosunu oluşturur ve eksik sütunları güvenle ekler ===
    // =========================================================================
    public function ensureBotSchema(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `ai_bots` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL UNIQUE,
                `personality` VARCHAR(20) NOT NULL DEFAULT 'balanced',
                `tick_interval` INT NOT NULL DEFAULT 180,
                `last_tick_at` BIGINT NOT NULL DEFAULT 0,
                `last_attack_at` BIGINT NOT NULL DEFAULT 0,
                `attack_cooldown` INT NOT NULL DEFAULT 3600,
                `attack_chance` TINYINT UNSIGNED NOT NULL DEFAULT 20,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `last_action` VARCHAR(255) NOT NULL DEFAULT 'Henüz hamle yapmadı',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX (`is_active`, `last_tick_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        try {
            $cols = $this->pdo->query("SHOW COLUMNS FROM `ai_bots`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('last_attack_at', $cols, true)) {
                $this->pdo->exec("ALTER TABLE `ai_bots` ADD COLUMN `last_attack_at` BIGINT NOT NULL DEFAULT 0 AFTER `last_tick_at`");
            }
            if (!in_array('attack_cooldown', $cols, true)) {
                $this->pdo->exec("ALTER TABLE `ai_bots` ADD COLUMN `attack_cooldown` INT NOT NULL DEFAULT 3600 AFTER `last_attack_at`");
            }
            if (!in_array('attack_chance', $cols, true)) {
                $this->pdo->exec("ALTER TABLE `ai_bots` ADD COLUMN `attack_chance` TINYINT UNSIGNED NOT NULL DEFAULT 20 AFTER `attack_cooldown`");
            }
        } catch (Throwable $e) {
            $this->logError("ensureBotSchema Alter Hatası: " . $e->getMessage());
        }
    }

    // =========================================================================
    // === Kullanıcı adı ve şifre ile yeni bot hesabı + başlangıç gezegeni açar ===
    // =========================================================================
    public function createBotAccount(
        string $username,
        string $password,
        string $personality = 'balanced',
        int $tickInterval = 180,
        string $planetName = ''
    ): array {
        $this->ensureBotSchema();

        $uName = trim($username);
        if (mb_strlen($uName) < 3 || mb_strlen($uName) > 30 || !preg_match('/^[a-zA-Z0-9_ğüşıöçĞÜŞİÖÇ-]+$/u', $uName)) {
            return ['ok' => false, 'msg' => 'Kullanıcı adı 3-30 karakter olmalı ve yalnızca harf, rakam, _ veya - içermelidir.'];
        }

        if (strlen($password) < 4) {
            return ['ok' => false, 'msg' => 'Şifre en az 4 karakter olmalıdır.'];
        }

        if (!in_array($personality, ['balanced', 'economist', 'raider'], true)) {
            $personality = 'balanced';
        }
        $interval = max(60, min(86400, $tickInterval));

        $defaultCooldown = match ($personality) {
            'raider'    => 2700,
            'economist' => 7200,
            default     => 3600,
        };
        $defaultChance = match ($personality) {
            'raider'    => 35,
            'economist' => 0,
            default     => 20,
        };

        try {
            $this->pdo->beginTransaction();

            $stmtCheck = $this->pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
            $stmtCheck->execute([$uName]);
            if ($stmtCheck->fetch()) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Bu kullanıcı adı zaten kayıtlı!'];
            }

            $coords = $this->findFreeCoordinates();
            if ($coords === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Galakside boş gezegen koordinatı bulunamadı!'];
            }

            $safeSlug = preg_replace('/[^a-z0-9]/', '', strtolower($uName)) ?: ('bot' . random_int(100, 999));
            $email    = $safeSlug . '_' . random_int(100, 999) . '@bot.novasektor.local';
            $hash     = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

            $this->pdo->prepare("
                INSERT INTO users (username, email, password, role)
                VALUES (?, ?, ?, 'bot')
            ")->execute([$uName, $email, $hash]);
            $newUserId = (int)$this->pdo->lastInsertId();

            $pName = trim($planetName) !== '' ? mb_substr(trim($planetName), 0, 50) : ($uName . ' Üssü');
            $this->pdo->prepare("
                INSERT INTO planets (user_id, planet_name, galaxy, system, position, metal, carbon, silicon, helium3)
                VALUES (?, ?, ?, ?, ?, 500, 500, 250, 100)
            ")->execute([$newUserId, $pName, $coords['galaxy'], $coords['system'], $coords['position']]);

            $this->pdo->prepare("
                INSERT INTO ai_bots (user_id, personality, tick_interval, last_tick_at, last_attack_at, attack_cooldown, attack_chance, is_active, last_action)
                VALUES (?, ?, ?, 0, 0, ?, ?, 1, 'Bot hesabı oluşturuldu')
            ")->execute([$newUserId, $personality, $interval, $defaultCooldown, $defaultChance]);

            $this->pdo->commit();
            return [
                'ok'  => true,
                'msg' => "Bot komutan '{$uName}' oluşturuldu ({$pName} [{$coords['galaxy']}:{$coords['system']}:{$coords['position']}])."
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("createBotAccount Hatası: " . $e->getMessage());
            return ['ok' => false, 'msg' => 'Bot oluşturulurken hata oluştu: ' . $e->getMessage()];
        }
    }

    // =========================================================================
    // === Galakside boş ('empty') gezegen koordinatı bulur ===
    // =========================================================================
    private function findFreeCoordinates(): ?array {
        for ($attempt = 0; $attempt < 80; $attempt++) {
            $g = random_int(1, 3);
            $s = random_int(1, 20);
            $p = random_int(1, 80);

            if ($this->getSectorTypeForBot($g, $s, $p) !== 'empty') {
                continue;
            }

            $stmt = $this->pdo->prepare("SELECT id FROM planets WHERE galaxy = ? AND system = ? AND position = ? LIMIT 1");
            $stmt->execute([$g, $s, $p]);
            if (!$stmt->fetch()) {
                return ['galaxy' => $g, 'system' => $s, 'position' => $p];
            }
        }
        return null;
    }

    // =========================================================================
    // === Cron için sırası gelen en eski 1 botu çalıştırır ===
    // =========================================================================
    public function runNextDueBot(): array {
        $this->ensureBotSchema();
        $now = time();

        $stmt = $this->pdo->prepare("
            SELECT b.*, u.username
            FROM ai_bots b
            INNER JOIN users u ON u.id = b.user_id
            WHERE b.is_active = 1 AND (? - b.last_tick_at) >= b.tick_interval
            ORDER BY b.last_tick_at ASC, b.id ASC
            LIMIT 1
        ");
        $stmt->execute([$now]);
        $bot = $stmt->fetch();

        if (!$bot) {
            return ['ok' => true, 'ran' => false, 'msg' => 'Sırası gelen aktif bot yok.'];
        }

        return $this->runBotTurn((int)$bot['user_id']);
    }

    // =========================================================================
    // === Tek bir botun karar turunu işletir ===
    // =========================================================================
    public function runBotTurn(int $botUserId): array {
        $this->ensureBotSchema();
        $now = time();

        $stmt = $this->pdo->prepare("
            SELECT b.*, u.username
            FROM ai_bots b
            INNER JOIN users u ON u.id = b.user_id
            WHERE b.user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$botUserId]);
        $bot = $stmt->fetch();

        if (!$bot) {
            return ['ok' => false, 'ran' => false, 'msg' => 'Bot kaydı bulunamadı.'];
        }

        $this->pdo->prepare("UPDATE ai_bots SET last_tick_at = ? WHERE user_id = ?")->execute([$now, $botUserId]);

        $personality = (string)$bot['personality'];
        $actions     = [];

        try {
            $this->fleetEngine->processArrivals($botUserId);
            $this->pruneBotMessages($botUserId, 25);

            $stmtP = $this->pdo->prepare("SELECT id FROM planets WHERE user_id = ? ORDER BY id ASC");
            $stmtP->execute([$botUserId]);
            $planetIds = array_map('intval', $stmtP->fetchAll(PDO::FETCH_COLUMN));

            if (empty($planetIds)) {
                $this->saveLastAction($botUserId, 'Aktif gezegeni yok');
                return ['ok' => false, 'ran' => true, 'msg' => 'Botun gezegeni yok.'];
            }

            $mainPlanetId = $planetIds[0];

            $dailyStatus = $this->questEngine->getDailyLoginStatus($botUserId);
            if (!$dailyStatus['claimed_today']) {
                $claimRes = $this->questEngine->claimDailyLoginReward($botUserId, $mainPlanetId);
                if (!empty($claimRes['ok'])) {
                    $actions[] = 'Günlük giriş ödülü alındı';
                }
            }

            foreach ($planetIds as $pid) {
                $this->queueEngine->processAll($botUserId, $pid);
                $planet = $this->economy->syncPlanetResources($pid);
                if (!$planet) {
                    continue;
                }

                $buildAct = $this->decideBuilding($botUserId, $planet, $personality);
                if ($buildAct !== null) {
                    $actions[] = $buildAct;
                }

                $shipAct = $this->decideShipyard($botUserId, $planet, $personality);
                if ($shipAct !== null) {
                    $actions[] = $shipAct;
                }

                $fleetAct = $this->decideFleetMission($botUserId, $planet, $bot);
                if ($fleetAct !== null) {
                    $actions[] = $fleetAct;
                }
            }

            $mainPlanet = $this->economy->syncPlanetResources($mainPlanetId);
            if ($mainPlanet) {
                $resAct = $this->decideResearch($botUserId, $mainPlanet, $personality);
                if ($resAct !== null) {
                    $actions[] = $resAct;
                }
            }

            $quests = $this->questEngine->getUserDailyQuests($botUserId);
            foreach ($quests as $qKey => $qInfo) {
                if (!empty($qInfo['is_done']) && empty($qInfo['is_claimed'])) {
                    $qClaim = $this->questEngine->claimQuestReward($botUserId, $mainPlanetId, $qKey);
                    if (!empty($qClaim['ok'])) {
                        $actions[] = "Görev ödülü alındı ({$qKey})";
                    }
                }
            }

            $summary = !empty($actions)
                ? implode(' | ', array_slice($actions, 0, 3))
                : 'Kaynak biriktiriyor / Kuyruk bekleniyor';

            $this->saveLastAction($botUserId, $summary);

            return [
                'ok'       => true,
                'ran'      => true,
                'username' => $bot['username'],
                'summary'  => $summary,
            ];
        } catch (Throwable $e) {
            $this->logError("runBotTurn (#{$botUserId}) Hatası: " . $e->getMessage());
            $this->saveLastAction($botUserId, 'Hata: ' . mb_substr($e->getMessage(), 0, 120));
            return ['ok' => false, 'ran' => true, 'msg' => $e->getMessage()];
        }
    }

    // =========================================================================
    // === Botun messages tablosunda biriken eski raporlarını sınırlar ===
    // =========================================================================
    private function pruneBotMessages(int $botUserId, int $keepLatest = 25): void {
        $keepLatest = max(5, $keepLatest);
        $stmt = $this->pdo->prepare("
            SELECT id FROM messages
            WHERE recipient_id = ?
            ORDER BY id DESC
            LIMIT 1 OFFSET ?
        ");
        $stmt->bindValue(1, $botUserId, PDO::PARAM_INT);
        $stmt->bindValue(2, $keepLatest, PDO::PARAM_INT);
        $stmt->execute();
        $cutoffId = $stmt->fetchColumn();

        if ($cutoffId !== false) {
            $this->pdo->prepare("DELETE FROM messages WHERE recipient_id = ? AND id <= ?")
                ->execute([$botUserId, (int)$cutoffId]);
        }
    }

    // =========================================================================
    // === Bina inşaatı kararı ===
    // =========================================================================
    private function decideBuilding(int $userId, array $planet, string $personality): ?string {
        $pid      = (int)$planet['id'];
        $maxQueue = $this->techShip->getQueueCapacity($userId);

        $stmtQ = $this->pdo->prepare("SELECT COUNT(*) FROM building_queue WHERE planet_id = ?");
        $stmtQ->execute([$pid]);
        if ((int)$stmtQ->fetchColumn() >= $maxQueue) {
            return null;
        }

        $energy = $this->economy->getEnergyStatus($planet);
        $pop    = $this->economy->getPopulationStatus($planet);
        $caps   = $this->economy->getStorageCapacities($planet);

        if ($energy['net_energy'] < 0) {
            $res = $this->buildEngine->startConstruction($pid, $userId, 'solar_plant');
            if ($res['ok']) return 'Güneş Paneli kuruldu';
        }

        if (!empty($pop['is_shortage'])) {
            $res = $this->buildEngine->startConstruction($pid, $userId, 'living_quarters');
            if ($res['ok']) return 'Yaşam Alanı geliştirildi';
        }

        $storageMap = [
            'metal'   => 'metal_storage',
            'carbon'  => 'carbon_storage',
            'silicon' => 'silicon_storage',
            'helium3' => 'helium_storage',
        ];
        foreach ($storageMap as $resKey => $bKey) {
            $cap = max(1, (int)($caps[$resKey] ?? 10000));
            $cur = (float)($planet[$resKey] ?? 0);
            if ($cur >= ($cap * 0.85)) {
                $res = $this->buildEngine->startConstruction($pid, $userId, $bKey);
                if ($res['ok']) return "Depo büyütüldü ({$bKey})";
            }
        }

        $priorityList = match ($personality) {
            'economist' => [
                'metal_mine', 'carbon_mine', 'silicon_mine', 'helium_plant',
                'robot_factory', 'research_lab', 'shipyard', 'living_quarters', 'command_center'
            ],
            'raider' => [
                'metal_mine', 'carbon_mine', 'shipyard', 'silicon_mine',
                'robot_factory', 'research_lab', 'helium_plant', 'defense_turret', 'shield_dome'
            ],
            default => [
                'metal_mine', 'carbon_mine', 'silicon_mine', 'robot_factory',
                'shipyard', 'research_lab', 'helium_plant', 'defense_turret', 'living_quarters'
            ],
        };

        usort($priorityList, static function (string $a, string $b) use ($planet): int {
            return ((int)($planet[$a] ?? 0)) <=> ((int)($planet[$b] ?? 0));
        });

        foreach ($priorityList as $bKey) {
            $res = $this->buildEngine->startConstruction($pid, $userId, $bKey);
            if (!empty($res['ok'])) {
                return "Bina başlatıldı ({$bKey})";
            }
        }

        return null;
    }

    // =========================================================================
    // === Araştırma kararı ===
    // =========================================================================
    private function decideResearch(int $userId, array $planet, string $personality): ?string {
        $labLv = (int)($planet['research_lab'] ?? 0);
        if ($labLv <= 0) {
            return null;
        }

        $maxQueue = $this->techShip->getQueueCapacity($userId);
        $stmtQ    = $this->pdo->prepare("SELECT COUNT(*) FROM research_queue WHERE user_id = ?");
        $stmtQ->execute([$userId]);
        if ((int)$stmtQ->fetchColumn() >= $maxQueue) {
            return null;
        }

        $techs = $this->techShip->getUserResearches($userId);

        $techPool = match ($personality) {
            'economist' => ['mining_tech', 'energy_tech', 'logistics_tech', 'fuel_tech', 'automation_tech', 'computer_tech', 'nanotech', 'astrophysics'],
            'raider'    => ['laser_tech', 'armor_tech', 'shield_tech', 'impulse_drive', 'computer_tech', 'plasma_tech', 'energy_tech'],
            default     => ['energy_tech', 'mining_tech', 'laser_tech', 'shield_tech', 'impulse_drive', 'computer_tech', 'armor_tech', 'astrophysics'],
        };

        usort($techPool, static function (string $a, string $b) use ($techs): int {
            return ((int)($techs[$a] ?? 0)) <=> ((int)($techs[$b] ?? 0));
        });

        foreach ($techPool as $rKey) {
            $res = $this->techShip->startResearch($userId, (int)$planet['id'], $rKey);
            if (!empty($res['ok'])) {
                return "Araştırma başlatıldı ({$rKey})";
            }
        }

        return null;
    }

    // =========================================================================
    // === Tersane gemi üretim kararı ===
    // =========================================================================
    private function decideShipyard(int $userId, array $planet, string $personality): ?string {
        $shipyardLv = (int)($planet['shipyard'] ?? 0);
        if ($shipyardLv <= 0) {
            return null;
        }

        $pid      = (int)$planet['id'];
        $maxQueue = $this->techShip->getQueueCapacity($userId);
        $stmtQ    = $this->pdo->prepare("SELECT COUNT(*) FROM shipyard_queue WHERE planet_id = ?");
        $stmtQ->execute([$pid]);
        if ((int)$stmtQ->fetchColumn() >= $maxQueue) {
            return null;
        }

        $maxColonies = $this->getMaxColoniesForUser($userId, $personality);
        $stmtC = $this->pdo->prepare("SELECT COUNT(*) FROM planets WHERE user_id = ?");
        $stmtC->execute([$userId]);
        $colonyCount = (int)$stmtC->fetchColumn();

        $shipPlan = match ($personality) {
            'economist' => [
                ['key' => 'mining_vessel', 'qty' => 1],
                ['key' => 'small_cargo',   'qty' => 2],
                ['key' => 'light_fighter', 'qty' => 2],
            ],
            'raider' => [
                ['key' => 'cruiser',       'qty' => 1],
                ['key' => 'interceptor',   'qty' => 2],
                ['key' => 'heavy_fighter', 'qty' => 2],
                ['key' => 'light_fighter', 'qty' => 3],
            ],
            default => [
                ['key' => 'heavy_fighter', 'qty' => 1],
                ['key' => 'mining_vessel', 'qty' => 1],
                ['key' => 'small_cargo',   'qty' => 1],
                ['key' => 'light_fighter', 'qty' => 2],
            ],
        };

        if ($colonyCount < $maxColonies && in_array($personality, ['economist', 'balanced'], true)) {
            array_unshift($shipPlan, ['key' => 'colony_ship', 'qty' => 1]);
        }

        foreach ($shipPlan as $plan) {
            $res = $this->techShip->buildShips($pid, $userId, $plan['key'], $plan['qty']);
            if (!empty($res['ok'])) {
                return "Tersane: {$plan['qty']}x {$plan['key']}";
            }
        }

        return null;
    }

    // =========================================================================
    // === Filo seferi kararı (Koloni, Saldırı, Madencilik, Korsan) ===
    // =========================================================================
    private function decideFleetMission(int $userId, array $planet, array &$botRow): ?string {
        $personality = (string)($botRow['personality'] ?? 'balanced');
        $pid         = (int)$planet['id'];
        $helium3     = (float)($planet['helium3'] ?? 0);
        if ($helium3 < 40) {
            return null;
        }

        $mults     = $this->techShip->getCombatMultipliers($userId);
        $maxFleets = (int)($mults['max_fleets'] ?? 2);

        $stmtAct = $this->pdo->prepare("SELECT COUNT(*) FROM fleet_missions WHERE user_id = ? AND status = 'traveling'");
        $stmtAct->execute([$userId]);
        if ((int)$stmtAct->fetchColumn() >= $maxFleets) {
            return null;
        }

        $stmtShips = $this->pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0");
        $stmtShips->execute([$pid]);
        $owned = [];
        foreach ($stmtShips->fetchAll() as $r) {
            $owned[(string)$r['ship_key']] = (int)$r['quantity'];
        }

        if (empty($owned)) {
            return null;
        }

        $g = (int)$planet['galaxy'];
        $s = (int)$planet['system'];

        $colonyAct = $this->decideColonization($userId, $pid, $g, $s, $owned, $personality);
        if ($colonyAct !== null) {
            return $colonyAct;
        }

        $miners = [];
        if (($owned['mining_vessel'] ?? 0) >= 1) {
            $miners['mining_vessel'] = min(3, $owned['mining_vessel']);
        }
        if (($owned['heavy_miner'] ?? 0) >= 1) {
            $miners['heavy_miner'] = min(2, $owned['heavy_miner']);
        }

        if (!empty($miners) && $personality !== 'raider') {
            $targetPos = $this->findSystemObjectPosition($g, $s, 'asteroid');
            if ($targetPos !== null) {
                $res = $this->fleetEngine->dispatchFleet(
                    $userId,
                    $pid,
                    'mining',
                    ['galaxy' => $g, 'system' => $s, 'position' => $targetPos],
                    $miners
                );
                if (!empty($res['ok'])) {
                    return "Asteroit madenciliği seferi [{$g}:{$s}:{$targetPos}]";
                }
            }
        }

        $attackAct = $this->decidePlayerAttack($userId, $pid, $g, $s, $owned, $botRow);
        if ($attackAct !== null) {
            return $attackAct;
        }

        $combatFleet = [];
        $combatCount = 0;
        foreach (['light_fighter', 'heavy_fighter', 'interceptor', 'cruiser', 'battleship'] as $cKey) {
            $q = (int)($owned[$cKey] ?? 0);
            if ($q > 0) {
                $combatFleet[$cKey] = $q;
                $combatCount += $q;
            }
        }

        $minCombatRequired = ($personality === 'raider') ? 4 : 6;
        if ($combatCount >= $minCombatRequired) {
            $piratePos = $this->findSystemObjectPosition($g, $s, 'pirate');
            if ($piratePos !== null) {
                $res = $this->fleetEngine->dispatchFleet(
                    $userId,
                    $pid,
                    'pirate',
                    ['galaxy' => $g, 'system' => $s, 'position' => $piratePos, 'pirate_lv' => 1],
                    $combatFleet
                );
                if (!empty($res['ok'])) {
                    return "Korsan baskını seferi [{$g}:{$s}:{$piratePos}]";
                }
            }
        }

        return null;
    }

    // =========================================================================
    // === Yeni gezegen kolonileştirme seferi ===
    // =========================================================================
    private function decideColonization(int $userId, int $fromPlanetId, int $g, int $s, array $owned, string $personality): ?string {
        if (($owned['colony_ship'] ?? 0) < 1) {
            return null;
        }

        $maxColonies = $this->getMaxColoniesForUser($userId, $personality);
        $stmtC = $this->pdo->prepare("SELECT COUNT(*) FROM planets WHERE user_id = ?");
        $stmtC->execute([$userId]);
        if ((int)$stmtC->fetchColumn() >= $maxColonies) {
            return null;
        }

        $targetPos = $this->findSystemObjectPosition($g, $s, 'empty');
        $targetG   = $g;
        $targetS   = $s;

        if ($targetPos === null) {
            $freeCoords = $this->findFreeCoordinates();
            if ($freeCoords === null) {
                return null;
            }
            $targetG   = $freeCoords['galaxy'];
            $targetS   = $freeCoords['system'];
            $targetPos = $freeCoords['position'];
        }

        $fleet = ['colony_ship' => 1];
        if (($owned['small_cargo'] ?? 0) >= 1) {
            $fleet['small_cargo'] = min(2, (int)$owned['small_cargo']);
        }
        if (($owned['light_fighter'] ?? 0) >= 1) {
            $fleet['light_fighter'] = min(2, (int)$owned['light_fighter']);
        }

        $res = $this->fleetEngine->dispatchFleet(
            $userId,
            $fromPlanetId,
            'colonize',
            ['galaxy' => $targetG, 'system' => $targetS, 'position' => $targetPos],
            $fleet
        );

        if (!empty($res['ok'])) {
            return "Koloni seferi [{$targetG}:{$targetS}:{$targetPos}]";
        }

        return null;
    }

    // =========================================================================
    // === Rakip/oyuncu gezegenine saldırı seferi (Bekleme süresi + Olasılık) ===
    // =========================================================================
    private function decidePlayerAttack(int $userId, int $fromPlanetId, int $g, int $s, array $owned, array &$botRow): ?string {
        $personality = (string)($botRow['personality'] ?? 'balanced');
        if ($personality === 'economist') {
            return null;
        }

        $now          = time();
        $lastAttackAt = (int)($botRow['last_attack_at'] ?? 0);
        $cooldown     = max(300, (int)($botRow['attack_cooldown'] ?? ($personality === 'raider' ? 2700 : 3600)));
        $chance       = max(0, min(100, (int)($botRow['attack_chance'] ?? ($personality === 'raider' ? 35 : 20))));

        // site_settings üzerinde global ayar varsa onu da dikkate al
        try {
            $stmtCfg = $this->pdo->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('bot_attack_cooldown', 'bot_attack_chance')");
            foreach ($stmtCfg->fetchAll() as $cfgRow) {
                if ($cfgRow['setting_key'] === 'bot_attack_cooldown' && (int)$cfgRow['setting_value'] >= 300) {
                    $cooldown = (int)$cfgRow['setting_value'];
                } elseif ($cfgRow['setting_key'] === 'bot_attack_chance') {
                    $chance = max(0, min(100, (int)$cfgRow['setting_value']));
                }
            }
        } catch (Throwable $e) {}

        // Bekleme süresi dolmadan yeni PvP saldırısı başlatma
        if (($now - $lastAttackAt) < $cooldown) {
            return null;
        }

        // Olasılık kontrolü (her turda otomatik saldırmasını engeller)
        if ($chance <= 0 || random_int(1, 100) > $chance) {
            return null;
        }

        $catalog     = $this->techShip->getShipCatalog();
        $attackFleet = [];
        $totalPower  = 0;

        foreach ($owned as $shipKey => $qty) {
            if ($qty <= 0 || !isset($catalog[$shipKey])) {
                continue;
            }
            $spec = $catalog[$shipKey];
            $role = (string)($spec['role'] ?? '');
            $att  = (float)($spec['att'] ?? 0);

            if ($role === 'combat' || $att > 0) {
                $attackFleet[$shipKey] = (int)$qty;
                $totalPower += (int)$qty * max(1, (int)round($att / 50));
            }
        }

        if (empty($attackFleet)) {
            return null;
        }

        $minPowerRequired = ($personality === 'raider') ? 10 : 16;
        if ($totalPower < $minPowerRequired) {
            return null;
        }

        if (($owned['small_cargo'] ?? 0) >= 1) {
            $attackFleet['small_cargo'] = min(3, (int)$owned['small_cargo']);
        }

        $stmtTarget = $this->pdo->prepare("
            SELECT p.id, p.galaxy, p.system, p.position, u.username
            FROM planets p
            INNER JOIN users u ON u.id = p.user_id
            WHERE p.id != ?
              AND p.user_id != ?
              AND u.role != 'admin'
            ORDER BY (CASE WHEN p.galaxy = ? AND p.system = ? THEN 0 ELSE 1 END), RAND()
            LIMIT 1
        ");
        $stmtTarget->execute([$fromPlanetId, $userId, $g, $s]);
        $target = $stmtTarget->fetch();

        if (!$target) {
            return null;
        }

        $res = $this->fleetEngine->dispatchFleet(
            $userId,
            $fromPlanetId,
            'attack',
            [
                'galaxy'   => (int)$target['galaxy'],
                'system'   => (int)$target['system'],
                'position' => (int)$target['position'],
            ],
            $attackFleet
        );

        if (!empty($res['ok'])) {
            $botRow['last_attack_at'] = $now;
            $this->pdo->prepare("UPDATE ai_bots SET last_attack_at = ? WHERE user_id = ?")
                ->execute([$now, $userId]);

            return "Saldırı seferi -> {$target['username']} [{$target['galaxy']}:{$target['system']}:{$target['position']}]";
        }

        return null;
    }

    private function getMaxColoniesForUser(int $userId, string $personality): int {
        $techs = $this->techShip->getUserResearches($userId);
        $engineCap = 1 + (int)floor(((int)($techs['astrophysics'] ?? 0)) / 2) + 1;
        $botCap = ($personality === 'economist') ? 5 : 4;
        return min($engineCap, $botCap);
    }

    private function getSectorTypeForBot(int $g, int $s, int $p): string {
        $idx = max(0, min(79, $p - 1));
        $x   = ($idx % 10) + 1;
        $y   = intdiv($idx, 10) + 1;

        $sysSeed    = ($g * 997) + ($s * 61);
        $hasAnomaly = ($sysSeed % 4 === 1);
        $anomalyX   = 3 + ($sysSeed % 6);
        $anomalyY   = 2 + (($sysSeed >> 2) % 6);

        if ($hasAnomaly && $x === $anomalyX && $y === $anomalyY) {
            return 'unexplored';
        }

        $seed = abs(crc32("g{$g}_s{$s}_x{$x}_y{$y}"));
        $roll = $seed % 100;

        if ($roll < 64) {
            return 'void';
        }
        if ($roll < 74) {
            return 'asteroid';
        }
        if ($roll < 81) {
            return 'pirate';
        }
        return 'empty';
    }

    private function findSystemObjectPosition(int $g, int $s, string $wantedType): ?int {
        for ($p = 1; $p <= 80; $p++) {
            if ($this->getSectorTypeForBot($g, $s, $p) !== $wantedType) {
                continue;
            }

            $stmt = $this->pdo->prepare("SELECT id FROM planets WHERE galaxy = ? AND system = ? AND position = ? LIMIT 1");
            $stmt->execute([$g, $s, $p]);
            if (!$stmt->fetch()) {
                return $p;
            }
        }
        return null;
    }

    // =========================================================================
    // === Yönetim paneli için bot listesini ve gezegen koordinatlarını getirir ===
    // =========================================================================
    public function getAllBots(): array {
        $this->ensureBotSchema();
        $stmt = $this->pdo->query("
            SELECT b.*, u.username, u.created_at AS user_created_at,
                   (SELECT COUNT(*) FROM planets p WHERE p.user_id = b.user_id) AS planet_count,
                   (SELECT GROUP_CONCAT(
                        CONCAT('[', p.galaxy, ':', p.system, ':', p.position, '] ', p.planet_name)
                        ORDER BY p.id ASC SEPARATOR ', '
                    )
                    FROM planets p WHERE p.user_id = b.user_id) AS planet_coords
            FROM ai_bots b
            INNER JOIN users u ON u.id = b.user_id
            ORDER BY b.id DESC
        ");
        return $stmt->fetchAll();
    }

    public function toggleBot(int $botUserId): void {
        $this->ensureBotSchema();
        $this->pdo->prepare("UPDATE ai_bots SET is_active = 1 - is_active WHERE user_id = ?")->execute([$botUserId]);
    }

    public function deleteBot(int $botUserId): void {
        $this->ensureBotSchema();
        try {
            $this->pdo->beginTransaction();

            $stmtP = $this->pdo->prepare("SELECT id FROM planets WHERE user_id = ?");
            $stmtP->execute([$botUserId]);
            $pids = array_map('intval', $stmtP->fetchAll(PDO::FETCH_COLUMN));

            foreach ($pids as $pid) {
                $this->pdo->prepare("DELETE FROM building_queue WHERE planet_id = ?")->execute([$pid]);
                $this->pdo->prepare("DELETE FROM shipyard_queue WHERE planet_id = ?")->execute([$pid]);
                $this->pdo->prepare("DELETE FROM planet_ships WHERE planet_id = ?")->execute([$pid]);
            }

            $this->pdo->prepare("DELETE FROM planets WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM research_queue WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM user_research WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM fleet_missions WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM messages WHERE recipient_id = ? OR sender_id = ?")->execute([$botUserId, $botUserId]);
            $this->pdo->prepare("DELETE FROM user_daily_rewards WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM user_daily_quests WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM ai_bots WHERE user_id = ?")->execute([$botUserId]);
            $this->pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'bot'")->execute([$botUserId]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("deleteBot Hatası: " . $e->getMessage());
        }
    }

    private function saveLastAction(int $userId, string $text): void {
        $this->pdo->prepare("UPDATE ai_bots SET last_action = ? WHERE user_id = ?")
            ->execute([mb_substr($text, 0, 250), $userId]);
    }

    private function logError(string $msg): void {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $logFile = $dir . '/system.log';
        if (file_exists($logFile) && @filesize($logFile) > 1048576) {
            @file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Log 1 MB sınırını aştığı için sıfırlandı." . PHP_EOL);
        }
        @file_put_contents($logFile, date('[Y-m-d H:i:s] ') . $msg . PHP_EOL, FILE_APPEND);
    }
}