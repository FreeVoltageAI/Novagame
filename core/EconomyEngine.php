<?php
// core/EconomyEngine.php - NovaSektör v2 Kaynak Üretimi, Enerji, Depo ve Yaşam Alanı Nüfus Motoru

class EconomyEngine {
    private PDO $pdo;
    private array $userTechCache = [];

    // =========================================================================
    // === [__construct] BAŞLANGICI: Veritabanı bağlantısını başlatır ===
    // =========================================================================
    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }
    // =========================================================================
    // === [__construct] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getProductionMultipliers] BAŞLANGICI: Admin paneldeki üretim çarpanlarını okur ===
    // =========================================================================
    public function getProductionMultipliers(): array {
        $mults = [
            'global'  => 1.0,
            'metal'   => 1.0,
            'carbon'  => 1.0,
            'silicon' => 1.0,
            'helium3' => 1.0,
        ];

        try {
            $stmt = $this->pdo->query("
                SELECT setting_key, setting_value
                FROM site_settings
                WHERE setting_key IN ('mining_global_mult', 'metal_mult', 'carbon_mult', 'silicon_mult', 'helium3_mult')
            ");
            foreach ($stmt->fetchAll() as $row) {
                $val = max(0.0, min(100.0, (float)$row['setting_value']));
                switch ($row['setting_key']) {
                    case 'mining_global_mult': $mults['global']  = $val; break;
                    case 'metal_mult':         $mults['metal']   = $val; break;
                    case 'carbon_mult':        $mults['carbon']  = $val; break;
                    case 'silicon_mult':       $mults['silicon'] = $val; break;
                    case 'helium3_mult':       $mults['helium3'] = $val; break;
                }
            }
        } catch (Throwable $e) {}

        return $mults;
    }
    // =========================================================================
    // === [getProductionMultipliers] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getUserEconomyTechs] BAŞLANGICI: Oyuncunun ekonomi teknolojilerini önbellekli okur ===
    // =========================================================================
    private function getUserEconomyTechs(int $userId): array {
        if ($userId <= 0) {
            return ['energy_tech' => 0, 'mining_tech' => 0, 'fuel_tech' => 0];
        }
        if (isset($this->userTechCache[$userId])) {
            return $this->userTechCache[$userId];
        }

        $techs = ['energy_tech' => 0, 'mining_tech' => 0, 'fuel_tech' => 0];
        try {
            $stmt = $this->pdo->prepare("
                SELECT research_key, level 
                FROM user_research 
                WHERE user_id = ? AND research_key IN ('energy_tech', 'mining_tech', 'fuel_tech')
            ");
            $stmt->execute([$userId]);
            foreach ($stmt->fetchAll() as $row) {
                $techs[$row['research_key']] = max(0, (int)$row['level']);
            }
        } catch (Throwable $e) {}

        $this->userTechCache[$userId] = $techs;
        return $techs;
    }
    // =========================================================================
    // === [getUserEconomyTechs] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getStorageCapacities] BAŞLANGICI: 4 kaynağın depo kapasitelerini hesaplar ===
    // =========================================================================
    public function getStorageCapacities(array $planet): array {
        $mLv = (int)($planet['metal_storage']   ?? 0);
        $cLv = (int)($planet['carbon_storage']  ?? 0);
        $sLv = (int)($planet['silicon_storage'] ?? 0);
        $hLv = (int)($planet['helium_storage']  ?? 0);

        return [
            'metal'   => (int)round(10000 * pow(1.6, $mLv)),
            'carbon'  => (int)round(10000 * pow(1.6, $cLv)),
            'silicon' => (int)round(10000 * pow(1.6, $sLv)),
            'helium3' => (int)round(5000  * pow(1.6, $hLv)),
        ];
    }
    // =========================================================================
    // === [getStorageCapacities] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getPopulationStatus] BAŞLANGICI: Yaşam Alanı nüfus ve iş gücü bonusunu hesaplar ===
    // =========================================================================
    public function getPopulationStatus(array $planet): array {
        $lqLv = max(0, (int)($planet['living_quarters'] ?? ($planet['habitat'] ?? 0)));

        $maxPopulation = (int)round(1000 + ($lqLv * 1500 * pow(1.15, $lqLv)));

        $totalFacilityLevels =
            (int)($planet['metal_mine']     ?? 0) +
            (int)($planet['carbon_mine']    ?? 0) +
            (int)($planet['silicon_mine']   ?? 0) +
            (int)($planet['helium_plant']   ?? 0) +
            (int)($planet['robot_factory']  ?? 0) +
            (int)($planet['shipyard']       ?? 0) +
            (int)($planet['research_lab']   ?? 0);

        $requiredWorkers = 400 + ($totalFacilityLevels * 220);

        $ratio = $maxPopulation / max(1, $requiredWorkers);
        if ($ratio < 1.0) {
            $workforceMultiplier = max(0.50, round($ratio, 3));
        } else {
            $bonus = min(0.25, $lqLv * 0.02);
            $workforceMultiplier = round(1.0 + $bonus, 3);
        }

        return [
            'living_quarters_level' => $lqLv,
            'max_population'        => $maxPopulation,
            'required_workers'      => $requiredWorkers,
            'workforce_multiplier'  => $workforceMultiplier,
            'bonus_percent'         => (int)round(($workforceMultiplier - 1.0) * 100),
            'is_shortage'           => $maxPopulation < $requiredWorkers,
        ];
    }
    // =========================================================================
    // === [getPopulationStatus] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getEnergyStatus] BAŞLANGICI: Enerji üretimi, tüketimi ve verimliliği hesaplar ===
    // =========================================================================
    public function getEnergyStatus(array $planet): array {
        $solarLv  = (int)($planet['solar_plant']    ?? 0);
        $fusionLv = (int)($planet['fusion_reactor'] ?? 0);
        $userId   = (int)($planet['user_id']        ?? 0);

        $techs = $this->getUserEconomyTechs($userId);
        $energyTechLv = isset($planet['energy_tech'])
            ? max(0, (int)$planet['energy_tech'])
            : $techs['energy_tech'];
        $techMult = 1.0 + ($energyTechLv * 0.06);

        $solarOutput  = $solarLv > 0 ? (int)round(35 * $solarLv * pow(1.12, $solarLv)) : 0;
        $fusionOutput = ($fusionLv > 0 && ($planet['helium3'] ?? 0) > 0)
            ? (int)round(80 * $fusionLv * pow(1.15, $fusionLv))
            : 0;

        $rawEnergyMax = 50 + $solarOutput + $fusionOutput;
        $energyMax    = (int)round($rawEnergyMax * $techMult);

        $mLv   = (int)($planet['metal_mine']      ?? 0);
        $cLv   = (int)($planet['carbon_mine']     ?? 0);
        $sLv   = (int)($planet['silicon_mine']    ?? 0);
        $hLv   = (int)($planet['helium_plant']    ?? 0);
        $lqLv  = (int)($planet['living_quarters'] ?? 0);
        $cmdLv = (int)($planet['command_center']  ?? 0);
        $phxLv = (int)($planet['sensor_phalanx']  ?? 0);
        $shdLv = (int)($planet['shield_dome']     ?? 0);
        $turLv = (int)($planet['defense_turret']  ?? 0);

        $energyUsed =
            ($mLv   > 0 ? (int)round(12 * $mLv   * pow(1.10, $mLv))   : 0) +
            ($cLv   > 0 ? (int)round(12 * $cLv   * pow(1.10, $cLv))   : 0) +
            ($sLv   > 0 ? (int)round(22 * $sLv   * pow(1.10, $sLv))   : 0) +
            ($hLv   > 0 ? (int)round(30 * $hLv   * pow(1.10, $hLv))   : 0) +
            ($lqLv  * 6) +
            ($cmdLv * 15) +
            ($phxLv * 25) +
            ($shdLv * 20) +
            ($turLv * 10);

        $netEnergy = $energyMax - $energyUsed;
        $efficiency = $energyUsed > 0
            ? min(1.0, max(0.25, $energyMax / $energyUsed))
            : 1.0;

        return [
            'energy_max'       => $energyMax,
            'energy_used'      => $energyUsed,
            'net_energy'       => $netEnergy,
            'efficiency'       => round($efficiency, 4),
            'energy_tech_lv'   => $energyTechLv,
            'energy_bonus_pct' => (int)round($energyTechLv * 6),
        ];
    }
    // =========================================================================
    // === [getEnergyStatus] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getHourlyProduction] BAŞLANGICI: Saatlik net kaynak üretim hızlarını döndürür ===
    // =========================================================================
    public function getHourlyProduction(array $planet): array {
        $energy = $this->getEnergyStatus($planet);
        $pop    = $this->getPopulationStatus($planet);
        $userId = (int)($planet['user_id'] ?? 0);
        $techs  = $this->getUserEconomyTechs($userId);

        // Teknoloji bonusları: Derin Madencilik (+%5/sv) ve Plazma Yakıt Rafinasyonu (+%8/sv)
        $miningBonusMult = 1.0 + ($techs['mining_tech'] * 0.05);
        $fuelBonusMult   = 1.0 + ($techs['fuel_tech']   * 0.08);

        // Admin paneldeki genel ve kaynak bazlı üretim çarpanları
        $prodMults = $this->getProductionMultipliers();

        // Toplam üretim çarpanı = Enerji Verimliliği x Yaşam Alanı İş Gücü Çarpanı x Maden Teknolojisi x Genel Çarpan
        $totalMult = $energy['efficiency'] * $pop['workforce_multiplier'] * $miningBonusMult * $prodMults['global'];

        $mLv      = (int)($planet['metal_mine']     ?? 0);
        $cLv      = (int)($planet['carbon_mine']    ?? 0);
        $sLv      = (int)($planet['silicon_mine']   ?? 0);
        $hLv      = (int)($planet['helium_plant']   ?? 0);
        $fusionLv = (int)($planet['fusion_reactor'] ?? 0);

        $metalPerHour   = (30 + ($mLv * 30 * pow(1.12, $mLv))) * $totalMult * $prodMults['metal'];
        $carbonPerHour  = (20 + ($cLv * 22 * pow(1.12, $cLv))) * $totalMult * $prodMults['carbon'];
        $siliconPerHour = (15 + ($sLv * 16 * pow(1.12, $sLv))) * $totalMult * $prodMults['silicon'];

        // Helyum-3 üretimi ve Füzyon Reaktörü yakıt tüketimi
        $heliumGross = ($hLv > 0 ? ($hLv * 14 * pow(1.10, $hLv)) : 0) * $energy['efficiency'] * $pop['workforce_multiplier'] * $fuelBonusMult * $prodMults['global'] * $prodMults['helium3'];
        $fusionBurn  = ($fusionLv > 0 && ($planet['helium3'] ?? 0) > 0)
            ? ($fusionLv * 8 * pow(1.08, $fusionLv))
            : 0;

        return [
            'metal'          => round($metalPerHour, 2),
            'carbon'         => round($carbonPerHour, 2),
            'silicon'        => round($siliconPerHour, 2),
            'helium3'        => round($heliumGross - $fusionBurn, 2),
            'helium3_gross'  => round($heliumGross, 2),
            'fusion_burn'    => round($fusionBurn, 2),
            'total_mult'     => round($totalMult, 3),
        ];
    }
    // =========================================================================
    // === [getHourlyProduction] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [syncPlanetResources] BAŞLANGICI: Geçen süreye göre gezegen kaynaklarını işler ===
    // =========================================================================
    public function syncPlanetResources(int $planetId): ?array {
        $startedHere = false;

        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedHere = true;
            }

            $stmt = $this->pdo->prepare("
                SELECT *, UNIX_TIMESTAMP(last_update) AS last_ts 
                FROM planets 
                WHERE id = ? 
                FOR UPDATE
            ");
            $stmt->execute([$planetId]);
            $planet = $stmt->fetch();

            if (!$planet) {
                if ($startedHere && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return null;
            }

            $now = time();
            $lastTs = (int)($planet['last_ts'] ?? $now);
            $elapsedSeconds = max(0, $now - $lastTs);

            if ($elapsedSeconds >= 1) {
                $elapsedHours = $elapsedSeconds / 3600;
                $caps   = $this->getStorageCapacities($planet);
                $rates  = $this->getHourlyProduction($planet);
                $energy = $this->getEnergyStatus($planet);

                $newM = min($caps['metal'],   max(0.0, (float)$planet['metal']   + ($rates['metal']   * $elapsedHours)));
                $newC = min($caps['carbon'],  max(0.0, (float)$planet['carbon']  + ($rates['carbon']  * $elapsedHours)));
                $newS = min($caps['silicon'], max(0.0, (float)$planet['silicon'] + ($rates['silicon'] * $elapsedHours)));
                $newH = min($caps['helium3'], max(0.0, (float)($planet['helium3'] ?? 0) + ($rates['helium3'] * $elapsedHours)));

                $this->pdo->prepare("
                    UPDATE planets 
                    SET metal = ?, carbon = ?, silicon = ?, helium3 = ?, 
                        energy_max = ?, energy_used = ?, last_update = NOW() 
                    WHERE id = ?
                ")->execute([
                    $newM, $newC, $newS, $newH,
                    $energy['energy_max'], $energy['energy_used'],
                    $planetId
                ]);

                $planet['metal']       = $newM;
                $planet['carbon']      = $newC;
                $planet['silicon']     = $newS;
                $planet['helium3']     = $newH;
                $planet['energy_max']  = $energy['energy_max'];
                $planet['energy_used'] = $energy['energy_used'];
            }

            if ($startedHere && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $planet;
        } catch (Throwable $e) {
            if ($startedHere && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("EconomyEngine Hatası (Planet #{$planetId}): " . $e->getMessage());
            return null;
        }
    }
    // =========================================================================
    // === [syncPlanetResources] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [logError] BAŞLANGICI: Ekonomi hatalarını logs/system.log'a yazar ===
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