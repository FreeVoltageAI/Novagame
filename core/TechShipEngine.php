<?php
// core/TechShipEngine.php - NovaSektör v2 Araştırma Ağacı (15 Teknoloji) ve Tersane Gemi Üretim Motoru (14 Gemi)

class TechShipEngine {
    private PDO $pdo;
    public const MAX_AUTOMATION_LEVEL = 10;
    public const MAX_QUEUE_CAP        = 10;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getResearchCatalog(): array {
        $catalog = [
            'energy_tech' => [
                'name' => 'Enerji Teknolojisi', 'category' => 'energy', 'img' => 'energy_tech.png',
                'desc' => 'Güneş panelleri ve füzyon reaktörlerinin enerji verimliliğini artırır (+%6/sv).',
                'base_m' => 150, 'base_c' => 300, 'base_s' => 150, 'factor' => 1.85, 'base_time' => 25, 'req_lab' => 1
            ],
            'mining_tech' => [
                'name' => 'Derin Madencilik Teknolojisi', 'category' => 'economy', 'img' => 'mining_tech.png',
                'desc' => 'Plazma sondaj başlıklarıyla Metal, Karbon ve Silisyum saatlik üretimini artırır (+%5/sv).',
                'base_m' => 350, 'base_c' => 250, 'base_s' => 150, 'factor' => 1.80, 'base_time' => 35, 'req_lab' => 2
            ],
            'fuel_tech' => [
                'name' => 'Plazma Yakıt Rafinasyonu', 'category' => 'economy', 'img' => 'fuel_tech.png',
                'desc' => 'Helyum-3 üretimini (+%8/sv) artırır ve filo seferlerinin yakıt tüketimini (-%3/sv) düşürür.',
                'base_m' => 500, 'base_c' => 600, 'base_s' => 400, 'factor' => 1.85, 'base_time' => 45, 'req_lab' => 3
            ],
            'logistics_tech' => [
                'name' => 'Hiper-Depolama & Lojistik', 'category' => 'economy', 'img' => 'logistics_tech.png',
                'desc' => 'Uzay sıkıştırma konteynerleriyle tüm gemilerin kargo/maden kapasitesini artırır (+%10/sv).',
                'base_m' => 400, 'base_c' => 500, 'base_s' => 250, 'factor' => 1.85, 'base_time' => 35, 'req_lab' => 2
            ],
            'laser_tech' => [
                'name' => 'Lazer Teknolojisi', 'category' => 'combat', 'img' => 'laser_tech.png',
                'desc' => 'Yüksek enerjili odaklanmış ışın silahlarıyla filo saldırı gücünü artırır (+%10/sv).',
                'base_m' => 200, 'base_c' => 100, 'base_s' => 0, 'factor' => 2.0, 'base_time' => 25, 'req_lab' => 1
            ],
            'plasma_tech' => [
                'name' => 'Plazma Silah Sistemleri', 'category' => 'combat', 'img' => 'plasma_tech.png',
                'desc' => 'Aşırı ısıtılmış plazma başlıklarıyla filo toplam ateş gücüne ekstra çarpan ekler (+%6/sv).',
                'base_m' => 1200, 'base_c' => 1800, 'base_s' => 800, 'factor' => 2.0, 'base_time' => 65, 'req_lab' => 4
            ],
            'shield_tech' => [
                'name' => 'Kalkan Teknolojisi', 'category' => 'combat', 'img' => 'shield_tech.png',
                'desc' => 'Gemilerin ve gezegen kubbelerinin enerji kalkanı direncini güçlendirir (+%10/sv).',
                'base_m' => 200, 'base_c' => 300, 'base_s' => 100, 'factor' => 2.0, 'base_time' => 30, 'req_lab' => 2
            ],
            'armor_tech' => [
                'name' => 'Zırh Teknolojisi', 'category' => 'combat', 'img' => 'armor_tech.png',
                'desc' => 'Özel titanyum-karbon alaşımlarıyla gövde dayanıklılığını artırır (+%10/sv).',
                'base_m' => 400, 'base_c' => 100, 'base_s' => 0, 'factor' => 2.0, 'base_time' => 25, 'req_lab' => 1
            ],
            'impulse_drive' => [
                'name' => 'İtki Sürücüsü', 'category' => 'propulsion', 'img' => 'impulse_drive.png',
                'desc' => 'Sistem içi filo uçuş hızını %3 artırır ve manevra kabiliyeti kazandırır (+%3/sv).',
                'base_m' => 300, 'base_c' => 400, 'base_s' => 150, 'factor' => 2.0, 'base_time' => 35, 'req_lab' => 2
            ],
            'hyperspace_drive' => [
                'name' => 'Hiperuzay Sürücüsü', 'category' => 'propulsion', 'img' => 'hyperspace_drive.png',
                'desc' => 'Uzay-zaman bükümü ile galaksiler arası sefer sürelerini kısaltır (+%4/sv).',
                'base_m' => 1000, 'base_c' => 2000, 'base_s' => 1000, 'factor' => 2.0, 'base_time' => 60, 'req_lab' => 4
            ],
            'computer_tech' => [
                'name' => 'Kuantum Bilgisayar Ağı', 'category' => 'intel', 'img' => 'computer_tech.png',
                'desc' => 'Aynı anda uzayda yönetilebilen maksimum aktif filo seferi sınırını artırır (+1 filo/sv).',
                'base_m' => 150, 'base_c' => 450, 'base_s' => 300, 'factor' => 1.90, 'base_time' => 30, 'req_lab' => 1
            ],
            'espionage_tech' => [
                'name' => 'Casusluk Teknolojisi', 'category' => 'intel', 'img' => 'espionage_tech.png',
                'desc' => 'Casus sondalarının rakip gezegenlerden topladığı istihbarat detayını artırır.',
                'base_m' => 200, 'base_c' => 500, 'base_s' => 200, 'factor' => 2.0, 'base_time' => 30, 'req_lab' => 2
            ],
            'astrophysics' => [
                'name' => 'Astrofizik', 'category' => 'expansion', 'img' => 'astrophysics.png',
                'desc' => 'Yeni koloni kurma sınırını artırır ve derin uzay madenciliğini geliştirir.',
                'base_m' => 1500, 'base_c' => 2000, 'base_s' => 1500, 'factor' => 1.85, 'base_time' => 75, 'req_lab' => 3
            ],
            'nanotech' => [
                'name' => 'Nanoteknoloji', 'category' => 'expansion', 'img' => 'nanotech.png',
                'desc' => 'Mikroskobik montaj robotlarıyla tüm bina ve tersane üretim sürelerini hızlandırır (+%6/sv).',
                'base_m' => 2500, 'base_c' => 2500, 'base_s' => 2000, 'factor' => 2.0, 'base_time' => 90, 'req_lab' => 5
            ],
            'automation_tech' => [
                'name' => 'Merkezi Otomasyon Teknolojisi', 'category' => 'expansion', 'img' => 'automation_tech.png',
                'desc' => 'Bina, araştırma ve tersane kuyruk kapasitesini seviyesi kadar artırır (Maks. Sv.10 = 10 sıra).',
                'base_m' => 600, 'base_c' => 800, 'base_s' => 450, 'factor' => 1.95, 'base_time' => 40, 'req_lab' => 2
            ],
        ];

        try {
            $stmt = $this->pdo->prepare("SELECT item_key, data_json FROM game_overrides WHERE category = 'research'");
            $stmt->execute();
            foreach ($stmt->fetchAll() as $row) {
                $k  = $row['item_key'];
                $ov = json_decode((string)$row['data_json'], true);
                if (isset($catalog[$k]) && is_array($ov)) {
                    $catalog[$k] = array_merge($catalog[$k], $ov);
                }
            }
        } catch (Exception $e) {}

        return $catalog;
    }

    public function getQueueCapacity(int $userId): int {
        $techs  = $this->getUserResearches($userId);
        $autoLv = max(0, min(self::MAX_AUTOMATION_LEVEL, (int)($techs['automation_tech'] ?? 0)));
        if ($autoLv <= 0) {
            return 1;
        }
        return min(self::MAX_QUEUE_CAP, $autoLv);
    }

    public function getShipCatalog(): array {
        $catalog = [
            'light_fighter' => [
                'name' => 'Hafif Avcı', 'role' => 'combat', 'img' => 'light_fighter.png',
                'desc' => 'Hızlı ve çevik önleme gemisi. Kalabalık filolarda etkili ateş gücü sağlar.',
                'metal' => 300, 'carbon' => 100, 'silicon' => 0, 'time' => 12,
                'att' => 50, 'def' => 20, 'cargo' => 50, 'fuel' => 10, 'speed' => 5200, 'req_shipyard' => 1
            ],
            'heavy_fighter' => [
                'name' => 'Ağır Avcı', 'role' => 'combat', 'img' => 'heavy_fighter.png',
                'desc' => 'Güçlendirilmiş zırh ve çift plazma topuna sahip taarruz gemisi.',
                'metal' => 600, 'carbon' => 300, 'silicon' => 100, 'time' => 22,
                'att' => 150, 'def' => 75, 'cargo' => 100, 'fuel' => 25, 'speed' => 4000, 'req_shipyard' => 2
            ],
            'interceptor' => [
                'name' => 'Önleme Fırkateyni', 'role' => 'combat', 'img' => 'interceptor.png',
                'desc' => 'Düşük yakıt tüketimli yüksek hızlı baskın ve korsan avcısı gemi.',
                'metal' => 1100, 'carbon' => 500, 'silicon' => 200, 'time' => 30,
                'att' => 280, 'def' => 120, 'cargo' => 150, 'fuel' => 20, 'speed' => 5600, 'req_shipyard' => 3
            ],
            'cruiser' => [
                'name' => 'Kruvazör', 'role' => 'combat', 'img' => 'cruiser.png',
                'desc' => 'Orta ölçekli savaş gemisi. Gezegen savunma bataryalarına karşı etkilidir.',
                'metal' => 2000, 'carbon' => 700, 'silicon' => 300, 'time' => 45,
                'att' => 450, 'def' => 220, 'cargo' => 400, 'fuel' => 80, 'speed' => 3200, 'req_shipyard' => 4
            ],
            'bomber' => [
                'name' => 'Plazma Bombardıman Gemisi', 'role' => 'combat', 'img' => 'bomber.png',
                'desc' => 'Gezegen savunma bataryaları ve kalkan kubbelerine +%40 kuşatma hasarı verir.',
                'metal' => 3200, 'carbon' => 1600, 'silicon' => 800, 'time' => 60,
                'att' => 850, 'def' => 320, 'cargo' => 500, 'fuel' => 140, 'speed' => 2200, 'req_shipyard' => 5
            ],
            'battleship' => [
                'name' => 'Komuta Zırhlısı', 'role' => 'combat', 'img' => 'battleship.png',
                'desc' => 'Ağır kalkan ve yüksek ateş gücüne sahip filo amiral gemisi.',
                'metal' => 4500, 'carbon' => 1800, 'silicon' => 900, 'time' => 80,
                'att' => 1200, 'def' => 650, 'cargo' => 1000, 'fuel' => 200, 'speed' => 2400, 'req_shipyard' => 6
            ],
            'destroyer' => [
                'name' => 'Ağır Muhrip', 'role' => 'combat', 'img' => 'destroyer.png',
                'desc' => 'Çift iyon topu ve kalın titanyum zırhıyla büyük savaş gemilerini avlar.',
                'metal' => 8500, 'carbon' => 4200, 'silicon' => 2100, 'time' => 120,
                'att' => 2400, 'def' => 1400, 'cargo' => 1500, 'fuel' => 380, 'speed' => 1800, 'req_shipyard' => 7
            ],
            'dreadnought' => [
                'name' => 'Titan Dreadnought', 'role' => 'combat', 'img' => 'dreadnought.png',
                'desc' => 'Sektör hakimiyeti için inşa edilmiş devasa yörünge savaş istasyonu sınıfı.',
                'metal' => 22000, 'carbon' => 12000, 'silicon' => 6500, 'time' => 240,
                'att' => 6500, 'def' => 4200, 'cargo' => 5000, 'fuel' => 950, 'speed' => 1100, 'req_shipyard' => 9
            ],
            'small_cargo' => [
                'name' => 'Küçük Kargo Gemisi', 'role' => 'transport', 'img' => 'small_cargo.png',
                'desc' => 'Koloniler arası hızlı hammadde taşımacılığı için hafif nakliye gemisi.',
                'metal' => 200, 'carbon' => 200, 'silicon' => 0, 'time' => 15,
                'att' => 5, 'def' => 15, 'cargo' => 5000, 'fuel' => 15, 'speed' => 2800, 'req_shipyard' => 1
            ],
            'large_cargo' => [
                'name' => 'Büyük Kargo Gemisi', 'role' => 'transport', 'img' => 'large_cargo.png',
                'desc' => 'Yüksek tonajlı maden ve savaş ganimeti taşıyabilen dev nakliye gemisi.',
                'metal' => 600, 'carbon' => 600, 'silicon' => 150, 'time' => 30,
                'att' => 10, 'def' => 40, 'cargo' => 25000, 'fuel' => 40, 'speed' => 1600, 'req_shipyard' => 3
            ],
            'mining_vessel' => [
                'name' => 'Asteroid Maden Gemisi', 'role' => 'mining', 'img' => 'mining_vessel.png',
                'desc' => 'Plazma delicilerle asteroid kuşaklarından hammadde çıkarır.',
                'metal' => 800, 'carbon' => 400, 'silicon' => 250, 'time' => 35,
                'att' => 15, 'def' => 50, 'cargo' => 12000, 'fuel' => 35, 'speed' => 1900, 'req_shipyard' => 2
            ],
            'heavy_miner' => [
                'name' => 'Endüstriyel Sondaj Gemisi', 'role' => 'mining', 'img' => 'heavy_miner.png',
                'desc' => 'Ağır lazer kırıcıları ve dev cevher ambarıyla yüksek verimli derin uzay madencisi.',
                'metal' => 2800, 'carbon' => 1600, 'silicon' => 900, 'time' => 65,
                'att' => 40, 'def' => 180, 'cargo' => 45000, 'fuel' => 95, 'speed' => 1200, 'req_shipyard' => 5
            ],
            'espionage_probe' => [
                'name' => 'Casus Sondası', 'role' => 'espionage', 'img' => 'espionage_probe.png',
                'desc' => 'İnsansız ultra hızlı keşif aracı. Düşman üslerinden rapor toplar.',
                'metal' => 0, 'carbon' => 100, 'silicon' => 150, 'time' => 8,
                'att' => 0, 'def' => 2, 'cargo' => 5, 'fuel' => 5, 'speed' => 12000, 'req_shipyard' => 1
            ],
            'colony_ship' => [
                'name' => 'Koloni Gemisi', 'role' => 'colonize', 'img' => 'colony_ship.png',
                'desc' => 'Boş gezegenlere iniş yaparak yeni bir koloni üssü kurar (Tek kullanımlık).',
                'metal' => 2500, 'carbon' => 2500, 'silicon' => 1500, 'time' => 90,
                'att' => 20, 'def' => 150, 'cargo' => 7500, 'fuel' => 250, 'speed' => 1400, 'req_shipyard' => 4
            ],
        ];

        try {
            $stmt = $this->pdo->prepare("SELECT item_key, data_json FROM game_overrides WHERE category = 'ship'");
            $stmt->execute();
            foreach ($stmt->fetchAll() as $row) {
                $k  = $row['item_key'];
                $ov = json_decode((string)$row['data_json'], true);
                if (isset($catalog[$k]) && is_array($ov)) {
                    $catalog[$k] = array_merge($catalog[$k], $ov);
                }
            }
        } catch (Exception $e) {}

        return $catalog;
    }

    public function getUserResearches(int $userId): array {
        $levels = [];
        foreach (array_keys($this->getResearchCatalog()) as $key) {
            $levels[$key] = 0;
        }

        try {
            $stmt = $this->pdo->prepare("SELECT research_key, level FROM user_research WHERE user_id = ?");
            $stmt->execute([$userId]);
            foreach ($stmt->fetchAll() as $row) {
                $rKey = (string)$row['research_key'];
                $lv   = (int)$row['level'];
                if ($rKey === 'automation_tech') {
                    $lv = min(self::MAX_AUTOMATION_LEVEL, $lv);
                }
                $levels[$rKey] = $lv;
            }
        } catch (Exception $e) {
            $this->logError("getUserResearches Hatası: " . $e->getMessage());
        }

        return $levels;
    }

    public function getResearchCost(string $researchKey, int $currentLevel, int $labLevel = 1): array {
        $catalog = $this->getResearchCatalog();
        $r = $catalog[$researchKey] ?? [
            'base_m' => 300, 'base_c' => 300, 'base_s' => 100, 'factor' => 2.0, 'base_time' => 30
        ];

        $mult     = pow($r['factor'], max(0, $currentLevel));
        $labSpeed = 1.0 + (max(0, $labLevel - 1) * 0.15);
        $duration = max(5, (int)round(($r['base_time'] * $mult) / $labSpeed));

        return [
            'metal'    => (int)floor($r['base_m'] * $mult),
            'carbon'   => (int)floor($r['base_c'] * $mult),
            'silicon'  => (int)floor($r['base_s'] * $mult),
            'duration' => $duration
        ];
    }

    public function startResearch(int $userId, int $planetId, string $researchKey): array {
        $catalog = $this->getResearchCatalog();
        if (!isset($catalog[$researchKey])) {
            return ['ok' => false, 'msg' => 'Geçersiz teknoloji türü!'];
        }

        $spec = $catalog[$researchKey];

        try {
            $this->pdo->beginTransaction();

            $maxQueue = $this->getQueueCapacity($userId);

            $stmtQ = $this->pdo->prepare("SELECT research_key, target_level, end_time FROM research_queue WHERE user_id = ? ORDER BY end_time ASC, id ASC FOR UPDATE");
            $stmtQ->execute([$userId]);
            $queueRows = $stmtQ->fetchAll();

            if (count($queueRows) >= $maxQueue) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => "Araştırma kuyruğu dolu (Mevcut sınır: {$maxQueue} sıra)! Merkezi Otomasyon Teknolojisi ile artırabilirsiniz."];
            }

            $stmtP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $planet = $stmtP->fetch();

            if (!$planet) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gezegen bulunamadı!'];
            }

            $labLv = (int)($planet['research_lab'] ?? 0);
            if ($labLv < $spec['req_lab']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => "Bu teknoloji için Araştırma Laboratuvarı Seviye {$spec['req_lab']} gerekli!"];
            }

            $userTechs   = $this->getUserResearches($userId);
            $effectiveLv = (int)($userTechs[$researchKey] ?? 0);
            $lastEnd     = 0;

            foreach ($queueRows as $qr) {
                if (($qr['research_key'] ?? '') === $researchKey) {
                    $effectiveLv = max($effectiveLv, (int)($qr['target_level'] ?? 0));
                }
                $lastEnd = max($lastEnd, (int)($qr['end_time'] ?? 0));
            }

            if ($researchKey === 'automation_tech' && $effectiveLv >= self::MAX_AUTOMATION_LEVEL) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Merkezi Otomasyon Teknolojisi maksimum Seviye ' . self::MAX_AUTOMATION_LEVEL . ' (10 sıra kapasitesi) seviyesinde!'];
            }

            $cost = $this->getResearchCost($researchKey, $effectiveLv, $labLv);

            if ($planet['metal'] < $cost['metal'] || $planet['carbon'] < $cost['carbon'] || $planet['silicon'] < $cost['silicon']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Araştırma için hammadde yetersiz!'];
            }

            $this->pdo->prepare("UPDATE planets SET metal = metal - ?, carbon = carbon - ?, silicon = silicon - ? WHERE id = ?")
                ->execute([$cost['metal'], $cost['carbon'], $cost['silicon'], $planetId]);

            $startFrom = max(time(), $lastEnd);
            $endTime   = $startFrom + $cost['duration'];
            $nextLevel = $effectiveLv + 1;

            $this->pdo->prepare("INSERT INTO research_queue (user_id, research_key, target_level, end_time) VALUES (?, ?, ?, ?)")
                ->execute([$userId, $researchKey, $nextLevel, $endTime]);

            $this->pdo->commit();
            $msg = count($queueRows) > 0
                ? "{$spec['name']} (Seviye {$nextLevel}) araştırma kuyruğuna eklendi (" . (count($queueRows) + 1) . "/{$maxQueue})."
                : "{$spec['name']} (Seviye {$nextLevel}) araştırması başlatıldı!";
            return ['ok' => true, 'msg' => $msg];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("startResearch Hatası: " . $e->getMessage());
            return ['ok' => false, 'msg' => 'Araştırma başlatılırken hata oluştu.'];
        }
    }

    public function cancelResearchQueue(int $userId, int $planetId, int $queueId): array {
        if ($queueId <= 0) {
            return ['ok' => false, 'msg' => 'Geçersiz araştırma kuyruk kaydı!'];
        }

        $catalog = $this->getResearchCatalog();

        try {
            $this->pdo->beginTransaction();

            $stmtP = $this->pdo->prepare("SELECT id, research_lab FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $planet = $stmtP->fetch();

            if (!$planet) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gezegen bulunamadı!'];
            }

            $stmtAll = $this->pdo->prepare("SELECT * FROM research_queue WHERE user_id = ? ORDER BY end_time ASC, id ASC FOR UPDATE");
            $stmtAll->execute([$userId]);
            $rows = $stmtAll->fetchAll();

            $targetRow = null;
            $targetIdx = -1;
            foreach ($rows as $idx => $r) {
                if ((int)$r['id'] === $queueId) {
                    $targetRow = $r;
                    $targetIdx = $idx;
                    break;
                }
            }

            if (!$targetRow) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Araştırma kuyruk öğesi bulunamadı veya zaten tamamlandı!'];
            }

            $rKey       = (string)$targetRow['research_key'];
            $targetLv   = max(1, (int)$targetRow['target_level']);
            $prevLv     = $targetLv - 1;
            $labLv      = max(1, (int)($planet['research_lab'] ?? 1));
            $cost       = $this->getResearchCost($rKey, $prevLv, $labLv);
            $now        = time();

            $prevEnd    = ($targetIdx > 0) ? (int)$rows[$targetIdx - 1]['end_time'] : $now;
            $effStart   = max($now, $prevEnd);
            $oldEnd     = (int)$targetRow['end_time'];
            $shiftDelta = max(0, $oldEnd - $effStart);

            $this->pdo->prepare("DELETE FROM research_queue WHERE id = ? AND user_id = ?")->execute([$queueId, $userId]);

            if ($shiftDelta > 0) {
                for ($i = $targetIdx + 1; $i < count($rows); $i++) {
                    $subId  = (int)$rows[$i]['id'];
                    $newEnd = max($now, (int)$rows[$i]['end_time'] - $shiftDelta);
                    $this->pdo->prepare("UPDATE research_queue SET end_time = ? WHERE id = ?")->execute([$newEnd, $subId]);
                }
            }

            $this->pdo->prepare("UPDATE planets SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ? WHERE id = ?")
                ->execute([$cost['metal'], $cost['carbon'], $cost['silicon'], $planetId]);

            $this->pdo->commit();

            $rName = $catalog[$rKey]['name'] ?? $rKey;
            return ['ok' => true, 'msg' => "{$rName} (Sv.{$targetLv}) araştırması iptal edildi ve kaynaklar iade edildi."];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("cancelResearchQueue Hatası: " . $e->getMessage());
            return ['ok' => false, 'msg' => 'Araştırma iptal edilirken hata oluştu.'];
        }
    }

    public function buildShips(int $planetId, int $userId, string $shipKey, int $quantity): array {
        $catalog = $this->getShipCatalog();
        $qty = max(1, min(10000, $quantity));

        if (!isset($catalog[$shipKey])) {
            return ['ok' => false, 'msg' => 'Geçersiz gemi sınıfı!'];
        }

        $ship = $catalog[$shipKey];

        try {
            $this->pdo->beginTransaction();

            $maxQueue = $this->getQueueCapacity($userId);
            $qCols    = $this->pdo->query("SHOW COLUMNS FROM shipyard_queue")->fetchAll(PDO::FETCH_COLUMN);
            $hasPrio  = in_array('priority', $qCols, true);
            $hasStart = in_array('start_time', $qCols, true);

            $stmtQ = $this->pdo->prepare("SELECT COUNT(*) FROM shipyard_queue WHERE planet_id = ?");
            $stmtQ->execute([$planetId]);
            $currentQueueCount = (int)$stmtQ->fetchColumn();
            if ($currentQueueCount >= $maxQueue) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => "Tersane kuyruğu dolu (Mevcut sınır: {$maxQueue} sıra)! Merkezi Otomasyon Teknolojisi ile artırabilirsiniz."];
            }

            $stmtP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $planet = $stmtP->fetch();

            if (!$planet) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gezegen bulunamadı!'];
            }

            $shipyardLv = (int)($planet['shipyard'] ?? 0);
            if ($shipyardLv < $ship['req_shipyard']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => "Bu gemi için Uzay Tersanesi Seviye {$ship['req_shipyard']} gerekli!"];
            }

            $totM = $ship['metal']   * $qty;
            $totC = $ship['carbon']  * $qty;
            $totS = $ship['silicon'] * $qty;

            if ($planet['metal'] < $totM || $planet['carbon'] < $totC || $planet['silicon'] < $totS) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gemi üretimi için hammadde yetersiz!'];
            }

            $techs     = $this->getUserResearches($userId);
            $nanoBonus = ($techs['nanotech'] ?? 0) * 0.06;
            $speedMult = 1.0 + (max(0, $shipyardLv - 1) * 0.12) + $nanoBonus;
            $unitTime  = max(2, (int)round($ship['time'] / $speedMult));
            $totalTime = $unitTime * $qty;

            $prioSql = $hasPrio ? ", COALESCE(MAX(priority), 0) AS max_prio" : "";
            $stmtLast = $this->pdo->prepare("SELECT MAX(end_time) AS max_end{$prioSql} FROM shipyard_queue WHERE planet_id = ?");
            $stmtLast->execute([$planetId]);
            $lastRow = $stmtLast->fetch();

            $lastEnd   = (int)($lastRow['max_end'] ?? 0);
            $nextPrio  = (int)($lastRow['max_prio'] ?? 0) + 1;
            $startFrom = max(time(), $lastEnd);
            $endTime   = $startFrom + $totalTime;

            $this->pdo->prepare("UPDATE planets SET metal = metal - ?, carbon = carbon - ?, silicon = silicon - ? WHERE id = ?")
                ->execute([$totM, $totC, $totS, $planetId]);

            if ($hasPrio && $hasStart) {
                $this->pdo->prepare("INSERT INTO shipyard_queue (planet_id, priority, ship_key, quantity, start_time, end_time) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$planetId, $nextPrio, $shipKey, $qty, $startFrom, $endTime]);
            } elseif ($hasPrio) {
                $this->pdo->prepare("INSERT INTO shipyard_queue (planet_id, priority, ship_key, quantity, end_time) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$planetId, $nextPrio, $shipKey, $qty, $endTime]);
            } elseif ($hasStart) {
                $this->pdo->prepare("INSERT INTO shipyard_queue (planet_id, ship_key, quantity, start_time, end_time) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$planetId, $shipKey, $qty, $startFrom, $endTime]);
            } else {
                $this->pdo->prepare("INSERT INTO shipyard_queue (planet_id, ship_key, quantity, end_time) VALUES (?, ?, ?, ?)")
                    ->execute([$planetId, $shipKey, $qty, $endTime]);
            }

            require_once __DIR__ . '/QuestRewardEngine.php';
            (new QuestRewardEngine($this->pdo))->recordProgress($userId, 'daily_ship', $qty);

            $this->pdo->commit();
            return ['ok' => true, 'msg' => "{$qty}x {$ship['name']} üretim kuyruğuna eklendi (" . ($currentQueueCount + 1) . "/{$maxQueue})."];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("buildShips Hatası: " . $e->getMessage());
            return ['ok' => false, 'msg' => 'Tersane üretim emri verilemedi.'];
        }
    }

    public function cancelShipyardQueue(int $planetId, int $userId, int $queueId): array {
        if ($queueId <= 0) {
            return ['ok' => false, 'msg' => 'Geçersiz tersane kuyruk kaydı!'];
        }

        $catalog = $this->getShipCatalog();

        try {
            $this->pdo->beginTransaction();

            $stmtP = $this->pdo->prepare("SELECT id FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            if (!$stmtP->fetch()) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gezegen bulunamadı!'];
            }

            $qCols   = $this->pdo->query("SHOW COLUMNS FROM shipyard_queue")->fetchAll(PDO::FETCH_COLUMN);
            $orderBy = in_array('priority', $qCols, true) ? "priority ASC, id ASC" : "end_time ASC, id ASC";

            $stmtAll = $this->pdo->prepare("SELECT * FROM shipyard_queue WHERE planet_id = ? ORDER BY {$orderBy} FOR UPDATE");
            $stmtAll->execute([$planetId]);
            $rows = $stmtAll->fetchAll();

            $targetRow = null;
            $targetIdx = -1;
            foreach ($rows as $idx => $r) {
                if ((int)$r['id'] === $queueId) {
                    $targetRow = $r;
                    $targetIdx = $idx;
                    break;
                }
            }

            if (!$targetRow) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Tersane kuyruk öğesi bulunamadı veya üretimi tamamlandı!'];
            }

            $shipKey = (string)$targetRow['ship_key'];
            $qty     = max(1, (int)$targetRow['quantity']);
            $ship    = $catalog[$shipKey] ?? ['name' => $shipKey, 'metal' => 0, 'carbon' => 0, 'silicon' => 0];

            $refundM = (int)($ship['metal'] ?? 0) * $qty;
            $refundC = (int)($ship['carbon'] ?? 0) * $qty;
            $refundS = (int)($ship['silicon'] ?? 0) * $qty;

            $now        = time();
            $prevEnd    = ($targetIdx > 0) ? (int)$rows[$targetIdx - 1]['end_time'] : $now;
            $effStart   = max($now, $prevEnd);
            $oldEnd     = (int)$targetRow['end_time'];
            $shiftDelta = max(0, $oldEnd - $effStart);

            $this->pdo->prepare("DELETE FROM shipyard_queue WHERE id = ? AND planet_id = ?")->execute([$queueId, $planetId]);

            if ($shiftDelta > 0) {
                for ($i = $targetIdx + 1; $i < count($rows); $i++) {
                    $subId  = (int)$rows[$i]['id'];
                    $newEnd = max($now, (int)$rows[$i]['end_time'] - $shiftDelta);
                    $this->pdo->prepare("UPDATE shipyard_queue SET end_time = ? WHERE id = ?")->execute([$newEnd, $subId]);
                }
            }

            $this->pdo->prepare("UPDATE planets SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ? WHERE id = ?")
                ->execute([$refundM, $refundC, $refundS, $planetId]);

            $this->pdo->commit();

            $sName = $ship['name'] ?? $shipKey;
            return ['ok' => true, 'msg' => "{$qty}x {$sName} üretimi iptal edildi ve kaynaklar iade edildi."];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("cancelShipyardQueue Hatası: " . $e->getMessage());
            return ['ok' => false, 'msg' => 'Tersane üretimi iptal edilirken hata oluştu.'];
        }
    }

    public function getCombatMultipliers(int $userId): array {
        $techs = $this->getUserResearches($userId);
        $fuelReduction = min(0.50, ($techs['fuel_tech'] ?? 0) * 0.03);

        return [
            'attack'     => 1.0 + (($techs['laser_tech']  ?? 0) * 0.10) + (($techs['plasma_tech'] ?? 0) * 0.06),
            'shield'     => 1.0 + (($techs['shield_tech'] ?? 0) * 0.10),
            'armor'      => 1.0 + (($techs['armor_tech']  ?? 0) * 0.10),
            'speed'      => 1.0 + (($techs['impulse_drive'] ?? 0) * 0.03) + (($techs['hyperspace_drive'] ?? 0) * 0.04),
            'cargo_mult' => 1.0 + (($techs['logistics_tech'] ?? 0) * 0.10),
            'fuel_mult'  => max(0.50, 1.0 - $fuelReduction),
            'max_fleets' => 2 + ($techs['computer_tech'] ?? 0),
        ];
    }

    private function logError(string $msg): void {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/system.log', date('[Y-m-d H:i:s] ') . $msg . PHP_EOL, FILE_APPEND);
    }
}