<?php

// core/FleetCombatEngine.php - NovaSektör v2 Gerçek Zamanlı Filo, Keşif ve Tur Bazlı Savaş Motoru

require_once __DIR__ . '/EconomyEngine.php';
require_once __DIR__ . '/TechShipEngine.php';

class FleetCombatEngine {
    private PDO $pdo;
    private EconomyEngine $economy;
    private TechShipEngine $techShip;

    public function __construct(PDO $pdo, ?EconomyEngine $economy = null, ?TechShipEngine $techShip = null) {
        $this->pdo = $pdo;
        $this->economy = $economy ?? new EconomyEngine($pdo);
        $this->techShip = $techShip ?? new TechShipEngine($pdo);
    }

    private function formatSectorCoord(int $g, int $s, int $p): string {
        $idx = max(0, min(79, $p - 1));
        $gx = ($idx % 10) + 1;
        $gy = intdiv($idx, 10) + 1;
        return "[{$g}:{$s}] (Kare {$gx}:{$gy})";
    }

    private function resolveCommanderName(int $userId): string {
        if ($userId <= 0) {
            return 'Bilinmeyen Komutan';
        }

        try {
            $cols = $this->pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
            foreach (['username', 'user_name', 'name', 'commander_name', 'nick', 'email'] as $col) {
                if (in_array($col, $cols, true)) {
                    $stmt = $this->pdo->prepare("SELECT `{$col}` FROM users WHERE id = ? LIMIT 1");
                    $stmt->execute([$userId]);
                    $val = trim((string)$stmt->fetchColumn());
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
        } catch (Exception $e) {
            $this->logError("resolveCommanderName Hatası: " . $e->getMessage());
        }

        return 'Komutan #' . $userId;
    }

    private function getUnitLabel(string $key, array $shipCatalog): string {
        if (isset($shipCatalog[$key]['name'])) {
            return (string)$shipCatalog[$key]['name'];
        }

        return match ($key) {
            'defense_turret' => 'Savunma Bataryası',
            'shield_dome'    => 'Kalkan Kubbesi',
            default          => $key,
        };
    }

    private function formatUnitSummary(array $unitsMap, array $shipCatalog, string $emptyText = 'Yok'): string {
        $parts = [];
        foreach ($unitsMap as $key => $qty) {
            $q = max(0, (int)$qty);
            if ($q > 0) {
                $parts[] = "{$q}x " . $this->getUnitLabel((string)$key, $shipCatalog);
            }
        }
        return !empty($parts) ? implode(', ', $parts) : $emptyText;
    }

    private function recordAttackLog(array $data): void {
        $attUnitsSummary  = (string)($data['attacker_units_summary'] ?? 'Yok');
        $defUnitsSummary  = (string)($data['defender_units_summary'] ?? 'Yok');
        $attLossesSummary = (string)($data['attacker_losses_summary'] ?? 'Kayıp Yok');
        $defLossesSummary = (string)($data['defender_losses_summary'] ?? 'Kayıp Yok');

        $line = sprintf(
            "[%s] PVP | Saldiran: %s (ID:%d, %s %s) -> Savunan: %s (ID:%d, %s %s) | Sonuc: %s | Saldiran Birimler: [%s] | Savunan Birimler: [%s] | Saldiran Kayip: [%s] | Savunan Kayip: [%s] | Yagma: M:%s C:%s S:%s",
            date('Y-m-d H:i:s'),
            $data['attacker_name'],
            (int)$data['attacker_user_id'],
            $data['origin_planet'],
            $data['origin_coord'],
            $data['defender_name'],
            (int)$data['defender_user_id'],
            $data['target_planet'],
            $data['target_coord'],
            $data['outcome'],
            $attUnitsSummary,
            $defUnitsSummary,
            $attLossesSummary,
            $defLossesSummary,
            number_format((float)$data['loot_metal']),
            number_format((float)$data['loot_carbon']),
            number_format((float)$data['loot_silicon'])
        );

        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/attacks.log', $line . PHP_EOL, FILE_APPEND);

        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS combat_logs (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    attacker_user_id INT NOT NULL,
                    attacker_name VARCHAR(100) NOT NULL,
                    defender_user_id INT NOT NULL,
                    defender_name VARCHAR(100) NOT NULL,
                    origin_planet_id INT NOT NULL,
                    origin_planet_name VARCHAR(100) NOT NULL,
                    origin_coord VARCHAR(50) NOT NULL,
                    target_planet_id INT NOT NULL,
                    target_planet_name VARCHAR(100) NOT NULL,
                    target_coord VARCHAR(50) NOT NULL,
                    outcome VARCHAR(50) NOT NULL,
                    attacker_units_summary TEXT NULL,
                    defender_units_summary TEXT NULL,
                    attacker_losses_summary TEXT NULL,
                    defender_losses_summary TEXT NULL,
                    attacker_units_json LONGTEXT NULL,
                    defender_units_json LONGTEXT NULL,
                    attacker_losses_json LONGTEXT NULL,
                    defender_losses_json LONGTEXT NULL,
                    loot_metal BIGINT NOT NULL DEFAULT 0,
                    loot_carbon BIGINT NOT NULL DEFAULT 0,
                    loot_silicon BIGINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_attacker (attacker_user_id),
                    INDEX idx_defender (defender_user_id),
                    INDEX idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $extraCols = [
                'attacker_units_summary'  => 'TEXT NULL',
                'defender_units_summary'  => 'TEXT NULL',
                'attacker_losses_summary' => 'TEXT NULL',
                'defender_losses_summary' => 'TEXT NULL',
                'attacker_units_json'     => 'LONGTEXT NULL',
                'defender_units_json'     => 'LONGTEXT NULL',
                'attacker_losses_json'    => 'LONGTEXT NULL',
                'defender_losses_json'    => 'LONGTEXT NULL',
            ];
            $existingCols = $this->pdo->query("SHOW COLUMNS FROM combat_logs")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($extraCols as $colName => $colDef) {
                if (!in_array($colName, $existingCols, true)) {
                    $this->pdo->exec("ALTER TABLE combat_logs ADD COLUMN `{$colName}` {$colDef}");
                }
            }

            $stmt = $this->pdo->prepare("
                INSERT INTO combat_logs (
                    attacker_user_id, attacker_name, defender_user_id, defender_name,
                    origin_planet_id, origin_planet_name, origin_coord,
                    target_planet_id, target_planet_name, target_coord,
                    outcome,
                    attacker_units_summary, defender_units_summary,
                    attacker_losses_summary, defender_losses_summary,
                    attacker_units_json, defender_units_json,
                    attacker_losses_json, defender_losses_json,
                    loot_metal, loot_carbon, loot_silicon
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                (int)$data['attacker_user_id'],
                (string)$data['attacker_name'],
                (int)$data['defender_user_id'],
                (string)$data['defender_name'],
                (int)$data['origin_planet_id'],
                (string)$data['origin_planet'],
                (string)$data['origin_coord'],
                (int)$data['target_planet_id'],
                (string)$data['target_planet'],
                (string)$data['target_coord'],
                (string)$data['outcome'],
                $attUnitsSummary,
                $defUnitsSummary,
                $attLossesSummary,
                $defLossesSummary,
                json_encode($data['attacker_units'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($data['defender_units'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($data['attacker_losses'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($data['defender_losses'] ?? [], JSON_UNESCAPED_UNICODE),
                (int)$data['loot_metal'],
                (int)$data['loot_carbon'],
                (int)$data['loot_silicon'],
            ]);
        } catch (Exception $e) {
            $this->logError("recordAttackLog DB Hatası: " . $e->getMessage());
        }
    }

    private function extractFleetAndMeta(string $fleetJson): array {
        $raw = json_decode($fleetJson, true) ?: [];
        $meta = [];

        if (isset($raw['_meta']) && is_array($raw['_meta'])) {
            $meta = $raw['_meta'];
            unset($raw['_meta']);
        }

        $ships = [];
        foreach ($raw as $k => $v) {
            if (!is_array($v) && (int)$v > 0) {
                $ships[$k] = (int)$v;
            }
        }

        return ['ships' => $ships, 'meta' => $meta];
    }

    private function getSectorObjectType(int $g, int $s, int $p, ?int $targetPlanetId): string {
        if ($targetPlanetId !== null) {
            return 'planet';
        }

        $idx = max(0, min(79, $p - 1));
        $x = ($idx % 10) + 1;
        $y = intdiv($idx, 10) + 1;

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

    private function validateMissionRequirements(
        string $missionType,
        array $cleanFleet,
        array $catalog,
        ?int $targetPlanetId,
        int $originPlanetId,
        int $tg,
        int $ts,
        int $tp
    ): ?string {
        $hasColonyShip = ($cleanFleet['colony_ship'] ?? 0) >= 1;
        $hasProbe      = ($cleanFleet['espionage_probe'] ?? 0) >= 1;

        $hasMiner  = false;
        $hasCombat = false;

        foreach ($cleanFleet as $sKey => $qty) {
            if ($qty <= 0 || !isset($catalog[$sKey])) {
                continue;
            }
            $spec = $catalog[$sKey];
            $role = (string)($spec['role'] ?? '');
            $att  = (float)($spec['att'] ?? 0);

            if ($role === 'mining') {
                $hasMiner = true;
            }
            if ($role === 'combat' || $att > 0) {
                $hasCombat = true;
            }
        }

        $sectorType = $this->getSectorObjectType($tg, $ts, $tp, $targetPlanetId);

        return match ($missionType) {
            'colonize' => !$hasColonyShip
                ? 'Koloni kurmak için filoda en az 1 adet Koloni Gemisi bulunmalı!'
                : ($targetPlanetId !== null || $sectorType !== 'empty'
                    ? 'Koloni yalnızca boş/keşfedilmemiş gezegen koordinatlarına kurulabilir!'
                    : null),

            'mining' => !$hasMiner
                ? 'Madencilik görevi için filoda en az 1 adet Maden veya Sondaj Gemisi bulunmalı!'
                : ($sectorType !== 'asteroid'
                    ? 'Bu koordinatta Maden Kuşağı bulunmuyor; madenci gemisi yalnızca asteroit karelerine gönderilebilir!'
                    : null),

            'transport' => $targetPlanetId === null
                ? 'Kargo taşıma görevi için hedef koordinatta kayıtlı bir gezegen/koloni bulunmalı!'
                : null,

            'deploy' => $targetPlanetId === null
                ? 'Konuşlandırma görevi için hedef koordinatta bir koloni bulunmalı!'
                : ((int)$targetPlanetId === $originPlanetId
                    ? 'Gemi konuşlandırma çıkış gezegeninin dışındaki bir koloninize yapılmalıdır!'
                    : null),

            'espionage' => !$hasProbe
                ? 'Casusluk görevi için filoda en az 1 adet Casus Sondası bulunmalı!'
                : ($targetPlanetId === null
                    ? 'Casusluk görevi için hedef koordinatta kayıtlı bir koloni bulunmalı!'
                    : null),

            'attack' => !$hasCombat
                ? 'Saldırı görevi için filoda saldırı gücü olan en az 1 savaş gemisi bulunmalı!'
                : ($targetPlanetId === null
                    ? 'Saldırı için hedef koordinatta bir gezegen bulunmalı!'
                    : ((int)$targetPlanetId === $originPlanetId
                        ? 'Kendi çıkış gezegeninize saldırı düzenleyemezsiniz!'
                        : null)),

            'pirate' => !$hasCombat
                ? 'Korsan baskını için filoda saldırı gücü olan en az 1 savaş gemisi bulunmalı!'
                : ($sectorType !== 'pirate'
                    ? 'Bu koordinatta aktif bir Korsan Filosu bulunmuyor!'
                    : null),

            'anomaly_test' => $sectorType !== 'unexplored'
                ? 'Hasar testi yalnızca Anomali Alanı tespit edilen koordinatlara gönderilebilir!'
                : null,

            default => 'Geçersiz görev emri!',
        };
    }

    public function calculateFlightStats(int $userId, array $origin, array $target, array $selectedShips): array {
        $catalog = $this->techShip->getShipCatalog();
        $mults = $this->techShip->getCombatMultipliers($userId);

        $og = (int)($origin['galaxy'] ?? 1);
        $os = (int)($origin['system'] ?? 1);
        $op = (int)($origin['position'] ?? 1);

        $tg = (int)($target['galaxy'] ?? $og);
        $ts = (int)($target['system'] ?? $os);
        $tp = (int)($target['position'] ?? $op);

        if ($og !== $tg) {
            $distance = abs($og - $tg) * 25;
            $baseSeconds = abs($og - $tg) * 300 + 150;
        } elseif ($os !== $ts) {
            $distance = abs($os - $ts) * 6;
            $baseSeconds = abs($os - $ts) * 35 + 60;
        } else {
            $distance = max(1, (int)ceil(abs($op - $tp) / 3));
            $baseSeconds = max(35, $distance * 10 + 25);
        }

        $effectiveSpeed = max(1.0, 1.0 + (((float)($mults['speed'] ?? 1.0) - 1.0) * 0.65));
        $duration = max(35, (int)round($baseSeconds / $effectiveSpeed));

        $totalCargo = 0;
        $totalFuel = 0;
        $totalAtt = 0;
        $totalDef = 0;

        $cargoMult = (float)($mults['cargo_mult'] ?? 1.0);
        $fuelMult = (float)($mults['fuel_mult'] ?? 1.0);

        foreach ($selectedShips as $sKey => $qty) {
            $q = max(0, (int)$qty);
            if ($q <= 0 || !isset($catalog[$sKey])) continue;

            $spec = $catalog[$sKey];
            $totalCargo += (int)round($q * $spec['cargo'] * $cargoMult);
            $totalAtt += $q * $spec['att'];
            $totalDef += $q * $spec['def'];
            $totalFuel += (int)ceil($q * $spec['fuel'] * (1 + ($distance / 25)) * $fuelMult);
        }

        return [
            'duration' => $duration,
            'fuel_needed' => max(1, $totalFuel),
            'total_cargo' => $totalCargo,
            'raw_attack' => (int)round($totalAtt * $mults['attack']),
            'raw_defense' => (int)round($totalDef * (($mults['shield'] + $mults['armor']) / 2)),
        ];
    }

    public function dispatchFleet(
        int $userId,
        int $originPlanetId,
        string $missionType,
        array $targetCoords,
        array $selectedShips,
        array $cargo = ['metal' => 0, 'carbon' => 0, 'silicon' => 0, 'helium3' => 0]
    ): array {
        $validMissions = ['transport', 'deploy', 'mining', 'pirate', 'attack', 'espionage', 'colonize', 'anomaly_test'];
        if (!in_array($missionType, $validMissions, true)) {
            return ['ok' => false, 'msg' => 'Geçersiz görev türü!'];
        }

        $catalog = $this->techShip->getShipCatalog();
        $cleanFleet = [];
        foreach ($selectedShips as $sKey => $qty) {
            $q = max(0, (int)$qty);
            if ($q > 0 && isset($catalog[$sKey])) {
                $cleanFleet[$sKey] = $q;
            }
        }

        if (empty($cleanFleet)) {
            return ['ok' => false, 'msg' => 'Sefer için en az 1 gemi seçmeliniz!'];
        }

        try {
            $this->pdo->beginTransaction();

            $mults = $this->techShip->getCombatMultipliers($userId);
            $maxFleets = (int)($mults['max_fleets'] ?? 2);

            $stmtActive = $this->pdo->prepare("SELECT COUNT(*) FROM fleet_missions WHERE user_id = ? AND status = 'traveling'");
            $stmtActive->execute([$userId]);
            $activeFleets = (int)$stmtActive->fetchColumn();

            if ($activeFleets >= $maxFleets) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => "Aktif filo sınırına ({$activeFleets}/{$maxFleets}) ulaştınız! Kuantum Bilgisayar Ağı araştırmasını geliştirin."];
            }

            $stmtOrig = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtOrig->execute([$originPlanetId, $userId]);
            $origin = $stmtOrig->fetch();

            if (!$origin) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Başlangıç gezegeni bulunamadı!'];
            }

            $stmtShips = $this->pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? FOR UPDATE");
            $stmtShips->execute([$originPlanetId]);
            $ownedShips = [];
            foreach ($stmtShips->fetchAll() as $row) {
                $ownedShips[$row['ship_key']] = (int)$row['quantity'];
            }

            foreach ($cleanFleet as $sKey => $reqQty) {
                if (($ownedShips[$sKey] ?? 0) < $reqQty) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'msg' => "{$catalog[$sKey]['name']} sayısı yetersiz!"];
                }
            }

            $tg = (int)($targetCoords['galaxy'] ?? $origin['galaxy']);
            $ts = (int)($targetCoords['system'] ?? $origin['system']);
            $tp = (int)($targetCoords['position'] ?? $origin['position']);

            $stmtTarg = $this->pdo->prepare("SELECT id FROM planets WHERE galaxy = ? AND system = ? AND position = ? LIMIT 1");
            $stmtTarg->execute([$tg, $ts, $tp]);
            $rawTargetId = $stmtTarg->fetchColumn();
            $targetPlanetId = $rawTargetId !== false ? (int)$rawTargetId : null;

            $missionError = $this->validateMissionRequirements(
                $missionType,
                $cleanFleet,
                $catalog,
                $targetPlanetId,
                $originPlanetId,
                $tg,
                $ts,
                $tp
            );
            if ($missionError !== null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => $missionError];
            }

            $stats = $this->calculateFlightStats($userId, $origin, $targetCoords, $cleanFleet);
            $cM = max(0.0, (float)($cargo['metal'] ?? 0));
            $cC = max(0.0, (float)($cargo['carbon'] ?? 0));
            $cS = max(0.0, (float)($cargo['silicon'] ?? 0));
            $cH = max(0.0, (float)($cargo['helium3'] ?? 0));

            if (($cM + $cC + $cS + $cH) > $stats['total_cargo']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Yük miktarı filonun toplam kargo kapasitesini aşıyor!'];
            }

            $totalHeliumNeeded = $cH + (float)$stats['fuel_needed'];
            if (
                $origin['metal'] < $cM ||
                $origin['carbon'] < $cC ||
                $origin['silicon'] < $cS ||
                ((float)($origin['helium3'] ?? 0)) < $totalHeliumNeeded
            ) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Yakıt (Helyum-3) veya taşınacak hammadde yetersiz!'];
            }

            if ($missionType === 'deploy') {
                if (!$targetPlanetId || $targetPlanetId === $originPlanetId) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'msg' => 'Konuşlandırma için başka bir kendi koloninizi hedef seçmelisiniz!'];
                }
                $stmtOwnCol = $this->pdo->prepare("SELECT id FROM planets WHERE id = ? AND user_id = ? LIMIT 1");
                $stmtOwnCol->execute([$targetPlanetId, $userId]);
                if (!$stmtOwnCol->fetch()) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'msg' => 'Gemi konuşlandırma yalnızca kendi kolonilerinize yapılabilir!'];
                }
            }

            $payload = $cleanFleet;
            $meta = [];
            if ($missionType === 'pirate') {
                $meta['pirate_lv'] = max(1, min(5, (int)($targetCoords['pirate_lv'] ?? 1)));
            }
            if ($cH > 0) {
                $meta['cargo_helium3'] = $cH;
            }
            if (!empty($meta)) {
                $payload['_meta'] = $meta;
            }

            foreach ($cleanFleet as $sKey => $reqQty) {
                $this->pdo->prepare("UPDATE planet_ships SET quantity = quantity - ? WHERE planet_id = ? AND ship_key = ?")
                    ->execute([$reqQty, $originPlanetId, $sKey]);
            }

            $this->pdo->prepare("UPDATE planets SET metal = metal - ?, carbon = carbon - ?, silicon = silicon - ?, helium3 = helium3 - ? WHERE id = ?")
                ->execute([$cM, $cC, $cS, $totalHeliumNeeded, $originPlanetId]);

            $now = time();
            $arrivalTime = $now + $stats['duration'];

            $this->pdo->prepare("
                INSERT INTO fleet_missions (
                    user_id, mission_type, origin_planet_id, target_planet_id,
                    target_galaxy, target_system, target_position,
                    fleet_json, metal, carbon, silicon, arrival_time, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'traveling')
            ")->execute([
                $userId, $missionType, $originPlanetId, $targetPlanetId,
                $tg, $ts, $tp,
                json_encode($payload), $cM, $cC, $cS, $arrivalTime
            ]);

            $this->pdo->commit();
            return ['ok' => true, 'msg' => "Filo sefere çıktı! Tahmini varış: {$stats['duration']} sn."];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("dispatchFleet Hatası: " . $e->getMessage());
            return ['ok' => false, 'msg' => 'Filo sefere gönderilirken sistem hatası oluştu.'];
        }
    }

    public function processArrivals(int $userId): void {
        $now = time();
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM fleet_missions
                WHERE user_id = ? AND status = 'traveling' AND arrival_time <= ?
            ");
            $stmt->execute([$userId, $now]);
            $missions = $stmt->fetchAll();

            foreach ($missions as $fm) {
                $this->pdo->beginTransaction();

                $lock = $this->pdo->prepare("SELECT * FROM fleet_missions WHERE id = ? AND status = 'traveling' FOR UPDATE");
                $lock->execute([$fm['id']]);
                $mission = $lock->fetch();

                if (!$mission) {
                    $this->pdo->rollBack();
                    continue;
                }

                $this->pdo->prepare("DELETE FROM fleet_missions WHERE id = ?")->execute([$mission['id']]);

                $type = $mission['mission_type'];
                if ($type === 'transport') {
                    $this->handleTransport($mission);
                } elseif ($type === 'deploy') {
                    $this->handleDeploy($mission);
                } elseif ($type === 'mining') {
                    $this->handleMining($mission);
                } elseif ($type === 'pirate') {
                    $this->handlePirateRaid($mission);
                } elseif ($type === 'attack') {
                    $this->handlePvpAttack($mission);
                } elseif ($type === 'espionage') {
                    $this->handleEspionage($mission);
                } elseif ($type === 'colonize') {
                    $this->handleColonize($mission);
                } elseif ($type === 'anomaly_test') {
                    $this->handleAnomalyTest($mission);
                }

                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("processArrivals Hatası: " . $e->getMessage());
        }
    }

    private function returnShipsToPlanet(int $planetId, array $fleetMap): void {
        if ($planetId <= 0) return;
        foreach ($fleetMap as $sKey => $qty) {
            $q = max(0, (int)$qty);
            if ($q > 0) {
                $this->pdo->prepare("
                    INSERT INTO planet_ships (planet_id, ship_key, quantity)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE quantity = quantity + ?
                ")->execute([$planetId, $sKey, $q, $q]);
            }
        }
    }

    private function sendReport(int $recipientId, string $subject, string $body, string $type = 'system'): void {
        if ($recipientId <= 0) return;
        $this->pdo->prepare("
            INSERT INTO messages (sender_id, recipient_id, subject, body, type)
            VALUES (NULL, ?, ?, ?, ?)
        ")->execute([$recipientId, $subject, $body, $type]);
    }

    private function handleTransport(array $fm): void {
        $origPid = (int)$fm['origin_planet_id'];
        $targPid = (int)($fm['target_planet_id'] ?? 0);
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];
        $cargoH = max(0.0, (float)($parsed['meta']['cargo_helium3'] ?? 0));

        if ($targPid > 0) {
            $this->pdo->prepare("UPDATE planets SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ?, helium3 = helium3 + ? WHERE id = ?")
                ->execute([$fm['metal'], $fm['carbon'], $fm['silicon'], $cargoH, $targPid]);
        }

        $this->returnShipsToPlanet($origPid, $fleetMap);

        $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);
        $this->sendReport(
            (int)$fm['user_id'],
            "📦 Kargo Teslimatı Tamamlandı: {$coord}",
            "Kargo filonuz {$coord} koordinatına kaynakları teslim edip üsse döndü.\n"
            . "Teslim Edilen -> Metal: " . number_format((float)$fm['metal'])
            . " | Karbon: " . number_format((float)$fm['carbon'])
            . " | Silisyum: " . number_format((float)$fm['silicon'])
            . " | Helyum-3: " . number_format($cargoH),
            'transport_report'
        );
    }

    private function handleDeploy(array $fm): void {
        $userId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $targPid = (int)($fm['target_planet_id'] ?? 0);
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];
        $cargoH = max(0.0, (float)($parsed['meta']['cargo_helium3'] ?? 0));

        $stmtTarg = $this->pdo->prepare("SELECT id, planet_name, user_id FROM planets WHERE id = ? LIMIT 1");
        $stmtTarg->execute([$targPid]);
        $targRow = $stmtTarg->fetch();

        if (!$targRow || (int)$targRow['user_id'] !== $userId || (int)$targRow['id'] === $origPid) {
            $this->returnShipsToPlanet($origPid, $fleetMap);
            if ($cargoH > 0) {
                $this->pdo->prepare("UPDATE planets SET helium3 = helium3 + ? WHERE id = ?")
                    ->execute([$cargoH, $origPid]);
            }
            $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);
            $this->sendReport($userId, "↩️ Konuşlandırma İptal / Geri Dönüş: {$coord}", "Hedef koloni uygun olmadığı için filonuz çıkış üssüne geri döndü.", 'transport_report');
            return;
        }

        $this->returnShipsToPlanet($targPid, $fleetMap);

        if ((float)$fm['metal'] > 0 || (float)$fm['carbon'] > 0 || (float)$fm['silicon'] > 0 || $cargoH > 0) {
            $this->pdo->prepare("UPDATE planets SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ?, helium3 = helium3 + ? WHERE id = ?")
                ->execute([$fm['metal'], $fm['carbon'], $fm['silicon'], $cargoH, $targPid]);
        }

        $catalog = $this->techShip->getShipCatalog();
        $parts = [];
        foreach ($fleetMap as $sKey => $qty) {
            $parts[] = "{$qty}x " . ($catalog[$sKey]['name'] ?? $sKey);
        }
        $shipSummary = !empty($parts) ? implode(', ', $parts) : 'Gemi yok';
        $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);

        $this->sendReport(
            $userId,
            "⚓ Filo Konuşlandırıldı: {$targRow['planet_name']} {$coord}",
            "Filonuz {$targRow['planet_name']} {$coord} kolonisine başarıyla konuşlandırıldı.\n"
            . "Konuşlanan Gemiler: {$shipSummary}\n"
            . "Bırakılan Kargo -> Metal: " . number_format((float)$fm['metal'])
            . " | Karbon: " . number_format((float)$fm['carbon'])
            . " | Silisyum: " . number_format((float)$fm['silicon'])
            . " | Helyum-3: " . number_format($cargoH),
            'transport_report'
        );
    }

    private function handleMining(array $fm): void {
        $userId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];
        $catalog = $this->techShip->getShipCatalog();
        $mults = $this->techShip->getCombatMultipliers($userId);

        $stmtOrig = $this->pdo->prepare("SELECT * FROM planets WHERE id = ?");
        $stmtOrig->execute([$origPid]);
        $origPlanet = $stmtOrig->fetch();

        $this->returnShipsToPlanet($origPid, $fleetMap);
        if (!$origPlanet) return;

        $cargoMult = (float)($mults['cargo_mult'] ?? 1.0);
        $totalCap = 0;
        foreach ($fleetMap as $sKey => $qty) {
            if (isset($catalog[$sKey])) {
                $totalCap += (int)round($qty * $catalog[$sKey]['cargo'] * $cargoMult);
            }
        }

        $seed = ($fm['target_galaxy'] * 1000) + ($fm['target_system'] * 37) + ($fm['target_position'] * 13);
        $richness = 1.0 + (($seed % 45) / 100);
        $usable = (int)round(max(500, $totalCap) * 0.85 * $richness);

        $minedM = (int)round($usable * 0.50);
        $minedC = (int)round($usable * 0.30);
        $minedS = (int)round($usable * 0.20);

        $caps = $this->economy->getStorageCapacities($origPlanet);
        $newM = min($caps['metal'], $origPlanet['metal'] + $minedM);
        $newC = min($caps['carbon'], $origPlanet['carbon'] + $minedC);
        $newS = min($caps['silicon'], $origPlanet['silicon'] + $minedS);

        $this->pdo->prepare("UPDATE planets SET metal = ?, carbon = ?, silicon = ? WHERE id = ?")
            ->execute([$newM, $newC, $newS, $origPid]);

        $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);
        $this->sendReport(
            $userId,
            "⛏️ Asteroid Maden Raporu: {$coord}",
            "Maden filonuz {$coord} sektöründeki asteroid kuşağından üsse döndü.\n"
            . "Depolanan Kaynak -> Metal: +" . number_format((int)($newM - $origPlanet['metal']))
            . " | Karbon: +" . number_format((int)($newC - $origPlanet['carbon']))
            . " | Silisyum: +" . number_format((int)($newS - $origPlanet['silicon'])),
            'mining_report'
        );
    }

    private function simulateRounds(array $attUnits, array $defUnits): array {
        $roundLogs = [];

        for ($round = 1; $round <= 6; $round++) {
            $attFire = 0.0;
            $attHull = 0.0;
            foreach ($attUnits as $u) {
                if ($u['qty'] <= 0) continue;
                $attFire += $u['qty'] * $u['att'] * (mt_rand(90, 110) / 100);
                $attHull += $u['qty'] * max(10, $u['def'] * 2.2);
            }

            $defFire = 0.0;
            $defHull = 0.0;
            foreach ($defUnits as $u) {
                if ($u['qty'] <= 0) continue;
                $defFire += $u['qty'] * $u['att'] * (mt_rand(90, 110) / 100);
                $defHull += $u['qty'] * max(10, $u['def'] * 2.2);
            }

            if ($attFire <= 0 || $defFire <= 0) {
                break;
            }

            $defLossRatio = min(0.85, ($attFire / max(1.0, $defHull)) * 0.45);
            $attLossRatio = min(0.85, ($defFire / max(1.0, $attHull)) * 0.45);

            foreach ($defUnits as &$d) {
                if ($d['qty'] > 0) {
                    $lost = (int)floor($d['qty'] * $defLossRatio);
                    if ($lost === 0 && $defLossRatio > 0.12 && mt_rand(1, 100) <= (int)($defLossRatio * 100)) {
                        $lost = 1;
                    }
                    $d['qty'] = max(0, $d['qty'] - $lost);
                }
            }
            unset($d);

            foreach ($attUnits as &$a) {
                if ($a['qty'] > 0) {
                    $lost = (int)floor($a['qty'] * $attLossRatio);
                    if ($lost === 0 && $attLossRatio > 0.12 && mt_rand(1, 100) <= (int)($attLossRatio * 100)) {
                        $lost = 1;
                    }
                    $a['qty'] = max(0, $a['qty'] - $lost);
                }
            }
            unset($a);

            $roundLogs[] = "Tur {$round}: Saldırı Ateşi " . number_format((int)$attFire) . " | Savunma Ateşi " . number_format((int)$defFire);
        }

        $remAtt = 0;
        $survCargo = 0;
        foreach ($attUnits as $a) {
            $remAtt += $a['qty'];
            $survCargo += $a['qty'] * ($a['cargo'] ?? 0);
        }

        $remDef = 0;
        foreach ($defUnits as $d) {
            $remDef += $d['qty'];
        }

        $winner = ($remAtt > 0 && $remAtt >= $remDef) ? 'attacker' : 'defender';

        return [
            'winner' => $winner,
            'attackers' => $attUnits,
            'defenders' => $defUnits,
            'surviving_cargo' => $survCargo,
            'logs' => $roundLogs,
        ];
    }

    private function handlePirateRaid(array $fm): void {
        $userId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];
        $meta = $parsed['meta'];
        $catalog = $this->techShip->getShipCatalog();
        $mults = $this->techShip->getCombatMultipliers($userId);

        $cargoMult = (float)($mults['cargo_mult'] ?? 1.0);
        $attUnits = [];
        foreach ($fleetMap as $sKey => $qty) {
            if ($qty > 0 && isset($catalog[$sKey])) {
                $spec = $catalog[$sKey];
                $attUnits[$sKey] = [
                    'qty' => (int)$qty,
                    'att' => $spec['att'] * $mults['attack'],
                    'def' => $spec['def'] * (($mults['shield'] + $mults['armor']) / 2),
                    'cargo' => (int)round($spec['cargo'] * $cargoMult),
                ];
            }
        }

        $idx = max(0, min(79, ((int)$fm['target_position']) - 1));
        $gx = ($idx % 10) + 1;
        $gy = intdiv($idx, 10) + 1;
        $seed = abs(crc32("g{$fm['target_galaxy']}_s{$fm['target_system']}_x{$gx}_y{$gy}"));

        $pirateLv = isset($meta['pirate_lv'])
            ? max(1, min(5, (int)$meta['pirate_lv']))
            : ((($seed >> 3) % 5) + 1);

        $raiderQty = 8 * $pirateLv;
        $cruiserQty = $pirateLv >= 3 ? ($pirateLv - 2) * 3 : 0;
        $statScale = 1.0 + (($pirateLv - 1) * 0.35);

        $defUnits = [
            'pirate_raider' => [
                'qty' => $raiderQty,
                'att' => (int)round(85 * $statScale),
                'def' => (int)round(50 * $statScale),
                'cargo' => 0,
            ],
        ];
        if ($cruiserQty > 0) {
            $defUnits['pirate_dreadnought'] = [
                'qty' => $cruiserQty,
                'att' => (int)round(320 * $statScale),
                'def' => (int)round(240 * $statScale),
                'cargo' => 0,
            ];
        }

        $result = $this->simulateRounds($attUnits, $defUnits);
        $survivingMap = [];
        foreach ($result['attackers'] as $sKey => $u) {
            $survivingMap[$sKey] = $u['qty'];
        }
        $this->returnShipsToPlanet($origPid, $survivingMap);

        $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);
        $roundText = implode("\n", $result['logs']);

        if ($result['winner'] === 'attacker') {
            $stmtOrig = $this->pdo->prepare("SELECT * FROM planets WHERE id = ?");
            $stmtOrig->execute([$origPid]);
            $origPlanet = $stmtOrig->fetch();

            $lootMult = 1.0 + (($pirateLv - 1) * 0.75);
            $lootM = (int)round((2200 + (($seed % 10) * 450)) * $lootMult);
            $lootC = (int)round((1500 + (($seed % 10) * 300)) * $lootMult);
            $lootS = (int)round((900 + (($seed % 10) * 200)) * $lootMult);
            $lootH = (int)round((180 + (($seed % 8) * 35)) * $lootMult);

            if ($origPlanet) {
                $caps = $this->economy->getStorageCapacities($origPlanet);
                $this->pdo->prepare("UPDATE planets SET metal = ?, carbon = ?, silicon = ?, helium3 = ? WHERE id = ?")->execute([
                    min($caps['metal'], $origPlanet['metal'] + $lootM),
                    min($caps['carbon'], $origPlanet['carbon'] + $lootC),
                    min($caps['silicon'], $origPlanet['silicon'] + $lootS),
                    min($caps['helium3'], ($origPlanet['helium3'] ?? 0) + $lootH),
                    $origPid
                ]);
            }

            $this->sendReport(
                $userId,
                "💥 Korsan Baskını Zaferi (Sv.{$pirateLv}): {$coord}",
                "Seviye {$pirateLv} korsan karakolu imha edildi!\n{$roundText}\n\n"
                . "Ganimet -> Metal: +" . number_format($lootM)
                . " | Karbon: +" . number_format($lootC)
                . " | Silisyum: +" . number_format($lootS)
                . " | H3: +" . number_format($lootH),
                'combat_report'
            );
        } else {
            $this->sendReport(
                $userId,
                "💀 Korsan Baskını Bozgunu (Sv.{$pirateLv}): {$coord}",
                "Seviye {$pirateLv} korsan garnizonu saldırımızı püskürttü.\n{$roundText}",
                'combat_report'
            );
        }
    }

    private function handleAnomalyTest(array $fm): void {
        $userId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];
        $catalog = $this->techShip->getShipCatalog();
        $mults = $this->techShip->getCombatMultipliers($userId);

        $this->returnShipsToPlanet($origPid, $fleetMap);

        $baseFleetAttack = 0.0;
        $totalShips = 0;
        $breakdownLines = [];

        foreach ($fleetMap as $sKey => $qty) {
            if ($qty <= 0 || !isset($catalog[$sKey])) continue;
            $spec = $catalog[$sKey];
            $unitAtt = $spec['att'] * $mults['attack'];
            $subAtt = $unitAtt * $qty;

            $baseFleetAttack += $subAtt;
            $totalShips += $qty;
            $breakdownLines[] = "• {$qty}x {$spec['name']}: Tur Başına ~" . number_format((int)$subAtt) . " Ateş Gücü";
        }

        $roundLogs = [];
        $totalDmg = 0;
        $peakDmg = 0;

        for ($r = 1; $r <= 6; $r++) {
            $variance = mt_rand(92, 112) / 100;
            $dmg = (int)round($baseFleetAttack * $variance);
            $totalDmg += $dmg;
            if ($dmg > $peakDmg) {
                $peakDmg = $dmg;
            }
            $roundLogs[] = "Tur {$r}: " . number_format($dmg) . " Hasar";
        }

        $avgDps = (int)round($totalDmg / 6);
        if ($totalDmg >= 250000) {
            $rank = 'S-Sınıfı (Yıkıcı Armada)';
        } elseif ($totalDmg >= 100000) {
            $rank = 'A-Sınıfı (Ağır Taarruz Filosu)';
        } elseif ($totalDmg >= 35000) {
            $rank = 'B-Sınıfı (Orta Ölçekli Vuruş Gücü)';
        } else {
            $rank = 'C-Sınıfı (Keşif & Devriye Filosu)';
        }

        $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);
        $body = "Hedef Anomali: {$coord}\n"
            . "Not: Bu nadir kuantum anomalisi kaynak veya ganimet bırakmaz; filonuzun toplam ateş gücünü ölçer.\n\n"
            . "📊 ÖLÇÜM SONUÇLARI:\n"
            . "• Katılan Gemi Sayısı: " . number_format($totalShips) . " Gemi (Kayıp: 0)\n"
            . "• 6 Turluk Toplam Hasar: " . number_format($totalDmg) . "\n"
            . "• Tur Başına Ortalama Hasar: " . number_format($avgDps) . "\n"
            . "• En Yüksek Tek Tur Vuruşu: " . number_format($peakDmg) . "\n"
            . "• Filo Ateş Sınıfı: {$rank}\n\n"
            . "🚀 FİLO DAĞILIMI:\n" . implode("\n", $breakdownLines) . "\n\n"
            . "⚡ TUR KAYITLARI:\n" . implode(" | ", $roundLogs);

        $this->sendReport(
            $userId,
            "🌀 Anomali Hasar Testi Raporu: {$coord} (" . number_format($totalDmg) . " Hasar)",
            $body,
            'anomaly_report'
        );
    }

    private function handlePvpAttack(array $fm): void {
        $attUserId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $targPid = (int)($fm['target_planet_id'] ?? 0);

        if ($targPid <= 0) return;

        $targPlanet = $this->economy->syncPlanetResources($targPid);
        $stmtOrig = $this->pdo->prepare("SELECT * FROM planets WHERE id = ?");
        $stmtOrig->execute([$origPid]);
        $origPlanet = $stmtOrig->fetch();

        if (!$origPlanet || !$targPlanet) return;

        $defUserId = (int)$targPlanet['user_id'];
        $attackerName = $this->resolveCommanderName($attUserId);
        $defenderName = $this->resolveCommanderName($defUserId);
        $origCoord = $this->formatSectorCoord(
            (int)($origPlanet['galaxy'] ?? $fm['target_galaxy'] ?? 1),
            (int)($origPlanet['system'] ?? $fm['target_system'] ?? 1),
            (int)($origPlanet['position'] ?? $fm['target_position'] ?? 1)
        );
        $targCoord = $this->formatSectorCoord(
            (int)($targPlanet['galaxy'] ?? $fm['target_galaxy'] ?? 1),
            (int)($targPlanet['system'] ?? $fm['target_system'] ?? 1),
            (int)($targPlanet['position'] ?? $fm['target_position'] ?? 1)
        );
        $catalog = $this->techShip->getShipCatalog();
        $attMults = $this->techShip->getCombatMultipliers($attUserId);
        $defMults = $this->techShip->getCombatMultipliers($defUserId);

        $attCargoMult = (float)($attMults['cargo_mult'] ?? 1.0);
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];
        $initialAttUnits = [];
        $attUnits = [];
        foreach ($fleetMap as $sKey => $qty) {
            $q = (int)$qty;
            if ($q > 0 && isset($catalog[$sKey])) {
                $initialAttUnits[$sKey] = $q;
                $spec = $catalog[$sKey];
                $attUnits[$sKey] = [
                    'qty' => $q,
                    'att' => $spec['att'] * $attMults['attack'],
                    'def' => $spec['def'] * (($attMults['shield'] + $attMults['armor']) / 2),
                    'cargo' => (int)round($spec['cargo'] * $attCargoMult),
                ];
            }
        }

        $stmtDefShips = $this->pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0 FOR UPDATE");
        $stmtDefShips->execute([$targPid]);
        $initialDefUnits = [];
        $defUnits = [];
        foreach ($stmtDefShips->fetchAll() as $ds) {
            $sKey = (string)$ds['ship_key'];
            $q = (int)$ds['quantity'];
            if ($q > 0 && isset($catalog[$sKey])) {
                $initialDefUnits[$sKey] = $q;
                $spec = $catalog[$sKey];
                $defUnits[$sKey] = [
                    'qty' => $q,
                    'att' => $spec['att'] * $defMults['attack'],
                    'def' => $spec['def'] * (($defMults['shield'] + $defMults['armor']) / 2),
                    'cargo' => 0,
                ];
            }
        }

        $turretLv = (int)($targPlanet['defense_turret'] ?? 0);
        $domeLv = (int)($targPlanet['shield_dome'] ?? 0);
        if ($turretLv > 0) {
            $initialDefUnits['defense_turret'] = $turretLv;
            $defUnits['defense_turret'] = ['qty' => $turretLv, 'att' => 450 * $defMults['attack'], 'def' => 300 * $defMults['armor'], 'cargo' => 0];
        }
        if ($domeLv > 0) {
            $initialDefUnits['shield_dome'] = $domeLv;
            $defUnits['shield_dome'] = ['qty' => $domeLv, 'att' => 150 * $defMults['attack'], 'def' => 900 * $defMults['shield'], 'cargo' => 0];
        }

        $siegeNote = '';
        if (($turretLv > 0 || $domeLv > 0) && isset($attUnits['bomber'])) {
            $attUnits['bomber']['att'] *= 1.40;
            $siegeNote = "\n💣 Plazma Bombardıman Kuşatma Bonusu (+%40) savunma tesislerine uygulandı.";
        }

        $result = $this->simulateRounds($attUnits, $defUnits);

        $survAttMap = [];
        $attLosses = [];
        foreach ($initialAttUnits as $sKey => $initQty) {
            $remQty = max(0, (int)($result['attackers'][$sKey]['qty'] ?? 0));
            $survAttMap[$sKey] = $remQty;
            $lostQty = max(0, $initQty - $remQty);
            if ($lostQty > 0) {
                $attLosses[$sKey] = $lostQty;
            }
        }
        $this->returnShipsToPlanet($origPid, $survAttMap);

        $defLosses = [];
        foreach ($initialDefUnits as $key => $initQty) {
            $remQty = max(0, (int)($result['defenders'][$key]['qty'] ?? 0));
            $lostQty = max(0, $initQty - $remQty);
            if ($lostQty > 0) {
                $defLosses[$key] = $lostQty;
            }
            if (isset($catalog[$key])) {
                $this->pdo->prepare("UPDATE planet_ships SET quantity = ? WHERE planet_id = ? AND ship_key = ?")
                    ->execute([$remQty, $targPid, $key]);
            }
        }

        $lootM = 0; $lootC = 0; $lootS = 0;
        if ($result['winner'] === 'attacker' && $result['surviving_cargo'] > 0) {
            $maxPerRes = floor($result['surviving_cargo'] / 3);
            $origCaps = $this->economy->getStorageCapacities($origPlanet);

            $lootM = min($maxPerRes, floor($targPlanet['metal'] * 0.45), max(0.0, $origCaps['metal'] - $origPlanet['metal']));
            $lootC = min($maxPerRes, floor($targPlanet['carbon'] * 0.45), max(0.0, $origCaps['carbon'] - $origPlanet['carbon']));
            $lootS = min($maxPerRes, floor($targPlanet['silicon'] * 0.45), max(0.0, $origCaps['silicon'] - $origPlanet['silicon']));

            $this->pdo->prepare("UPDATE planets SET metal = metal - ?, carbon = carbon - ?, silicon = silicon - ? WHERE id = ?")
                ->execute([$lootM, $lootC, $lootS, $targPid]);
            $this->pdo->prepare("UPDATE planets SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ? WHERE id = ?")
                ->execute([$lootM, $lootC, $lootS, $origPid]);
        }

        $attUnitsSummary  = $this->formatUnitSummary($initialAttUnits, $catalog, 'Birim yok');
        $defUnitsSummary  = $this->formatUnitSummary($initialDefUnits, $catalog, 'Savunma birimi yok');
        $attLossesSummary = $this->formatUnitSummary($attLosses, $catalog, 'Kayıp yok');
        $defLossesSummary = $this->formatUnitSummary($defLosses, $catalog, 'Kayıp yok');

        $roundText = implode("\n", $result['logs']);
        $sub = "⚔️ Savaş Raporu: {$attackerName} ({$origPlanet['planet_name']} {$origCoord}) -> {$targPlanet['planet_name']} {$targCoord}";
        $outcome = $result['winner'] === 'attacker' ? 'SALDIRAN ZAFERİ' : 'SAVUNMA ZAFERİ';

        $body = "Saldırgan Komutan: {$attackerName} ({$origPlanet['planet_name']} {$origCoord})\n"
            . "Savunmacı Komutan: {$defenderName} ({$targPlanet['planet_name']} {$targCoord})\n"
            . "Sonuç: {$outcome}{$siegeNote}\n\n"
            . "🚀 Saldıran Birimler: {$attUnitsSummary}\n"
            . "💀 Saldıran Kayıpları: {$attLossesSummary}\n"
            . "🛡️ Savunan Birimler: {$defUnitsSummary}\n"
            . "💥 Savunan Kayıpları: {$defLossesSummary}\n\n"
            . "{$roundText}\n\n"
            . "Yağma -> Metal: " . number_format($lootM)
            . " | Karbon: " . number_format($lootC)
            . " | Silisyum: " . number_format($lootS);

        $this->recordAttackLog([
            'attacker_user_id'        => $attUserId,
            'attacker_name'           => $attackerName,
            'defender_user_id'        => $defUserId,
            'defender_name'           => $defenderName,
            'origin_planet_id'        => $origPid,
            'origin_planet'           => (string)$origPlanet['planet_name'],
            'origin_coord'            => $origCoord,
            'target_planet_id'        => $targPid,
            'target_planet'           => (string)$targPlanet['planet_name'],
            'target_coord'            => $targCoord,
            'outcome'                 => $outcome,
            'attacker_units_summary'  => $attUnitsSummary,
            'defender_units_summary'  => $defUnitsSummary,
            'attacker_losses_summary' => $attLossesSummary,
            'defender_losses_summary' => $defLossesSummary,
            'attacker_units'          => $initialAttUnits,
            'defender_units'          => $initialDefUnits,
            'attacker_losses'         => $attLosses,
            'defender_losses'         => $defLosses,
            'loot_metal'              => $lootM,
            'loot_carbon'             => $lootC,
            'loot_silicon'            => $lootS,
        ]);

        $this->sendReport($attUserId, $sub, $body, 'combat_report');
        $this->sendReport($defUserId, $sub, "Üssünüze saldırı düzenlendi!\n" . $body, 'combat_report');
    }

    private function handleEspionage(array $fm): void {
        $userId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $targPid = (int)($fm['target_planet_id'] ?? 0);
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];

        $this->returnShipsToPlanet($origPid, $fleetMap);

        if ($targPid <= 0) return;
        $targPlanet = $this->economy->syncPlanetResources($targPid);
        if (!$targPlanet) return;

        $coord = $this->formatSectorCoord((int)$fm['target_galaxy'], (int)$fm['target_system'], (int)$fm['target_position']);
        $body = "Hedef Koloni: {$targPlanet['planet_name']} {$coord}\n"
            . "• Metal: " . number_format((float)$targPlanet['metal'])
            . " | Karbon: " . number_format((float)$targPlanet['carbon'])
            . " | Silisyum: " . number_format((float)$targPlanet['silicon'])
            . " | Helyum-3: " . number_format((float)($targPlanet['helium3'] ?? 0)) . "\n"
            . "• Savunma Bataryası: Sv." . (int)($targPlanet['defense_turret'] ?? 0)
            . " | Kalkan Kubbesi: Sv." . (int)($targPlanet['shield_dome'] ?? 0);

        $this->sendReport($userId, "🛰️ Casusluk Raporu: {$targPlanet['planet_name']} {$coord}", $body, 'espionage_report');
    }

    private function handleColonize(array $fm): void {
        $userId = (int)$fm['user_id'];
        $origPid = (int)$fm['origin_planet_id'];
        $parsed = $this->extractFleetAndMeta($fm['fleet_json'] ?? '{}');
        $fleetMap = $parsed['ships'];

        $tg = (int)$fm['target_galaxy'];
        $ts = (int)$fm['target_system'];
        $tp = (int)$fm['target_position'];
        $coord = $this->formatSectorCoord($tg, $ts, $tp);

        if (($fleetMap['colony_ship'] ?? 0) < 1) {
            $this->returnShipsToPlanet($origPid, $fleetMap);
            return;
        }

        $stmtCheck = $this->pdo->prepare("SELECT id FROM planets WHERE galaxy = ? AND system = ? AND position = ?");
        $stmtCheck->execute([$tg, $ts, $tp]);
        if ($stmtCheck->fetch()) {
            $this->returnShipsToPlanet($origPid, $fleetMap);
            $this->sendReport($userId, "🚫 Kolonizasyon Başarısız: {$coord}", "Hedef koordinat başka bir koloni tarafından dolu. Filo geri döndü.");
            return;
        }

        $techs = $this->techShip->getUserResearches($userId);
        $maxColonies = 1 + (int)floor(($techs['astrophysics'] ?? 0) / 2) + 1;

        $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM planets WHERE user_id = ?");
        $stmtCount->execute([$userId]);
        $currentColonies = (int)$stmtCount->fetchColumn();

        if ($currentColonies >= $maxColonies) {
            $this->returnShipsToPlanet($origPid, $fleetMap);
            $this->sendReport($userId, "🚫 Koloni Limiti Dolu: {$coord}", "Maksimum koloni limitinize ({$maxColonies}) ulaştınız. Astrofizik araştırmasını geliştirin.");
            return;
        }

        $fleetMap['colony_ship'] -= 1;
        $colonyName = "Koloni " . ($currentColonies + 1);

        $this->pdo->prepare("
            INSERT INTO planets (user_id, planet_name, galaxy, system, position, metal, carbon, silicon, helium3)
            VALUES (?, ?, ?, ?, ?, 500, 500, 250, 100)
        ")->execute([$userId, $colonyName, $tg, $ts, $tp]);

        $newPlanetId = (int)$this->pdo->lastInsertId();
        $this->returnShipsToPlanet($newPlanetId, $fleetMap);

        $this->sendReport($userId, "🪐 Yeni Koloni Kuruldu: {$colonyName} {$coord}", "Koloni gemisi {$coord} gezegenine başarıyla iniş yaptı ve yeni üssünüz kuruldu!");
    }

    private function logError(string $msg): void {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/system.log', date('[Y-m-d H:i:s] ') . $msg . PHP_EOL, FILE_APPEND);
    }
}