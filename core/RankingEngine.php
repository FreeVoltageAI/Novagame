<?php
// core/RankingEngine.php - NovaSektör v2 Oyuncu ve Toplam Komutan Puanı Motoru

require_once __DIR__ . '/BuildEngine.php';
require_once __DIR__ . '/TechShipEngine.php';

class RankingEngine {
    private PDO $pdo;
    private BuildEngine $buildEngine;
    private TechShipEngine $techShipEngine;

    // Puan ölçekleme böleni (1000 hammadde = 1 puan)
    private const RESOURCE_DIVISOR = 1000.0;

    // =========================================================================
    // === [__construct] BAŞLANGICI: Veritabanı ve motor bağlantılarını kurar ===
    // =========================================================================
    public function __construct(PDO $pdo, ?BuildEngine $buildEngine = null, ?TechShipEngine $techShipEngine = null) {
        $this->pdo            = $pdo;
        $this->buildEngine    = $buildEngine    ?? new BuildEngine($pdo);
        $this->techShipEngine = $techShipEngine ?? new TechShipEngine($pdo);
    }
    // =========================================================================
    // === [__construct] BİTİŞİ ===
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
    // === [resolveAdminFilterSql] BAŞLANGICI: Admin hesaplarını dışlar ===
    // =========================================================================
    private function resolveAdminFilterSql(): string {
        $conditions = [];

        try {
            $cols = $this->pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);

            foreach (['is_admin', 'admin'] as $boolCol) {
                if (in_array($boolCol, $cols, true)) {
                    $conditions[] = "COALESCE(`{$boolCol}`, 0) = 0";
                }
            }

            foreach (['role', 'user_role', 'rank_role', 'account_type'] as $roleCol) {
                if (in_array($roleCol, $cols, true)) {
                    $conditions[] = "LOWER(TRIM(COALESCE(`{$roleCol}`, ''))) != 'admin'";
                }
            }

            if (in_array('username', $cols, true)) {
                $conditions[] = "LOWER(TRIM(COALESCE(`username`, ''))) != 'admin'";
            }
        } catch (Exception $e) {
            $this->logError("resolveAdminFilterSql Hatası: " . $e->getMessage());
        }

        if (empty($conditions)) {
            return '';
        }

        return ' WHERE ' . implode(' AND ', $conditions);
    }
    // =========================================================================
    // === [resolveAdminFilterSql] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getBuildingScoreForPlanet] BAŞLANGICI: Gezegendeki binaların puanı ===
    // =========================================================================
    public function getBuildingScoreForPlanet(array $planetRow, array $buildingCatalog): float {
        $score = 0.0;

        foreach ($buildingCatalog as $bKey => $spec) {
            $level = max(0, (int)($planetRow[$bKey] ?? 0));
            if ($level <= 0) {
                continue;
            }

            $factor   = (float)($spec['factor'] ?? 1.5);
            $baseM    = (float)($spec['base_m'] ?? 0);
            $baseC    = (float)($spec['base_c'] ?? 0);
            $baseS    = (float)($spec['base_s'] ?? 0);
            $unitBase = $baseM + $baseC + $baseS;

            for ($lv = 0; $lv < $level; $lv++) {
                $mult   = pow($factor, $lv);
                $costLv = floor($baseM * $mult) + floor($baseC * $mult) + floor($baseS * $mult);
                if ($costLv <= 0 && $unitBase > 0) {
                    $costLv = $unitBase * $mult;
                }
                $score += ($costLv / self::RESOURCE_DIVISOR);
            }
        }

        return round($score, 2);
    }
    // =========================================================================
    // === [getBuildingScoreForPlanet] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getResearchScoreForUser] BAŞLANGICI: Kullanıcının araştırma puanı ===
    // =========================================================================
    public function getResearchScoreForUser(int $userId, array $researchCatalog): float {
        $score = 0.0;

        try {
            $stmt = $this->pdo->prepare("SELECT research_key, level FROM user_research WHERE user_id = ?");
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll();

            foreach ($rows as $row) {
                $rKey  = (string)($row['research_key'] ?? '');
                $level = max(0, (int)($row['level'] ?? 0));
                if ($level <= 0 || !isset($researchCatalog[$rKey])) {
                    continue;
                }

                $spec   = $researchCatalog[$rKey];
                $factor = (float)($spec['factor'] ?? 2.0);
                $baseM  = (float)($spec['base_m'] ?? 0);
                $baseC  = (float)($spec['base_c'] ?? 0);
                $baseS  = (float)($spec['base_s'] ?? 0);

                for ($lv = 0; $lv < $level; $lv++) {
                    $mult   = pow($factor, $lv);
                    $costLv = floor($baseM * $mult) + floor($baseC * $mult) + floor($baseS * $mult);
                    $score += ($costLv / self::RESOURCE_DIVISOR);
                }
            }
        } catch (Exception $e) {
            $this->logError("getResearchScoreForUser Hatası: " . $e->getMessage());
        }

        return round($score, 2);
    }
    // =========================================================================
    // === [getResearchScoreForUser] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getFleetScoreForUser] BAŞLANGICI: Oyuncunun filo/tersane puanı ===
    // =========================================================================
    public function getFleetScoreForUser(int $userId, array $shipCatalog): float {
        $score = 0.0;

        try {
            // Gezegenlerdeki mevcut gemiler
            $stmt = $this->pdo->prepare("
                SELECT ps.ship_key, ps.quantity
                FROM planet_ships ps
                INNER JOIN planets p ON p.id = ps.planet_id
                WHERE p.user_id = ? AND ps.quantity > 0
            ");
            $stmt->execute([$userId]);

            foreach ($stmt->fetchAll() as $row) {
                $sKey = (string)($row['ship_key'] ?? '');
                $qty  = max(0, (int)($row['quantity'] ?? 0));
                if ($qty <= 0 || !isset($shipCatalog[$sKey])) {
                    continue;
                }

                $spec     = $shipCatalog[$sKey];
                $unitCost = (float)($spec['metal'] ?? 0) + (float)($spec['carbon'] ?? 0) + (float)($spec['silicon'] ?? 0);
                $score   += (($unitCost * $qty) / self::RESOURCE_DIVISOR);
            }

            // Varsa aktif seferdeki gemiler (fleets tablosu mevcutsa)
            try {
                $stmtFleet = $this->pdo->prepare("SELECT ships_json FROM fleets WHERE user_id = ?");
                $stmtFleet->execute([$userId]);
                foreach ($stmtFleet->fetchAll() as $fRow) {
                    $ships = json_decode((string)($fRow['ships_json'] ?? ''), true);
                    if (!is_array($ships)) {
                        continue;
                    }
                    foreach ($ships as $sKey => $qty) {
                        $q = max(0, (int)$qty);
                        if ($q > 0 && isset($shipCatalog[$sKey])) {
                            $spec     = $shipCatalog[$sKey];
                            $unitCost = (float)($spec['metal'] ?? 0) + (float)($spec['carbon'] ?? 0) + (float)($spec['silicon'] ?? 0);
                            $score   += (($unitCost * $q) / self::RESOURCE_DIVISOR);
                        }
                    }
                }
            } catch (Exception $e) {
                // fleets tablosu yoksa sessizce geç
            }
        } catch (Exception $e) {
            $this->logError("getFleetScoreForUser Hatası: " . $e->getMessage());
        }

        return round($score, 2);
    }
    // =========================================================================
    // === [getFleetScoreForUser] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getCommanderRankings] BAŞLANGICI: Tüm oyuncuların komutan puanı ===
    // =========================================================================
    public function getCommanderRankings(int $currentUserId = 0): array {
        $buildingCatalog = $this->buildEngine->getBuildingCatalog();
        $researchCatalog = $this->techShipEngine->getResearchCatalog();
        $shipCatalog     = $this->techShipEngine->getShipCatalog();
        $nameCol         = $this->resolveUsernameColumn();
        $adminFilterSql  = $this->resolveAdminFilterSql();

        $users = [];
        try {
            if ($nameCol !== null) {
                $stmtU = $this->pdo->query("SELECT id, `{$nameCol}` AS display_name FROM users{$adminFilterSql} ORDER BY id ASC");
                $users = $stmtU->fetchAll();
            } else {
                $stmtU = $this->pdo->query("SELECT id FROM users{$adminFilterSql} ORDER BY id ASC");
                foreach ($stmtU->fetchAll() as $r) {
                    $users[] = ['id' => $r['id'], 'display_name' => 'Komutan #' . (int)$r['id']];
                }
            }
        } catch (Exception $e) {
            $this->logError("getCommanderRankings kullanıcı çekme hatası: " . $e->getMessage());
            return ['rows' => [], 'current_user_rank' => null];
        }

        $planetsByUser = [];
        try {
            $stmtP = $this->pdo->query("SELECT * FROM planets");
            foreach ($stmtP->fetchAll() as $pRow) {
                $uid = (int)($pRow['user_id'] ?? 0);
                if ($uid > 0) {
                    $planetsByUser[$uid][] = $pRow;
                }
            }
        } catch (Exception $e) {
            $this->logError("getCommanderRankings gezegen çekme hatası: " . $e->getMessage());
        }

        $rows = [];
        foreach ($users as $u) {
            $uid   = (int)$u['id'];
            $uName = trim((string)($u['display_name'] ?? ''));
            if ($uName === '') {
                $uName = 'Komutan #' . $uid;
            }

            $bScore      = 0.0;
            $planetCount = count($planetsByUser[$uid] ?? []);
            foreach ($planetsByUser[$uid] ?? [] as $pRow) {
                $bScore += $this->getBuildingScoreForPlanet($pRow, $buildingCatalog);
            }
            $bScore = round($bScore, 2);

            $rScore = $this->getResearchScoreForUser($uid, $researchCatalog);
            $fScore = $this->getFleetScoreForUser($uid, $shipCatalog);
            $total  = round($bScore + $rScore + $fScore, 2);

            $rows[] = [
                'user_id'        => $uid,
                'username'       => $uName,
                'planet_count'   => $planetCount,
                'building_score' => $bScore,
                'research_score' => $rScore,
                'fleet_score'    => $fScore,
                'total_score'    => $total,
                'is_current'     => ($uid === $currentUserId),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['total_score'] === $b['total_score']) {
                return $a['user_id'] <=> $b['user_id'];
            }
            return $b['total_score'] <=> $a['total_score'];
        });

        $currentUserRank = null;
        foreach ($rows as $idx => &$row) {
            $rank = $idx + 1;
            $row['rank'] = $rank;
            if ($row['is_current']) {
                $currentUserRank = $row;
            }
        }
        unset($row);

        return [
            'rows'              => $rows,
            'current_user_rank' => $currentUserRank,
        ];
    }
    // =========================================================================
    // === [getCommanderRankings] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [logError] BAŞLANGICI: Sıralama hatalarını logs/system.log'a yazar ===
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