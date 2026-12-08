<?php
// core/PirateRaidEngine.php - NovaSektör v2 Günlük Uzay Korsanı Baskın Motoru

require_once __DIR__ . '/EconomyEngine.php';
require_once __DIR__ . '/BuildEngine.php';
require_once __DIR__ . '/TechShipEngine.php';
require_once __DIR__ . '/RankingEngine.php';

class PirateRaidEngine {
    private PDO $pdo;
    private EconomyEngine $economyEngine;
    private BuildEngine $buildEngine;
    private TechShipEngine $techShipEngine;
    private RankingEngine $rankingEngine;

    // Yeni hesapları koruma eşiği (Toplam Komutan Puanı)
    private const MIN_TARGET_SCORE = 15.0;

    // Korsan baskını başarırsa yağmalanacak kaynak oranları (mevcut stokun %12'si)
    private const LOOT_RATE = 0.12;

    // =========================================================================
    // === [__construct] BAŞLANGICI: Motor bağımlılıklarını kurar ===
    // =========================================================================
    public function __construct(
        PDO $pdo,
        ?EconomyEngine $economyEngine = null,
        ?BuildEngine $buildEngine = null,
        ?TechShipEngine $techShipEngine = null,
        ?RankingEngine $rankingEngine = null
    ) {
        $this->pdo            = $pdo;
        $this->economyEngine  = $economyEngine  ?? new EconomyEngine($pdo);
        $this->buildEngine    = $buildEngine    ?? new BuildEngine($pdo);
        $this->techShipEngine = $techShipEngine ?? new TechShipEngine($pdo);
        $this->rankingEngine  = $rankingEngine  ?? new RankingEngine($pdo, $this->buildEngine, $this->techShipEngine);
    }
    // =========================================================================
    // === [__construct] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [ensureRaidSchema] BAŞLANGICI: Günlük korsan baskın kayıt tablosu ===
    // =========================================================================
    public function ensureRaidSchema(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS pirate_daily_raids (
                raid_date DATE NOT NULL PRIMARY KEY,
                target_user_id INT NOT NULL,
                target_planet_id INT NOT NULL,
                pirate_victory TINYINT(1) NOT NULL DEFAULT 0,
                summary_text VARCHAR(255) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
    // =========================================================================
    // === [ensureRaidSchema] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getNextRaidTimestamp] BAŞLANGICI: Sonraki baskın zaman damgası ===
    // =========================================================================
    public function getNextRaidTimestamp(?int $nowTs = null): int {
        $now = $nowTs ?? time();
        $nextMidnight = strtotime('tomorrow 00:00:00', $now);
        if ($nextMidnight === false || $nextMidnight <= $now) {
            return $now + 86400;
        }
        return $nextMidnight;
    }

    public function getRaidCountdownInfo(?int $nowTs = null): array {
        $now    = $nowTs ?? time();
        $nextTs = $this->getNextRaidTimestamp($now);
        $remSec = max(0, $nextTs - $now);

        $hours = intdiv($remSec, 3600);
        $mins  = intdiv($remSec % 3600, 60);
        $secs  = $remSec % 60;

        return [
            'next_raid_ts'      => $nextTs,
            'remaining_seconds' => $remSec,
            'formatted_hms'     => sprintf('%02d:%02d:%02d', $hours, $mins, $secs),
        ];
    }
    // =========================================================================
    // === [getNextRaidTimestamp] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [resolveUsernameColumn] BAŞLANGICI: users tablosundaki isim sütunu ===
    // =========================================================================
    private function resolveUsernameColumn(): ?string {
        try {
            $cols = $this->pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
            foreach (['username', 'user_name', 'name', 'commander_name', 'nick', 'email'] as $candidate) {
                if (in_array($candidate, $cols, true)) {
                    return $candidate;
                }
            }
        } catch (Exception $e) {
            $this->logError("resolveUsernameColumn Hatası: " . $e->getMessage());
        }
        return null;
    }
    // =========================================================================
    // === [resolveUsernameColumn] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getTodaysRaidAnnouncement] BAŞLANGICI: Herkese görünen duyuru ===
    // =========================================================================
    public function getTodaysRaidAnnouncement(?string $dateStr = null, ?int $nowTs = null): ?array {
        $this->ensureRaidSchema();
        $targetDate = $dateStr ?? date('Y-m-d', $nowTs ?? time());
        $countdown  = $this->getRaidCountdownInfo($nowTs);

        try {
            $stmt = $this->pdo->prepare("SELECT * FROM pirate_daily_raids WHERE raid_date = ? LIMIT 1");
            $stmt->execute([$targetDate]);
            $raid = $stmt->fetch();

            if (!$raid) {
                return [
                    'raid_date'         => $targetDate,
                    'target_user_id'    => 0,
                    'target_planet_id'  => 0,
                    'commander_name'    => null,
                    'planet_label'      => null,
                    'pirate_victory'    => false,
                    'summary_text'      => '',
                    'message'           => "🏴‍☠️ KORSAN RADARI: Bugünkü baskın henüz gerçekleşmedi. Sıradaki korsan saldırısına geri sayım aktif.",
                    'next_raid_ts'      => $countdown['next_raid_ts'],
                    'remaining_seconds' => $countdown['remaining_seconds'],
                    'countdown_hms'     => $countdown['formatted_hms'],
                ];
            }

            $uid = (int)($raid['target_user_id'] ?? 0);
            $pid = (int)($raid['target_planet_id'] ?? 0);

            $commanderName = 'Komutan #' . $uid;
            $nameCol = $this->resolveUsernameColumn();
            if ($nameCol !== null && $uid > 0) {
                $stmtU = $this->pdo->prepare("SELECT `{$nameCol}` FROM users WHERE id = ? LIMIT 1");
                $stmtU->execute([$uid]);
                $fetchedName = trim((string)($stmtU->fetchColumn() ?: ''));
                if ($fetchedName !== '') {
                    $commanderName = $fetchedName;
                }
            }

            $planetLabel = 'Bilinmeyen Koloni';
            if ($pid > 0) {
                $stmtP = $this->pdo->prepare("SELECT planet_name, galaxy, system, position FROM planets WHERE id = ? LIMIT 1");
                $stmtP->execute([$pid]);
                $pRow = $stmtP->fetch();
                if ($pRow) {
                    $pName = (string)($pRow['planet_name'] ?? 'Koloni');
                    $g = (int)($pRow['galaxy'] ?? 1);
                    $s = (int)($pRow['system'] ?? 1);
                    $pos = (int)($pRow['position'] ?? 1);
                    $planetLabel = "{$pName} [{$g}:{$s}:{$pos}]";
                }
            }

            $pirateWon = ((int)($raid['pirate_victory'] ?? 0) === 1);
            $message   = $pirateWon
                ? "Korsanlar {$commanderName} komutanın {$planetLabel} kolonisine saldırdı ve baskın başarıyla sonuçlandı!"
                : "Korsanlar {$commanderName} komutanın {$planetLabel} kolonisine saldırdı, ancak savunma korsanları püskürttü!";

            return [
                'raid_date'         => $targetDate,
                'target_user_id'    => $uid,
                'target_planet_id'  => $pid,
                'commander_name'    => $commanderName,
                'planet_label'      => $planetLabel,
                'pirate_victory'    => $pirateWon,
                'summary_text'      => (string)($raid['summary_text'] ?? ''),
                'message'           => $message,
                'next_raid_ts'      => $countdown['next_raid_ts'],
                'remaining_seconds' => $countdown['remaining_seconds'],
                'countdown_hms'     => $countdown['formatted_hms'],
            ];
        } catch (Exception $e) {
            $this->logError("getTodaysRaidAnnouncement Hatası: " . $e->getMessage());
            return null;
        }
    }
    // =========================================================================
    // === [getTodaysRaidAnnouncement] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [processDailyRaid] BAŞLANGICI: Günde 1 baskını kilitli yürütür ===
    // =========================================================================
    public function processDailyRaid(?int $activeUserId = null): ?array {
        $this->ensureRaidSchema();
        $today = date('Y-m-d');

        try {
            $this->pdo->beginTransaction();

            // O gün için baskın zaten işlendiyse tek seferde dön
            $stmtCheck = $this->pdo->prepare("SELECT * FROM pirate_daily_raids WHERE raid_date = ? FOR UPDATE");
            $stmtCheck->execute([$today]);
            $existing = $stmtCheck->fetch();

            if ($existing) {
                $this->pdo->rollBack();
                return $existing;
            }

            // En az 1 gezegeni olan oyuncuları çek
            $stmtUsers = $this->pdo->query("
                SELECT DISTINCT u.id
                FROM users u
                INNER JOIN planets p ON p.user_id = u.id
                ORDER BY u.id ASC
            ");
            $candidateIds = array_map('intval', $stmtUsers->fetchAll(PDO::FETCH_COLUMN));

            if (empty($candidateIds)) {
                $this->pdo->rollBack();
                return null;
            }

            $rankings = $this->rankingEngine->getCommanderRankings(0)['rows'] ?? [];
            $scoreMap = [];
            foreach ($rankings as $r) {
                $scoreMap[(int)$r['user_id']] = (float)($r['total_score'] ?? 0.0);
            }

            // Koruma sınırını geçen aktif oyuncuları filtrele; kimse geçmiyorsa en yüksek puanlıyı seç
            $eligible = [];
            foreach ($candidateIds as $uid) {
                $sc = $scoreMap[$uid] ?? 0.0;
                if ($sc >= self::MIN_TARGET_SCORE) {
                    $eligible[] = ['user_id' => $uid, 'score' => $sc];
                }
            }

            if (empty($eligible)) {
                $fallbackUid = $candidateIds[0];
                $bestScore   = -1.0;
                foreach ($candidateIds as $uid) {
                    $sc = $scoreMap[$uid] ?? 0.0;
                    if ($sc > $bestScore) {
                        $bestScore   = $sc;
                        $fallbackUid = $uid;
                    }
                }
                $eligible[] = ['user_id' => $fallbackUid, 'score' => max(0.0, $bestScore)];
            }

            // Tarihe göre deterministik ve dengeli hedef seçimi
            $seed        = abs(crc32('pirate_raid_' . $today));
            $chosen      = $eligible[$seed % count($eligible)];
            $targetUid   = (int)$chosen['user_id'];
            $targetScore = (float)$chosen['score'];

            // Oyuncunun kolonileri arasından en yüksek toplam kaynağa sahip olanı hedef al
            $stmtPlanets = $this->pdo->prepare("SELECT id FROM planets WHERE user_id = ? FOR UPDATE");
            $stmtPlanets->execute([$targetUid]);
            $planetIds = array_map('intval', $stmtPlanets->fetchAll(PDO::FETCH_COLUMN));

            if (empty($planetIds)) {
                $this->pdo->rollBack();
                return null;
            }

            $bestPlanetId = $planetIds[0];
            $bestWealth   = -1.0;

            foreach ($planetIds as $pid) {
                $pRow = $this->economyEngine->syncPlanetResources($pid);
                if (!$pRow) {
                    continue;
                }
                $wealth = (float)($pRow['metal'] ?? 0)
                        + (float)($pRow['carbon'] ?? 0)
                        + (float)($pRow['silicon'] ?? 0)
                        + ((float)($pRow['helium3'] ?? 0) * 10.0);
                if ($wealth > $bestWealth) {
                    $bestWealth   = $wealth;
                    $bestPlanetId = $pid;
                }
            }

            // Seçilen gezegeni kilitli olarak tekrar oku
            $stmtTargetP = $this->pdo->prepare("SELECT * FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtTargetP->execute([$bestPlanetId, $targetUid]);
            $planet = $stmtTargetP->fetch();

            if (!$planet) {
                $this->pdo->rollBack();
                return null;
            }

            $result = $this->resolveRaidBattle($targetUid, $planet, $targetScore);

            $stmtInsert = $this->pdo->prepare("
                INSERT INTO pirate_daily_raids (raid_date, target_user_id, target_planet_id, pirate_victory, summary_text)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtInsert->execute([
                $today,
                $targetUid,
                (int)$planet['id'],
                $result['pirate_victory'] ? 1 : 0,
                mb_substr($result['summary_text'], 0, 250),
            ]);

            $this->deliverRaidReport($targetUid, $planet, $result);

            $this->pdo->commit();

            return [
                'raid_date'          => $today,
                'target_user_id'     => $targetUid,
                'target_planet_id'   => (int)$planet['id'],
                'pirate_victory'     => $result['pirate_victory'] ? 1 : 0,
                'summary_text'       => $result['summary_text'],
                'is_for_active_user' => ($activeUserId !== null && $activeUserId === $targetUid),
            ];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("processDailyRaid Hatası: " . $e->getMessage());
            return null;
        }
    }
    // =========================================================================
    // === [processDailyRaid] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [resolveRaidBattle] BAŞLANGICI: Filo gücü, kayıplar ve yağma ===
    // =========================================================================
    private function resolveRaidBattle(int $userId, array $planet, float $targetScore): array {
        $planetId    = (int)$planet['id'];
        $shipCatalog = $this->techShipEngine->getShipCatalog();

        // Gezegendeki mevcut savunma/filo gemilerini çek
        $stmtShips = $this->pdo->prepare("SELECT ship_key, quantity FROM planet_ships WHERE planet_id = ? AND quantity > 0 FOR UPDATE");
        $stmtShips->execute([$planetId]);
        $ownedShips = [];
        foreach ($stmtShips->fetchAll() as $row) {
            $ownedShips[(string)$row['ship_key']] = (int)$row['quantity'];
        }

        // Oyuncu filo/savunma gücü
        $playerPower = 15.0; // Temel gezegen garnizon/kalkan payı
        foreach ($ownedShips as $sKey => $qty) {
            $spec = $shipCatalog[$sKey] ?? [];
            $atk  = (float)($spec['attack'] ?? $spec['atk'] ?? 0);
            $shp  = (float)($spec['shield'] ?? $spec['hull'] ?? $spec['hp'] ?? 0);
            $cost = (float)($spec['metal'] ?? 0) + (float)($spec['carbon'] ?? 0) + (float)($spec['silicon'] ?? 0);
            $unitPower = ($atk + $shp) > 0 ? ($atk + $shp * 0.5) : max(10.0, $cost / 250.0);
            $playerPower += ($unitPower * $qty);
        }

        // Korsan filosu gücü oyuncu puanına göre kademelenir (0.65x - 1.15x bandı)
        $scaleFactor = min(1.15, max(0.65, 0.65 + (log10(max(10.0, $targetScore + 10.0)) * 0.16)));
        $piratePower = round((25.0 + ($targetScore * 1.35)) * $scaleFactor, 2);

        // Korsan filosunu temsili gemi sayısına çevir (rapor için)
        $pirateRaiders  = max(1, (int)round($piratePower / 22.0));
        $pirateCruisers = $targetScore >= 120.0 ? max(1, (int)floor($piratePower / 110.0)) : 0;

        $pirateWon = ($piratePower > $playerPower);

        // Kayıp oranları
        $playerLossRate = $pirateWon ? 0.35 : 0.15;
        $pirateLossRate = $pirateWon ? 0.15 : 0.45;

        $lostShips = [];
        foreach ($ownedShips as $sKey => $qty) {
            $lost = (int)floor($qty * $playerLossRate);
            if ($qty > 0 && $pirateWon && $lost < 1) {
                $lost = 1;
            }
            $lost = min($qty, max(0, $lost));
            if ($lost > 0) {
                $lostShips[$sKey] = $lost;
                $newQty = $qty - $lost;
                if ($newQty > 0) {
                    $stmtU = $this->pdo->prepare("UPDATE planet_ships SET quantity = ? WHERE planet_id = ? AND ship_key = ?");
                    $stmtU->execute([$newQty, $planetId, $sKey]);
                } else {
                    $stmtD = $this->pdo->prepare("DELETE FROM planet_ships WHERE planet_id = ? AND ship_key = ?");
                    $stmtD->execute([$planetId, $sKey]);
                }
            }
        }

        $looted = ['metal' => 0, 'carbon' => 0, 'silicon' => 0, 'helium3' => 0];
        $reward = ['metal' => 0, 'carbon' => 0, 'silicon' => 0, 'helium3' => 0];
        $caps   = $this->economyEngine->getStorageCapacities($planet);

        if ($pirateWon) {
            // Korsan galibiyeti: kaynakların %12'si yağmalanır (en az koruma payı bırakılır)
            foreach (['metal', 'carbon', 'silicon', 'helium3'] as $resKey) {
                $curVal    = (float)($planet[$resKey] ?? 0);
                $protect   = ($resKey === 'helium3') ? 25.0 : 100.0;
                $stealable = max(0.0, $curVal - $protect);
                $taken     = (int)floor($stealable * self::LOOT_RATE);
                if ($taken > 0) {
                    $looted[$resKey] = $taken;
                    $stmtR = $this->pdo->prepare("UPDATE planets SET `{$resKey}` = GREATEST(0, `{$resKey}` - ?) WHERE id = ?");
                    $stmtR->execute([$taken, $planetId]);
                }
            }
            $summaryText = "Korsan baskını {$planet['planet_name']} kolonisine zarar verdi ({$looted['metal']} M / {$looted['carbon']} K / {$looted['silicon']} S / {$looted['helium3']} H3 yağma).";
        } else {
            // Oyuncu savunması kazandı: korsan enkazından/ganimetinden depo sınırına kadar ödül verilir
            $reward = [
                'metal'   => (int)round(400 * $scaleFactor),
                'carbon'  => (int)round(200 * $scaleFactor),
                'silicon' => (int)round(100 * $scaleFactor),
                'helium3' => (int)round(25 * $scaleFactor),
            ];
            foreach ($reward as $resKey => $amt) {
                $cap = (float)($caps[$resKey] ?? PHP_FLOAT_MAX);
                if ($amt > 0) {
                    $stmtG = $this->pdo->prepare("UPDATE planets SET `{$resKey}` = LEAST(?, `{$resKey}` + ?) WHERE id = ?");
                    $stmtG->execute([$cap, $amt, $planetId]);
                }
            }
            $summaryText = "Baskın {$planet['planet_name']} savunması tarafından püskürtüldü! Enkaz ganimeti gezegene götürüldü";
        }

        return [
            'pirate_victory'  => $pirateWon,
            'player_power'    => round($playerPower, 1),
            'pirate_power'    => round($piratePower, 1),
            'pirate_raiders'  => $pirateRaiders,
            'pirate_cruisers' => $pirateCruisers,
            'pirate_loss_pct' => (int)round($pirateLossRate * 100),
            'player_loss_pct' => (int)round($playerLossRate * 100),
            'lost_ships'      => $lostShips,
            'ship_catalog'    => $shipCatalog,
            'looted'          => $looted,
            'reward'          => $reward,
            'summary_text'    => $summaryText,
        ];
    }
    // =========================================================================
    // === [resolveRaidBattle] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [deliverRaidReport] BAŞLANGICI: messages tablosuna rapor yazar ===
    // =========================================================================
    private function deliverRaidReport(int $userId, array $planet, array $result): void {
        $title = $result['pirate_victory']
            ? "🏴‍☠️ Korsan Baskını: {$planet['planet_name']} Yağmalandı!"
            : "🛡️ Korsan Baskını Püskürtüldü: {$planet['planet_name']}";

        $lostSummary = 'Yok';
        if (!empty($result['lost_ships'])) {
            $parts = [];
            foreach ($result['lost_ships'] as $sKey => $qty) {
                $sName = $result['ship_catalog'][$sKey]['name'] ?? $sKey;
                $parts[] = "{$qty}x {$sName}";
            }
            $lostSummary = implode(', ', $parts);
        }

        $pirateFleetDesc = "{$result['pirate_raiders']}x Korsan Akıncısı";
        if ($result['pirate_cruisers'] > 0) {
            $pirateFleetDesc .= ", {$result['pirate_cruisers']}x Korsan Kruvazörü";
        }

        $bodyLines = [
            "Hedef Koloni: {$planet['planet_name']} [{$planet['galaxy']}:{$planet['system']}:{$planet['position']}]",
            "Korsan Filosu: {$pirateFleetDesc} (Güç: {$result['pirate_power']} | Kayıp: %{$result['pirate_loss_pct']})",
            "Savunma / Filo Gücü: {$result['player_power']} | Gemi Kaybı (%{$result['player_loss_pct']}): {$lostSummary}",
        ];

        if ($result['pirate_victory']) {
            $l = $result['looted'];
            $bodyLines[] = "Yağmalanan Kaynaklar: 🔹 {$l['metal']} Metal · 🟢 {$l['carbon']} Karbon · 🟣 {$l['silicon']} Silisyum · ⛽ {$l['helium3']} Helyum-3";
        } else {
            $g = $result['reward'];
            $bodyLines[] = "Korsan Ganimeti / Enkaz Ödülü: 🔹 +{$g['metal']} Metal · 🟢 +{$g['carbon']} Karbon · 🟣 +{$g['silicon']} Silisyum · ⛽ +{$g['helium3']} Helyum-3";
        }

        $body = implode("\n", $bodyLines);

        try {
            $cols = $this->pdo->query("SHOW COLUMNS FROM messages")->fetchAll(PDO::FETCH_COLUMN);
            $insertCols = [];
            $placeholders = [];
            $params = [];

            if (in_array('recipient_id', $cols, true)) {
                $insertCols[] = 'recipient_id';
                $placeholders[] = '?';
                $params[] = $userId;
            } elseif (in_array('user_id', $cols, true)) {
                $insertCols[] = 'user_id';
                $placeholders[] = '?';
                $params[] = $userId;
            }

            if (in_array('sender_id', $cols, true)) {
                $insertCols[] = 'sender_id';
                $placeholders[] = '?';
                $params[] = 0;
            } elseif (in_array('sender', $cols, true)) {
                $insertCols[] = 'sender';
                $placeholders[] = '?';
                $params[] = 'Sektör İstihbaratı';
            }

            if (in_array('subject', $cols, true)) {
                $insertCols[] = 'subject';
                $placeholders[] = '?';
                $params[] = $title;
            } elseif (in_array('title', $cols, true)) {
                $insertCols[] = 'title';
                $placeholders[] = '?';
                $params[] = $title;
            }

            if (in_array('body', $cols, true)) {
                $insertCols[] = 'body';
                $placeholders[] = '?';
                $params[] = $body;
            } elseif (in_array('message', $cols, true)) {
                $insertCols[] = 'message';
                $placeholders[] = '?';
                $params[] = $body;
            }

            if (in_array('msg_type', $cols, true)) {
                $insertCols[] = 'msg_type';
                $placeholders[] = '?';
                $params[] = 'combat';
            } elseif (in_array('type', $cols, true)) {
                $insertCols[] = 'type';
                $placeholders[] = '?';
                $params[] = 'combat';
            }

            if (in_array('is_read', $cols, true)) {
                $insertCols[] = 'is_read';
                $placeholders[] = '?';
                $params[] = 0;
            }

            if (in_array('created_at', $cols, true)) {
                $insertCols[] = 'created_at';
                $placeholders[] = 'NOW()';
            }

            if (!empty($insertCols) && !empty($params)) {
                $sql = "INSERT INTO messages (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $placeholders) . ")";
                $stmtMsg = $this->pdo->prepare($sql);
                $stmtMsg->execute($params);
            }
        } catch (Exception $e) {
            $this->logError("deliverRaidReport Hatası: " . $e->getMessage());
        }
    }
    // =========================================================================
    // === [deliverRaidReport] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [logError] BAŞLANGICI: Hataları logs/system.log dosyasına yazar ===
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