<?php
// core/LogisticsEngine.php - NovaSektör v2 TechShipEngine Uyumlu Lojistik ve Otomatik Konvoy Motoru

class LogisticsEngine {
    private PDO $pdo;
    private EconomyEngine $economy;
    private FleetCombatEngine $fleet;
    private TechShipEngine $techShip;
    private bool $schemaEnsured = false;

    public const PER_LEVEL_RESOURCE_CAPACITY = 30000;
    public const GROWTH_FACTOR = 2;
    public const MIN_LEG_DURATION = 60;
    public const LOGISTICS_DURATION_MULT = 2.0;

    public function __construct(
        PDO $pdo,
        EconomyEngine $economy,
        FleetCombatEngine $fleet,
        TechShipEngine $techShip
    ) {
        $this->pdo = $pdo;
        $this->economy = $economy;
        $this->fleet = $fleet;
        $this->techShip = $techShip;
        $this->ensureSchema();
    }

    private function ensureSchema(): void {
        if ($this->schemaEnsured) {
            return;
        }
        $this->schemaEnsured = true;

        try {
            $stmt = $this->pdo->query("SHOW COLUMNS FROM planet_logistics");
            $cols = $stmt ? array_flip($stmt->fetchAll(PDO::FETCH_COLUMN)) : [];

            $plCols = [
                'stored_metal' => "INT NOT NULL DEFAULT 0",
                'stored_carbon' => "INT NOT NULL DEFAULT 0",
                'stored_silicon' => "INT NOT NULL DEFAULT 0",
                'stored_helium3' => "INT NOT NULL DEFAULT 0",
                'target_planet_id' => "INT NULL",
                'is_auto_enabled' => "TINYINT(1) NOT NULL DEFAULT 1",
                'auto_pull_enabled' => "TINYINT(1) NOT NULL DEFAULT 1",
                'is_main_hub' => "TINYINT(1) NOT NULL DEFAULT 0",
                'suboptimal_efficiency' => "TINYINT(1) NOT NULL DEFAULT 0",
                'efficiency_note' => "VARCHAR(255) NOT NULL DEFAULT ''",
                'last_dispatched_at' => "INT NOT NULL DEFAULT 0",
                'updated_at' => "INT NOT NULL DEFAULT 0",
            ];

            foreach ($plCols as $col => $def) {
                if (!isset($cols[$col])) {
                    $this->pdo->exec("ALTER TABLE planet_logistics ADD COLUMN {$col} {$def}");
                }
            }
        } catch (Throwable $e) {
            // Tablo yoksa veya izin kısıtlıysa atla
        }

        try {
            $stmtM = $this->pdo->query("SHOW COLUMNS FROM logistics_missions");
            $mCols = $stmtM ? array_flip($stmtM->fetchAll(PDO::FETCH_COLUMN)) : [];

            $missionCols = [
                'fleet_json' => "TEXT NULL",
                'metal' => "INT NOT NULL DEFAULT 0",
                'carbon' => "INT NOT NULL DEFAULT 0",
                'silicon' => "INT NOT NULL DEFAULT 0",
                'helium3' => "INT NOT NULL DEFAULT 0",
                'status' => "VARCHAR(24) NOT NULL DEFAULT 'going'",
                'leg_duration' => "INT NOT NULL DEFAULT 60",
                'arrival_time' => "INT NOT NULL DEFAULT 0",
                'created_at' => "INT NOT NULL DEFAULT 0",
            ];

            foreach ($missionCols as $col => $def) {
                if (!isset($mCols[$col])) {
                    $this->pdo->exec("ALTER TABLE logistics_missions ADD COLUMN {$col} {$def}");
                }
            }
        } catch (Throwable $e) {
            // Tablo yoksa veya izin kısıtlıysa atla
        }
    }

    /**
     * Her bir hammadde deposunun seviye bazlı kapasitesi (katlanarak artan):
     * Sv.1 = 30.000, Sv.2 = 60.000, Sv.3 = 120.000, Sv.4 = 240.000...
     */
    public function getResourceCapacity(int $level): int {
        if ($level <= 0) {
            return 0;
        }
        $cap = self::PER_LEVEL_RESOURCE_CAPACITY * (self::GROWTH_FACTOR ** ($level - 1));
        return (int)min((float)PHP_INT_MAX, round($cap));
    }

    /**
     * 4 ayrı hammadde deposunun toplam kapasitesi.
     */
    public function getTotalCapacity(int $level): int {
        return $this->getResourceCapacity($level) * 4;
    }

    public function formatFleetSummary(array $fleetMap, array $catalog): string {
        if (empty($fleetMap)) {
            return '-';
        }
        $items = [];
        foreach ($fleetMap as $key => $qty) {
            $q = (int)$qty;
            if ($q > 0) {
                $name = (string)($catalog[$key]['name'] ?? $key);
                $items[] = "{$q}x {$name}";
            }
        }
        return !empty($items) ? implode(', ', $items) : '-';
    }

    public function recordLog(
        int $userId,
        int $originPlanetId,
        ?int $targetPlanetId,
        string $actionType,
        string $shipsSummary,
        int $metal,
        int $carbon,
        int $silicon,
        int $helium3,
        string $note = ''
    ): void {
        try {
            $this->pdo->prepare("
                INSERT INTO logistics_logs (
                    user_id, origin_planet_id, target_planet_id, action_type,
                    ships_summary, metal, carbon, silicon, helium3, note, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $userId,
                $originPlanetId,
                $targetPlanetId,
                $actionType,
                mb_substr($shipsSummary, 0, 250),
                max(0, $metal),
                max(0, $carbon),
                max(0, $silicon),
                max(0, $helium3),
                mb_substr($note, 0, 250),
                time()
            ]);
        } catch (Throwable $e) {
            // Log hatasında akışı durdurma
        }
    }

    /**
     * TechShipEngine kataloğunda role === 'transport' olan gemileri döndürür.
     */
    public function getAvailableCargoShips(int $userId, int $planetId): array {
        $catalog = $this->techShip->getShipCatalog();
        $mults = $this->techShip->getCombatMultipliers($userId);
        $cargoMult = (float)($mults['cargo_mult'] ?? 1.0);

        $stmt = $this->pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0");
        $stmt->execute([$planetId]);

        $ships = [];
        foreach ($stmt->fetchAll() as $row) {
            $key = (string)$row['ship_key'];
            $qty = (int)$row['quantity'];
            if ($qty <= 0 || !isset($catalog[$key])) {
                continue;
            }
            $spec = $catalog[$key];
            $role = (string)($spec['role'] ?? '');
            $cargo = (int)($spec['cargo'] ?? 0);

            if ($role === 'transport' && $cargo > 0) {
                $ships[] = [
                    'key' => $key,
                    'name' => (string)($spec['name'] ?? $key),
                    'qty' => $qty,
                    'unit_cap' => max(1, (int)round($cargo * $cargoMult)),
                ];
            }
        }

        usort($ships, fn($a, $b) => $b['unit_cap'] <=> $a['unit_cap']);
        return $ships;
    }

    public function calculateLegDuration(int $userId, array $origin, array $target, array $selectedShips): int {
        try {
            $stats = $this->fleet->calculateFlightStats($userId, $origin, $target, $selectedShips);
            $base = (int)($stats['duration'] ?? 30);
            $scaled = (int)round($base * self::LOGISTICS_DURATION_MULT);
            return max(self::MIN_LEG_DURATION, $scaled);
        } catch (Throwable $e) {
            return self::MIN_LEG_DURATION;
        }
    }

    public function processMissions(int $userId): void {
        $now = time();
        $catalog = $this->techShip->getShipCatalog();

        $stmt = $this->pdo->prepare("
            SELECT * FROM logistics_missions
            WHERE user_id = ? AND arrival_time <= ?
            ORDER BY arrival_time ASC
        ");
        $stmt->execute([$userId, $now]);

        foreach ($stmt->fetchAll() as $row) {
            try {
                $this->pdo->beginTransaction();

                $lockStmt = $this->pdo->prepare("SELECT * FROM logistics_missions WHERE id = ? FOR UPDATE");
                $lockStmt->execute([(int)$row['id']]);
                $m = $lockStmt->fetch();

                if (!$m || (int)$m['arrival_time'] > $now) {
                    $this->pdo->rollBack();
                    continue;
                }

                $fleetMap = json_decode((string)($m['fleet_json'] ?? '{}'), true) ?: [];
                $shipsText = $this->formatFleetSummary($fleetMap, $catalog);

                if ((string)$m['status'] === 'going') {
                    $dM = (int)($m['metal'] ?? 0);
                    $dC = (int)($m['carbon'] ?? 0);
                    $dS = (int)($m['silicon'] ?? 0);
                    $dH = (int)($m['helium3'] ?? 0);

                    $this->pdo->prepare("
                        UPDATE planets
                        SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ?, helium3 = helium3 + ?
                        WHERE id = ?
                    ")->execute([$dM, $dC, $dS, $dH, (int)$m['target_planet_id']]);

                    $this->recordLog(
                        $userId,
                        (int)$m['origin_planet_id'],
                        (int)$m['target_planet_id'],
                        'delivered',
                        $shipsText,
                        $dM,
                        $dC,
                        $dS,
                        $dH,
                        'Yük hedef gezegene teslim edildi; konvoy dönüyor'
                    );

                    if (($dM + $dC + $dS + $dH) > 0) {
                        $this->recordLog(
                            $userId,
                            (int)$m['target_planet_id'],
                            (int)$m['target_planet_id'],
                            'planet_in',
                            'Konvoy Teslimatı',
                            $dM,
                            $dC,
                            $dS,
                            $dH,
                            'Teslim edilen yük gezegen deposuna aktarıldı'
                        );
                    }

                    $origStmt = $this->pdo->prepare("SELECT id, galaxy, system, position FROM planets WHERE id = ?");
                    $origStmt->execute([(int)$m['origin_planet_id']]);
                    $origP = $origStmt->fetch();

                    $targStmt = $this->pdo->prepare("SELECT id, galaxy, system, position FROM planets WHERE id = ?");
                    $targStmt->execute([(int)$m['target_planet_id']]);
                    $targP = $targStmt->fetch();

                    $retDur = ($origP && $targP)
                        ? $this->calculateLegDuration($userId, $targP, $origP, $fleetMap)
                        : max(self::MIN_LEG_DURATION, (int)($m['leg_duration'] ?? self::MIN_LEG_DURATION));

                    $this->pdo->prepare("
                        UPDATE logistics_missions
                        SET status = 'returning', metal = 0, carbon = 0, silicon = 0, helium3 = 0,
                            leg_duration = ?, arrival_time = ?
                        WHERE id = ?
                    ")->execute([$retDur, $now + $retDur, (int)$m['id']]);
                } else {
                    $origPid = (int)$m['origin_planet_id'];
                    foreach ($fleetMap as $sKey => $qty) {
                        $q = max(0, (int)$qty);
                        if ($q > 0) {
                            $this->pdo->prepare("
                                INSERT INTO planet_ships (planet_id, ship_key, quantity)
                                VALUES (?, ?, ?)
                                ON DUPLICATE KEY UPDATE quantity = quantity + ?
                            ")->execute([$origPid, $sKey, $q, $q]);
                        }
                    }

                    $this->pdo->prepare("DELETE FROM logistics_missions WHERE id = ?")->execute([(int)$m['id']]);

                    $this->recordLog(
                        $userId,
                        $origPid,
                        (int)$m['target_planet_id'],
                        'returned',
                        $shipsText,
                        0,
                        0,
                        0,
                        0,
                        'Konvoy çıkış gezegenine geri döndü'
                    );
                }

                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            }
        }
    }

    public function syncOverflowToLogistics(int $userId, int $planetId): void {
        try {
            $this->pdo->beginTransaction();

            $stmtLog = $this->pdo->prepare("SELECT * FROM planet_logistics WHERE planet_id = ? AND user_id = ? FOR UPDATE");
            $stmtLog->execute([$planetId, $userId]);
            $logRow = $stmtLog->fetch();

            $lv = (int)($logRow['building_level'] ?? 0);
            if (!$logRow || $lv <= 0) {
                $this->pdo->rollBack();
                return;
            }

            $now = time();
            $resCap = $this->getResourceCapacity($lv);

            $roomM = max(0, $resCap - (int)($logRow['stored_metal'] ?? 0));
            $roomC = max(0, $resCap - (int)($logRow['stored_carbon'] ?? 0));
            $roomS = max(0, $resCap - (int)($logRow['stored_silicon'] ?? 0));
            $roomH = max(0, $resCap - (int)($logRow['stored_helium3'] ?? 0));

            $stmtP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $p = $stmtP->fetch();

            if (!$p || ($roomM + $roomC + $roomS + $roomH) <= 0) {
                $this->pdo->prepare("UPDATE planet_logistics SET updated_at = ? WHERE id = ?")->execute([$now, (int)$logRow['id']]);
                $this->pdo->commit();
                return;
            }

            $caps = $this->economy->getStorageCapacities($p);
            $rates = $this->economy->getHourlyProduction($p);

            $lastTs = (int)($logRow['updated_at'] ?? 0);
            $hours = $lastTs > 0 ? max(0.0, min(24.0, ($now - $lastTs) / 3600)) : 0.0;

            $over = [];
            foreach (['metal', 'carbon', 'silicon', 'helium3'] as $res) {
                $cap = max(0.0, (float)($caps[$res] ?? 0));
                $cur = (float)($p[$res] ?? 0);
                $ex = max(0.0, $cur - $cap);
                if ($hours > 0 && $cur >= ($cap - 0.01) && (float)($rates[$res] ?? 0) > 0) {
                    $ex += (float)$rates[$res] * $hours;
                }
                $over[$res] = (int)floor($ex);
            }

            $takeM = min($over['metal'], $roomM);
            $takeC = min($over['carbon'], $roomC);
            $takeS = min($over['silicon'], $roomS);
            $takeH = min($over['helium3'], $roomH);

            if (($takeM + $takeC + $takeS + $takeH) <= 0) {
                $this->pdo->prepare("UPDATE planet_logistics SET updated_at = ? WHERE id = ?")->execute([$now, (int)$logRow['id']]);
                $this->pdo->commit();
                return;
            }

            $this->pdo->prepare("
                UPDATE planets
                SET metal = LEAST(?, GREATEST(0, metal - ?)),
                    carbon = LEAST(?, GREATEST(0, carbon - ?)),
                    silicon = LEAST(?, GREATEST(0, silicon - ?)),
                    helium3 = LEAST(?, GREATEST(0, helium3 - ?))
                WHERE id = ?
            ")->execute([
                (float)($caps['metal'] ?? 0), max(0.0, (float)$p['metal'] - (float)($caps['metal'] ?? 0)),
                (float)($caps['carbon'] ?? 0), max(0.0, (float)$p['carbon'] - (float)($caps['carbon'] ?? 0)),
                (float)($caps['silicon'] ?? 0), max(0.0, (float)$p['silicon'] - (float)($caps['silicon'] ?? 0)),
                (float)($caps['helium3'] ?? 0), max(0.0, (float)$p['helium3'] - (float)($caps['helium3'] ?? 0)),
                $planetId
            ]);

            $this->pdo->prepare("
                UPDATE planet_logistics
                SET stored_metal = stored_metal + ?,
                    stored_carbon = stored_carbon + ?,
                    stored_silicon = stored_silicon + ?,
                    stored_helium3 = stored_helium3 + ?,
                    updated_at = ?
                WHERE id = ?
            ")->execute([$takeM, $takeC, $takeS, $takeH, $now, (int)$logRow['id']]);

            $this->recordLog(
                $userId,
                $planetId,
                $planetId,
                'overflow_sync',
                'Depo Aktarımı',
                $takeM,
                $takeC,
                $takeS,
                $takeH,
                'Fazla kaynak ilgili hammadde deposuna aktarıldı'
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    public function autoPullToPlanet(int $userId, int $planetId): void {
        try {
            $this->pdo->beginTransaction();

            $stmtLog = $this->pdo->prepare("SELECT * FROM planet_logistics WHERE planet_id = ? AND user_id = ? FOR UPDATE");
            $stmtLog->execute([$planetId, $userId]);
            $logRow = $stmtLog->fetch();

            if (!$logRow || (int)($logRow['building_level'] ?? 0) <= 0 || (int)($logRow['auto_pull_enabled'] ?? 1) !== 1) {
                $this->pdo->rollBack();
                return;
            }

            $stmtP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $p = $stmtP->fetch();

            if (!$p) {
                $this->pdo->rollBack();
                return;
            }

            $caps = $this->economy->getStorageCapacities($p);
            $pullM = min((int)($logRow['stored_metal'] ?? 0), max(0, (int)floor((float)($caps['metal'] ?? 0) - (float)$p['metal'])));
            $pullC = min((int)($logRow['stored_carbon'] ?? 0), max(0, (int)floor((float)($caps['carbon'] ?? 0) - (float)$p['carbon'])));
            $pullS = min((int)($logRow['stored_silicon'] ?? 0), max(0, (int)floor((float)($caps['silicon'] ?? 0) - (float)$p['silicon'])));
            $pullH = min((int)($logRow['stored_helium3'] ?? 0), max(0, (int)floor((float)($caps['helium3'] ?? 0) - (float)$p['helium3'])));

            if (($pullM + $pullC + $pullS + $pullH) <= 0) {
                $this->pdo->rollBack();
                return;
            }

            $this->pdo->prepare("
                UPDATE planets
                SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ?, helium3 = helium3 + ?
                WHERE id = ?
            ")->execute([$pullM, $pullC, $pullS, $pullH, $planetId]);

            $this->pdo->prepare("
                UPDATE planet_logistics
                SET stored_metal = stored_metal - ?,
                    stored_carbon = stored_carbon - ?,
                    stored_silicon = stored_silicon - ?,
                    stored_helium3 = stored_helium3 - ?,
                    updated_at = ?
                WHERE id = ?
            ")->execute([$pullM, $pullC, $pullS, $pullH, time(), (int)$logRow['id']]);

            $this->recordLog(
                $userId,
                $planetId,
                $planetId,
                'auto_pull',
                'Ana Depo Çekimi',
                $pullM,
                $pullC,
                $pullS,
                $pullH,
                'Lojistik deposundaki kaynak ana depoya çekildi'
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function getTargetRoom(int $targetPlanetId, array $targetPlanet): array {
        $caps = $this->economy->getStorageCapacities($targetPlanet);

        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(metal), 0) AS m,
                   COALESCE(SUM(carbon), 0) AS c,
                   COALESCE(SUM(silicon), 0) AS s,
                   COALESCE(SUM(helium3), 0) AS h
            FROM logistics_missions
            WHERE target_planet_id = ? AND status = 'going'
        ");
        $stmt->execute([$targetPlanetId]);
        $flight = $stmt->fetch() ?: ['m' => 0, 'c' => 0, 's' => 0, 'h' => 0];

        return [
            'metal' => max(0, (int)floor((float)($caps['metal'] ?? 0) - (float)$targetPlanet['metal'] - (int)$flight['m'])),
            'carbon' => max(0, (int)floor((float)($caps['carbon'] ?? 0) - (float)$targetPlanet['carbon'] - (int)$flight['c'])),
            'silicon' => max(0, (int)floor((float)($caps['silicon'] ?? 0) - (float)$targetPlanet['silicon'] - (int)$flight['s'])),
            'helium3' => max(0, (int)floor((float)($caps['helium3'] ?? 0) - (float)$targetPlanet['helium3'] - (int)$flight['h'])),
        ];
    }

    public function evaluateDispatch(int $userId, int $planetId): void {
        try {
            $this->pdo->beginTransaction();

            $stmtLog = $this->pdo->prepare("SELECT * FROM planet_logistics WHERE planet_id = ? AND user_id = ? FOR UPDATE");
            $stmtLog->execute([$planetId, $userId]);
            $logRow = $stmtLog->fetch();

            $lv = (int)($logRow['building_level'] ?? 0);
            if (!$logRow || $lv <= 0) {
                $this->pdo->rollBack();
                return;
            }

            if ((int)($logRow['is_main_hub'] ?? 0) === 1) {
                $this->pdo->prepare("UPDATE planet_logistics SET suboptimal_efficiency = 0, efficiency_note = '' WHERE id = ?")
                    ->execute([(int)$logRow['id']]);
                $this->pdo->commit();
                return;
            }

            if ((int)($logRow['is_auto_enabled'] ?? 1) !== 1) {
                $this->pdo->rollBack();
                return;
            }

            $resCap = $this->getResourceCapacity($lv);
            $sM = (int)($logRow['stored_metal'] ?? 0);
            $sC = (int)($logRow['stored_carbon'] ?? 0);
            $sS = (int)($logRow['stored_silicon'] ?? 0);
            $sH = (int)($logRow['stored_helium3'] ?? 0);

            $fullM = ($resCap > 0 && $sM >= $resCap);
            $fullC = ($resCap > 0 && $sC >= $resCap);
            $fullS = ($resCap > 0 && $sS >= $resCap);
            $fullH = ($resCap > 0 && $sH >= $resCap);

            if (!$fullM && !$fullC && !$fullS && !$fullH) {
                $this->pdo->commit();
                return;
            }

            $targetPid = (int)($logRow['target_planet_id'] ?? 0);
            if ($targetPid <= 0 || $targetPid === $planetId) {
                $this->pdo->prepare("
                    UPDATE planet_logistics
                    SET suboptimal_efficiency = 1, efficiency_note = 'Hedef koloni seçili değil.'
                    WHERE id = ?
                ")->execute([(int)$logRow['id']]);
                $this->pdo->commit();
                return;
            }

            $stmtOrig = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtOrig->execute([$planetId, $userId]);
            $origP = $stmtOrig->fetch();

            $stmtTarg = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtTarg->execute([$targetPid, $userId]);
            $targP = $stmtTarg->fetch();

            if (!$origP || !$targP) {
                $this->pdo->rollBack();
                return;
            }

            $room = $this->getTargetRoom($targetPid, $targP);

            $candM = $fullM ? min($sM, $room['metal']) : 0;
            $candC = $fullC ? min($sC, $room['carbon']) : 0;
            $candS = $fullS ? min($sS, $room['silicon']) : 0;
            $candH = $fullH ? min($sH, $room['helium3']) : 0;

            $totalCand = $candM + $candC + $candS + $candH;
            if ($totalCand <= 0) {
                $this->pdo->commit();
                return;
            }

            $cargoShips = $this->getAvailableCargoShips($userId, $planetId);
            if (empty($cargoShips)) {
                $this->pdo->prepare("
                    UPDATE planet_logistics
                    SET suboptimal_efficiency = 1, efficiency_note = 'Deposu dolan hammaddeler için hazır kargo gemisi yok.'
                    WHERE id = ?
                ")->execute([(int)$logRow['id']]);
                $this->pdo->commit();
                return;
            }

            $selectedShips = [];
            $totalCap = 0;
            $need = $totalCand;

            foreach ($cargoShips as $cs) {
                if ($need <= 0) {
                    break;
                }
                $canTake = min($cs['qty'], max(1, (int)ceil($need / $cs['unit_cap'])));
                if ($canTake > 0) {
                    $selectedShips[$cs['key']] = $canTake;
                    $totalCap += $canTake * $cs['unit_cap'];
                    $need -= $canTake * $cs['unit_cap'];
                }
            }

            if (empty($selectedShips) || $totalCap <= 0) {
                $this->pdo->rollBack();
                return;
            }

            $sendTotal = min($totalCand, $totalCap);
            $ratio = $sendTotal / $totalCand;

            $sendM = min($candM, (int)floor($candM * $ratio));
            $sendC = min($candC, (int)floor($candC * $ratio));
            $sendS = min($candS, (int)floor($candS * $ratio));
            $sendH = min($candH, (int)floor($candH * $ratio));

            $rem = $sendTotal - ($sendM + $sendC + $sendS + $sendH);
            foreach ([['M', &$sendM, $candM], ['C', &$sendC, $candC], ['S', &$sendS, $candS], ['H', &$sendH, $candH]] as $item) {
                if ($rem <= 0) {
                    break;
                }
                $add = min($rem, max(0, $item[2] - $item[1]));
                $item[1] += $add;
                $rem -= $add;
            }

            foreach ($selectedShips as $sKey => $q) {
                $this->pdo->prepare("UPDATE planet_ships SET quantity = quantity - ? WHERE planet_id = ? AND ship_key = ?")
                    ->execute([$q, $planetId, $sKey]);
            }

            $now = time();
            $this->pdo->prepare("
                UPDATE planet_logistics
                SET stored_metal = stored_metal - ?,
                    stored_carbon = stored_carbon - ?,
                    stored_silicon = stored_silicon - ?,
                    stored_helium3 = stored_helium3 - ?,
                    suboptimal_efficiency = 0,
                    efficiency_note = '',
                    last_dispatched_at = ?,
                    updated_at = ?
                WHERE id = ?
            ")->execute([$sendM, $sendC, $sendS, $sendH, $now, $now, (int)$logRow['id']]);

            $dur = $this->calculateLegDuration($userId, $origP, $targP, $selectedShips);
            $this->pdo->prepare("
                INSERT INTO logistics_missions (
                    user_id, origin_planet_id, target_planet_id, fleet_json,
                    metal, carbon, silicon, helium3, status, leg_duration, arrival_time, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'going', ?, ?, ?)
            ")->execute([
                $userId, $planetId, $targetPid, json_encode($selectedShips),
                $sendM, $sendC, $sendS, $sendH, $dur, $now + $dur, $now
            ]);

            $catalog = $this->techShip->getShipCatalog();
            $this->recordLog(
                $userId,
                $planetId,
                $targetPid,
                'dispatched',
                $this->formatFleetSummary($selectedShips, $catalog),
                $sendM,
                $sendC,
                $sendS,
                $sendH,
                'Deposu dolan hammaddeler sevk edildi'
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->recordLog(
                $userId,
                $planetId,
                null,
                'dispatch_error',
                '-',
                0,
                0,
                0,
                0,
                'Sevk hatası: ' . $e->getMessage()
            );
        }
    }

    public function tickUserLogistics(int $userId): void {
        if ($userId <= 0) {
            return;
        }

        $this->processMissions($userId);

        $stmt = $this->pdo->prepare("SELECT planet_id FROM planet_logistics WHERE user_id = ? AND building_level > 0");
        $stmt->execute([$userId]);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            $pIdInt = (int)$pid;
            if ($pIdInt > 0) {
                $this->syncOverflowToLogistics($userId, $pIdInt);
                $this->autoPullToPlanet($userId, $pIdInt);
                $this->evaluateDispatch($userId, $pIdInt);
            }
        }
    }
}