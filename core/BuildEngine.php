<?php
// core/BuildEngine.php - NovaSektör Özel Bina Kataloğu, Maliyet Hesabı ve İnşa Başlatma/İptal Motoru

require_once __DIR__ . '/TechShipEngine.php';

class BuildEngine {
    private PDO $pdo;
    private TechShipEngine $techShipEngine;

    public function __construct(PDO $pdo, ?TechShipEngine $techShipEngine = null) {
        $this->pdo            = $pdo;
        $this->techShipEngine = $techShipEngine ?? new TechShipEngine($pdo);
    }

    public function getBuildingCatalog(): array {
        $catalog = [
            // --- ÜRETİM BİNALARI ---
            'metal_mine' => [
                'name' => 'Metal Madeni', 'category' => 'production', 'img' => 'metal_mine.png',
                'desc' => 'Gezegen kabuğundan ham metal cevheri çıkarır.',
                'base_m' => 60, 'base_c' => 15, 'base_s' => 0, 'factor' => 1.5, 'base_time' => 15, 'energy' => 10
            ],
            'carbon_mine' => [
                'name' => 'Karbon Sentezleyicisi', 'category' => 'production', 'img' => 'carbon_mine.png',
                'desc' => 'Atmosferik gazlardan endüstriyel karbon üretir.',
                'base_m' => 48, 'base_c' => 24, 'base_s' => 0, 'factor' => 1.6, 'base_time' => 15, 'energy' => 10
            ],
            'silicon_mine' => [
                'name' => 'Silisyum Ocağı', 'category' => 'production', 'img' => 'silicon_mine.png',
                'desc' => 'Yüksek saflıkta kristal silisyum işler.',
                'base_m' => 225, 'base_c' => 75, 'base_s' => 0, 'factor' => 1.5, 'base_time' => 25, 'energy' => 20
            ],
            'helium_plant' => [
                'name' => 'Helyum-3 Tesisleri', 'category' => 'production', 'img' => 'helium_plant.png',
                'desc' => 'Filo yakıtı ve füzyon reaktörleri için Helyum-3 ayrıştırır.',
                'base_m' => 300, 'base_c' => 150, 'base_s' => 50, 'factor' => 1.5, 'base_time' => 30, 'energy' => 30
            ],

            // --- ENERJİ BİNALARI ---
            'solar_plant' => [
                'name' => 'Güneş Enerjisi Paneli', 'category' => 'energy', 'img' => 'solar_plant.png',
                'desc' => 'Yıldız radyasyonundan temiz koloni enerjisi sağlar.',
                'base_m' => 75, 'base_c' => 30, 'base_s' => 0, 'factor' => 1.5, 'base_time' => 15, 'energy' => 0
            ],
            'fusion_reactor' => [
                'name' => 'Füzyon Reaktörü', 'category' => 'energy', 'img' => 'fusion_reactor.png',
                'desc' => 'Helyum-3 kullanarak yüksek kapasiteli enerji üretir.',
                'base_m' => 900, 'base_c' => 360, 'base_s' => 180, 'factor' => 1.8, 'base_time' => 45, 'energy' => 0
            ],

            // --- DEPO BİNALARI ---
            'metal_storage' => [
                'name' => 'Metal Deposu', 'category' => 'storage', 'img' => 'metal_storage.png',
                'desc' => 'İşlenmiş metal stok kapasitesini artırır.',
                'base_m' => 1000, 'base_c' => 0, 'base_s' => 0, 'factor' => 2.0, 'base_time' => 20, 'energy' => 0
            ],
            'carbon_storage' => [
                'name' => 'Karbon Deposu', 'category' => 'storage', 'img' => 'carbon_storage.png',
                'desc' => 'Sıkıştırılmış karbon tanklarının hacmini genişletir.',
                'base_m' => 1000, 'base_c' => 500, 'base_s' => 0, 'factor' => 2.0, 'base_time' => 20, 'energy' => 0
            ],
            'silicon_storage' => [
                'name' => 'Silisyum Deposu', 'category' => 'storage', 'img' => 'silicon_storage.png',
                'desc' => 'Silisyum kristal depolarını korur ve genişletir.',
                'base_m' => 1000, 'base_c' => 1000, 'base_s' => 500, 'factor' => 2.0, 'base_time' => 25, 'energy' => 0
            ],
            'helium_storage' => [
                'name' => 'Helyum-3 Deposu', 'category' => 'storage', 'img' => 'helium_storage.png',
                'desc' => 'Basınçlı küresel tanklarla Helyum-3 kapasitesini artırır.',
                'base_m' => 1500, 'base_c' => 1000, 'base_s' => 500, 'factor' => 2.0, 'base_time' => 30, 'energy' => 0
            ],

            // --- TESİS & NÜFUS BİNALARI (YAŞAM ALANI DAHİL) ---
            'living_quarters' => [
                'name' => 'Yaşam Alanı', 'category' => 'facility', 'img' => 'living_quarters.png',
                'desc' => 'Koloni nüfus kapasitesini ve iş gücü verimliliğini artırır.',
                'base_m' => 150, 'base_c' => 100, 'base_s' => 50, 'factor' => 1.55, 'base_time' => 20, 'energy' => 5
            ],
            'robot_factory' => [
                'name' => 'Robot Fabrikası', 'category' => 'facility', 'img' => 'robot_factory.png',
                'desc' => 'Otonom inşaat dronları üreterek bina sürelerini kısaltır.',
                'base_m' => 400, 'base_c' => 120, 'base_s' => 200, 'factor' => 2.0, 'base_time' => 30, 'energy' => 0
            ],
            'shipyard' => [
                'name' => 'Uzay Tersanesi', 'category' => 'facility', 'img' => 'shipyard.png',
                'desc' => 'Savaş, kargo ve maden gemilerinin inşasını sağlar.',
                'base_m' => 400, 'base_c' => 200, 'base_s' => 100, 'factor' => 2.0, 'base_time' => 35, 'energy' => 0
            ],
            'research_lab' => [
                'name' => 'Araştırma Laboratuvarı', 'category' => 'facility', 'img' => 'research_lab.png',
                'desc' => 'Yeni teknolojilerin araştırılmasını hızlandırır.',
                'base_m' => 200, 'base_c' => 400, 'base_s' => 200, 'factor' => 2.0, 'base_time' => 30, 'energy' => 0
            ],
            'command_center' => [
                'name' => 'Komuta Merkezi', 'category' => 'facility', 'img' => 'command_center.png',
                'desc' => 'Gezegen lojistiğini ve filo koordinasyonunu yönetir.',
                'base_m' => 500, 'base_c' => 300, 'base_s' => 250, 'factor' => 1.8, 'base_time' => 40, 'energy' => 15
            ],

            // --- SAVUNMA BİNALARI ---
            'sensor_phalanx' => [
                'name' => 'Sensör Falanjı', 'category' => 'defense', 'img' => 'sensor_phalanx.png',
                'desc' => 'Çevre sektörlerdeki düşman filo hareketlerini tarar.',
                'base_m' => 2000, 'base_c' => 4000, 'base_s' => 2000, 'factor' => 2.0, 'base_time' => 50, 'energy' => 25
            ],
            'shield_dome' => [
                'name' => 'Kalkan Kubbesi', 'category' => 'defense', 'img' => 'shield_dome.png',
                'desc' => 'Gezegeni yörünge bombardımanına karşı enerji kalkanıyla korur.',
                'base_m' => 1500, 'base_c' => 1500, 'base_s' => 500, 'factor' => 2.0, 'base_time' => 45, 'energy' => 20
            ],
            'defense_turret' => [
                'name' => 'Savunma Bataryası', 'category' => 'defense', 'img' => 'defense_turret.png',
                'desc' => 'Saldıran düşman gemilerine ağır plazma ateşi açar.',
                'base_m' => 800, 'base_c' => 400, 'base_s' => 200, 'factor' => 1.7, 'base_time' => 30, 'energy' => 10
            ],
        ];

        try {
            $stmt = $this->pdo->prepare("SELECT item_key, data_json FROM game_overrides WHERE category = 'building'");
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

    public function getAllowedKeys(): array {
        $keys = array_keys($this->getBuildingCatalog());
        $keys[] = 'habitat';

        try {
            $dbKeys = $this->pdo->query("SELECT building_key FROM game_buildings")->fetchAll(PDO::FETCH_COLUMN);
            if (is_array($dbKeys)) {
                $keys = array_merge($keys, $dbKeys);
            }
        } catch (Exception $e) {}

        return array_values(array_unique(array_filter($keys)));
    }

    public function getUpgradeCost(string $buildingKey, int $currentLevel, int $robotFactoryLevel = 0, int $nanotechLevel = 0): array {
        $catalog = $this->getBuildingCatalog();
        $b = $catalog[$buildingKey] ?? [
            'base_m' => 200, 'base_c' => 100, 'base_s' => 50, 'factor' => 1.6, 'base_time' => 25
        ];

        $mult = pow($b['factor'], max(0, $currentLevel));
        $speedBonus = 1.0 + ($robotFactoryLevel * 0.12) + ($nanotechLevel * 0.06);
        $duration = max(5, (int)round(($b['base_time'] * $mult) / $speedBonus));

        return [
            'metal'    => (int)floor($b['base_m'] * $mult),
            'carbon'   => (int)floor($b['base_c'] * $mult),
            'silicon'  => (int)floor($b['base_s'] * $mult),
            'duration' => $duration
        ];
    }

    private function getNanotechLevel(int $userId): int {
        try {
            $stmtN = $this->pdo->prepare("SELECT level FROM user_research WHERE user_id = ? AND research_key = 'nanotech' LIMIT 1");
            $stmtN->execute([$userId]);
            return (int)($stmtN->fetchColumn() ?: 0);
        } catch (Exception $e) {
            return 0;
        }
    }

    public function startConstruction(int $planetId, int $userId, string $buildingKey): array {
        $bKey = preg_replace('/[^a-z0-9_]/', '', $buildingKey);
        if (!in_array($bKey, $this->getAllowedKeys(), true)) {
            return ['ok' => false, 'msg' => 'Geçersiz bina türü!'];
        }

        try {
            $cols = $this->pdo->query("SHOW COLUMNS FROM planets")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array($bKey, $cols, true)) {
                $this->pdo->exec("ALTER TABLE planets ADD COLUMN `{$bKey}` INT NOT NULL DEFAULT 0");
            }

            $this->pdo->beginTransaction();

            $maxQueue = $this->techShipEngine->getQueueCapacity($userId);

            $stmtQ = $this->pdo->prepare("SELECT building_key, target_level, end_time FROM building_queue WHERE planet_id = ? ORDER BY end_time ASC, id ASC FOR UPDATE");
            $stmtQ->execute([$planetId]);
            $queueRows = $stmtQ->fetchAll();

            if (count($queueRows) >= $maxQueue) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => "İnşaat kuyruğu dolu (Mevcut sınır: {$maxQueue} sıra)! Merkezi Otomasyon Teknolojisi ile artırabilirsiniz."];
            }

            $stmtP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $planet = $stmtP->fetch();

            if (!$planet) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gezegen bulunamadı!'];
            }

            $nanoLv      = $this->getNanotechLevel($userId);
            $effectiveLv = (int)($planet[$bKey] ?? 0);
            $lastEnd     = 0;
            foreach ($queueRows as $qr) {
                if (($qr['building_key'] ?? '') === $bKey) {
                    $effectiveLv = max($effectiveLv, (int)($qr['target_level'] ?? 0));
                }
                $lastEnd = max($lastEnd, (int)($qr['end_time'] ?? 0));
            }

            $robotLv = (int)($planet['robot_factory'] ?? 0);
            $cost    = $this->getUpgradeCost($bKey, $effectiveLv, $robotLv, $nanoLv);

            if ($planet['metal'] < $cost['metal'] || $planet['carbon'] < $cost['carbon'] || $planet['silicon'] < $cost['silicon']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Yetersiz hammadde!'];
            }

            $this->pdo->prepare("UPDATE planets SET metal = metal - ?, carbon = carbon - ?, silicon = silicon - ? WHERE id = ?")
                ->execute([$cost['metal'], $cost['carbon'], $cost['silicon'], $planetId]);

            $startFrom = max(time(), $lastEnd);
            $endTime   = $startFrom + $cost['duration'];
            $nextLevel = $effectiveLv + 1;

            $this->pdo->prepare("INSERT INTO building_queue (planet_id, building_key, target_level, end_time) VALUES (?, ?, ?, ?)")
                ->execute([$planetId, $bKey, $nextLevel, $endTime]);

            require_once __DIR__ . '/QuestRewardEngine.php';
            (new QuestRewardEngine($this->pdo))->recordProgress($userId, 'daily_build', 1);

            $this->pdo->commit();
            $msg = count($queueRows) > 0
                ? "Seviye {$nextLevel} inşaat kuyruğuna eklendi (" . (count($queueRows) + 1) . "/{$maxQueue})."
                : "Seviye {$nextLevel} inşaat başlatıldı!";
            return ['ok' => true, 'msg' => $msg];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'msg' => 'İnşaat hatası: ' . $e->getMessage()];
        }
    }

    public function cancelConstruction(int $planetId, int $userId, int $queueId): array {
        if ($queueId <= 0) {
            return ['ok' => false, 'msg' => 'Geçersiz kuyruk kaydı!'];
        }

        try {
            $this->pdo->beginTransaction();

            $stmtP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            $planet = $stmtP->fetch();

            if (!$planet) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Gezegen bulunamadı!'];
            }

            $stmtAll = $this->pdo->prepare("SELECT * FROM building_queue WHERE planet_id = ? ORDER BY end_time ASC, id ASC FOR UPDATE");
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
                return ['ok' => false, 'msg' => 'Kuyruk öğesi bulunamadı veya zaten tamamlandı!'];
            }

            $bKey       = (string)$targetRow['building_key'];
            $targetLv   = max(1, (int)$targetRow['target_level']);
            $prevLv     = $targetLv - 1;
            $robotLv    = (int)($planet['robot_factory'] ?? 0);
            $nanoLv     = $this->getNanotechLevel($userId);
            $cost       = $this->getUpgradeCost($bKey, $prevLv, $robotLv, $nanoLv);
            $now        = time();

            $prevEnd    = ($targetIdx > 0) ? (int)$rows[$targetIdx - 1]['end_time'] : $now;
            $effStart   = max($now, $prevEnd);
            $oldEnd     = (int)$targetRow['end_time'];
            $shiftDelta = max(0, $oldEnd - $effStart);

            $this->pdo->prepare("DELETE FROM building_queue WHERE id = ? AND planet_id = ?")->execute([$queueId, $planetId]);

            if ($shiftDelta > 0) {
                for ($i = $targetIdx + 1; $i < count($rows); $i++) {
                    $subId  = (int)$rows[$i]['id'];
                    $newEnd = max($now, (int)$rows[$i]['end_time'] - $shiftDelta);
                    $this->pdo->prepare("UPDATE building_queue SET end_time = ? WHERE id = ?")->execute([$newEnd, $subId]);
                }
            }

            $this->pdo->prepare("UPDATE planets SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ? WHERE id = ?")
                ->execute([$cost['metal'], $cost['carbon'], $cost['silicon'], $planetId]);

            $this->pdo->commit();

            $catalog = $this->getBuildingCatalog();
            $bName   = $catalog[$bKey]['name'] ?? $bKey;
            return ['ok' => true, 'msg' => "{$bName} (Sv.{$targetLv}) iptal edildi ve kaynaklar iade edildi."];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'msg' => 'İptal işlemi sırasında hata oluştu.'];
        }
    }
}