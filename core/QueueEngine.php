<?php
// core/QueueEngine.php - NovaSektör v2 Satır Kilitlemeli Merkezi Kuyruk Tamamlama Motoru

require_once __DIR__ . '/BuildEngine.php';
require_once __DIR__ . '/TechShipEngine.php';

class QueueEngine {
    private PDO $pdo;
    private BuildEngine $buildEngine;
    private TechShipEngine $techShipEngine;

    public function __construct(PDO $pdo, ?BuildEngine $buildEngine = null, ?TechShipEngine $techShipEngine = null) {
        $this->pdo            = $pdo;
        $this->buildEngine    = $buildEngine    ?? new BuildEngine($pdo);
        $this->techShipEngine = $techShipEngine ?? new TechShipEngine($pdo);
    }

    public function processAll(int $userId, int $planetId): void {
        $now = time();
        $this->processBuildingQueue($planetId, $now);
        $this->processResearchQueue($userId, $now);
        $this->processShipyardQueue($planetId, $now);
    }

    public function recalculateBuildingQueue(int $planetId, string $buildingKey, bool $shiftTimes = true): void {
        $bKey = preg_replace('/[^a-z0-9_]/', '', $buildingKey);
        if ($bKey === '') {
            return;
        }

        $allowedKeys = $this->buildEngine->getAllowedKeys();
        if (!in_array($bKey, $allowedKeys, true)) {
            return;
        }

        $inTx = false;
        try {
            $planetCols = $this->pdo->query("SHOW COLUMNS FROM planets")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array($bKey, $planetCols, true)) {
                return;
            }

            $qCols = $this->pdo->query("SHOW COLUMNS FROM building_queue")->fetchAll(PDO::FETCH_COLUMN);
            $hasStartTime = in_array('start_time', $qCols, true);

            $inTx = $this->pdo->inTransaction();
            if (!$inTx) {
                $this->pdo->beginTransaction();
            }

            $stmtP = $this->pdo->prepare("SELECT `{$bKey}` FROM planets WHERE id = ? FOR UPDATE");
            $stmtP->execute([$planetId]);
            $currentLevel = max(0, (int)($stmtP->fetchColumn() ?: 0));

            $stmtQ = $this->pdo->prepare("
                SELECT * FROM building_queue
                WHERE planet_id = ? AND building_key = ?
                ORDER BY end_time ASC, id ASC
                FOR UPDATE
            ");
            $stmtQ->execute([$planetId, $bKey]);
            $rows = $stmtQ->fetchAll();

            $expectedLevel = $currentLevel + 1;
            $cursorEnd     = null;

            foreach ($rows as $row) {
                $rowId    = (int)$row['id'];
                $oldStart = isset($row['start_time']) ? (int)$row['start_time'] : null;
                $oldEnd   = (int)$row['end_time'];
                $duration = ($oldStart !== null && $oldEnd >= $oldStart)
                    ? max(1, $oldEnd - $oldStart)
                    : null;

                if ($shiftTimes && $duration !== null) {
                    $baseStart = ($cursorEnd === null)
                        ? max(time(), (int)$oldStart)
                        : max(time(), $cursorEnd);
                    $newStart  = $baseStart;
                    $newEnd    = $newStart + $duration;
                    $cursorEnd = $newEnd;

                    if ($hasStartTime) {
                        $stmtUpd = $this->pdo->prepare("
                            UPDATE building_queue
                            SET target_level = ?, start_time = ?, end_time = ?
                            WHERE id = ?
                        ");
                        $stmtUpd->execute([$expectedLevel, $newStart, $newEnd, $rowId]);
                    } else {
                        $stmtUpd = $this->pdo->prepare("
                            UPDATE building_queue
                            SET target_level = ?, end_time = ?
                            WHERE id = ?
                        ");
                        $stmtUpd->execute([$expectedLevel, $newEnd, $rowId]);
                    }
                } else {
                    $stmtUpd = $this->pdo->prepare("
                        UPDATE building_queue
                        SET target_level = ?
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$expectedLevel, $rowId]);
                }

                $expectedLevel++;
            }

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("recalculateBuildingQueue Hatası: " . $e->getMessage());
        }
    }

    public function recalculateResearchQueue(int $userId, string $researchKey, bool $shiftTimes = true): void {
        $rKey = preg_replace('/[^a-z0-9_]/', '', $researchKey);
        if ($rKey === '') {
            return;
        }

        $validTechs = array_keys($this->techShipEngine->getResearchCatalog());
        if (!in_array($rKey, $validTechs, true)) {
            return;
        }

        $inTx = false;
        try {
            $qCols = $this->pdo->query("SHOW COLUMNS FROM research_queue")->fetchAll(PDO::FETCH_COLUMN);
            $hasStartTime = in_array('start_time', $qCols, true);

            $inTx = $this->pdo->inTransaction();
            if (!$inTx) {
                $this->pdo->beginTransaction();
            }

            $stmtR = $this->pdo->prepare("
                SELECT level FROM user_research
                WHERE user_id = ? AND research_key = ?
                FOR UPDATE
            ");
            $stmtR->execute([$userId, $rKey]);
            $currentLevel = max(0, (int)($stmtR->fetchColumn() ?: 0));

            $stmtQ = $this->pdo->prepare("
                SELECT * FROM research_queue
                WHERE user_id = ? AND research_key = ?
                ORDER BY end_time ASC, id ASC
                FOR UPDATE
            ");
            $stmtQ->execute([$userId, $rKey]);
            $rows = $stmtQ->fetchAll();

            $expectedLevel = $currentLevel + 1;
            $cursorEnd     = null;

            foreach ($rows as $row) {
                $rowId    = (int)$row['id'];
                $oldStart = isset($row['start_time']) ? (int)$row['start_time'] : null;
                $oldEnd   = (int)$row['end_time'];
                $duration = ($oldStart !== null && $oldEnd >= $oldStart)
                    ? max(1, $oldEnd - $oldStart)
                    : null;

                if ($shiftTimes && $duration !== null) {
                    $baseStart = ($cursorEnd === null)
                        ? max(time(), (int)$oldStart)
                        : max(time(), $cursorEnd);
                    $newStart  = $baseStart;
                    $newEnd    = $newStart + $duration;
                    $cursorEnd = $newEnd;

                    if ($hasStartTime) {
                        $stmtUpd = $this->pdo->prepare("
                            UPDATE research_queue
                            SET target_level = ?, start_time = ?, end_time = ?
                            WHERE id = ?
                        ");
                        $stmtUpd->execute([$expectedLevel, $newStart, $newEnd, $rowId]);
                    } else {
                        $stmtUpd = $this->pdo->prepare("
                            UPDATE research_queue
                            SET target_level = ?, end_time = ?
                            WHERE id = ?
                        ");
                        $stmtUpd->execute([$expectedLevel, $newEnd, $rowId]);
                    }
                } else {
                    $stmtUpd = $this->pdo->prepare("
                        UPDATE research_queue
                        SET target_level = ?
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$expectedLevel, $rowId]);
                }

                $expectedLevel++;
            }

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("recalculateResearchQueue Hatası: " . $e->getMessage());
        }
    }

    public function recalculateShipyardQueue(int $planetId, bool $shiftTimes = true): void {
        $inTx = false;
        try {
            $qCols = $this->pdo->query("SHOW COLUMNS FROM shipyard_queue")->fetchAll(PDO::FETCH_COLUMN);
            $hasStartTime = in_array('start_time', $qCols, true);
            $hasPriority  = in_array('priority', $qCols, true);

            $inTx = $this->pdo->inTransaction();
            if (!$inTx) {
                $this->pdo->beginTransaction();
            }

            $orderBy = $hasPriority ? "priority ASC, id ASC" : "end_time ASC, id ASC";

            $stmtQ = $this->pdo->prepare("
                SELECT * FROM shipyard_queue
                WHERE planet_id = ?
                ORDER BY {$orderBy}
                FOR UPDATE
            ");
            $stmtQ->execute([$planetId]);
            $rows = $stmtQ->fetchAll();

            if (!$shiftTimes || empty($rows)) {
                if (!$inTx && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
                return;
            }

            $catalog   = $this->techShipEngine->getShipCatalog();
            $cursorEnd = null;
            $now       = time();

            foreach ($rows as $row) {
                $rowId    = (int)$row['id'];
                $shipKey  = (string)($row['ship_key'] ?? '');
                $qty      = max(1, (int)($row['quantity'] ?? 1));
                $oldStart = (isset($row['start_time']) && $row['start_time'] !== null && (int)$row['start_time'] > 0)
                    ? (int)$row['start_time']
                    : null;
                $oldEnd   = (int)($row['end_time'] ?? $now);

                // Şu an devam eden bir siparişse kalan süresini koru;
                // aksi halde kendi toplam üretim süresini esas al.
                if ($oldStart !== null && $oldStart <= $now && $oldEnd > $now) {
                    $duration = max(1, $oldEnd - $now);
                } elseif ($oldStart !== null && $oldEnd >= $oldStart) {
                    $duration = max(1, $oldEnd - $oldStart);
                } elseif (isset($catalog[$shipKey]['time'])) {
                    $duration = max(2, (int)$catalog[$shipKey]['time']) * $qty;
                } else {
                    $duration = max(1, $oldEnd - $now);
                }

                $newStart  = ($cursorEnd === null) ? $now : max($now, $cursorEnd);
                $newEnd    = $newStart + $duration;
                $cursorEnd = $newEnd;

                if ($hasStartTime) {
                    $stmtUpd = $this->pdo->prepare("
                        UPDATE shipyard_queue
                        SET start_time = ?, end_time = ?
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$newStart, $newEnd, $rowId]);
                } else {
                    $stmtUpd = $this->pdo->prepare("
                        UPDATE shipyard_queue
                        SET end_time = ?
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$newEnd, $rowId]);
                }
            }

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("recalculateShipyardQueue Hatası: " . $e->getMessage());
        }
    }

    public function processBuildingQueue(int $planetId, int $now): void {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM building_queue WHERE planet_id = ? AND end_time <= ? ORDER BY end_time ASC, id ASC");
            $stmt->execute([$planetId, $now]);
            $finished = $stmt->fetchAll();

            if (empty($finished)) {
                return;
            }

            $allowedKeys = $this->buildEngine->getAllowedKeys();
            $planetCols  = $this->pdo->query("SHOW COLUMNS FROM planets")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($finished as $fc) {
                $bKey = preg_replace('/[^a-z0-9_]/', '', (string)$fc['building_key']);

                if ($bKey === '' || !in_array($bKey, $allowedKeys, true)) {
                    $this->pdo->prepare("DELETE FROM building_queue WHERE id = ?")->execute([$fc['id']]);
                    continue;
                }

                if (!in_array($bKey, $planetCols, true)) {
                    $this->pdo->exec("ALTER TABLE planets ADD COLUMN `{$bKey}` INT NOT NULL DEFAULT 0");
                    $planetCols[] = $bKey;
                }

                $this->pdo->beginTransaction();

                $lockStmt = $this->pdo->prepare("SELECT id, target_level FROM building_queue WHERE id = ? FOR UPDATE");
                $lockStmt->execute([$fc['id']]);
                $locked = $lockStmt->fetch();

                if ($locked) {
                    $this->pdo->prepare("DELETE FROM building_queue WHERE id = ?")->execute([$fc['id']]);

                    $stmtCur = $this->pdo->prepare("SELECT `{$bKey}` FROM planets WHERE id = ? FOR UPDATE");
                    $stmtCur->execute([$planetId]);
                    $curLv = max(0, (int)($stmtCur->fetchColumn() ?: 0));

                    $targetLv = (int)($locked['target_level'] ?? 0);
                    $nextLv   = ($targetLv > 0) ? min($targetLv, $curLv + 1) : ($curLv + 1);

                    $this->pdo->prepare("UPDATE planets SET `{$bKey}` = GREATEST(`{$bKey}`, ?) WHERE id = ?")
                              ->execute([$nextLv, $planetId]);
                }

                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("processBuildingQueue Hatası: " . $e->getMessage());
        }
    }

    public function processResearchQueue(int $userId, int $now): void {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM research_queue WHERE user_id = ? AND end_time <= ? ORDER BY end_time ASC, id ASC");
            $stmt->execute([$userId, $now]);
            $finished = $stmt->fetchAll();

            if (empty($finished)) {
                return;
            }

            $validTechs = array_keys($this->techShipEngine->getResearchCatalog());

            foreach ($finished as $rq) {
                $rKey = preg_replace('/[^a-z0-9_]/', '', (string)($rq['research_key'] ?? ''));

                if ($rKey === '' || !in_array($rKey, $validTechs, true)) {
                    $this->pdo->prepare("DELETE FROM research_queue WHERE id = ?")->execute([$rq['id']]);
                    continue;
                }

                $this->pdo->beginTransaction();

                $lockStmt = $this->pdo->prepare("SELECT id, target_level FROM research_queue WHERE id = ? FOR UPDATE");
                $lockStmt->execute([$rq['id']]);
                $locked = $lockStmt->fetch();

                if ($locked) {
                    $this->pdo->prepare("DELETE FROM research_queue WHERE id = ?")->execute([$rq['id']]);
                    $targetLv = max(1, (int)($locked['target_level'] ?? 1));

                    $this->pdo->prepare("
                        INSERT INTO user_research (user_id, research_key, level)
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE level = GREATEST(level + 1, VALUES(level))
                    ")->execute([$userId, $rKey, $targetLv]);
                }

                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("processResearchQueue Hatası: " . $e->getMessage());
        }
    }

    public function processShipyardQueue(int $planetId, int $now): void {
        try {
            $qCols = $this->pdo->query("SHOW COLUMNS FROM shipyard_queue")->fetchAll(PDO::FETCH_COLUMN);
            $orderBy = in_array('priority', $qCols, true) ? "priority ASC, end_time ASC, id ASC" : "end_time ASC, id ASC";

            $stmt = $this->pdo->prepare("SELECT * FROM shipyard_queue WHERE planet_id = ? AND end_time <= ? ORDER BY {$orderBy}");
            $stmt->execute([$planetId, $now]);
            $finished = $stmt->fetchAll();

            if (empty($finished)) {
                return;
            }

            $validShips = array_keys($this->techShipEngine->getShipCatalog());

            foreach ($finished as $sq) {
                $sKey = preg_replace('/[^a-z0-9_]/', '', (string)($sq['ship_key'] ?? ''));
                $qty  = max(1, (int)$sq['quantity']);

                if ($sKey === '' || !in_array($sKey, $validShips, true)) {
                    $this->pdo->prepare("DELETE FROM shipyard_queue WHERE id = ?")->execute([$sq['id']]);
                    continue;
                }

                $this->pdo->beginTransaction();

                $lockStmt = $this->pdo->prepare("SELECT id FROM shipyard_queue WHERE id = ? FOR UPDATE");
                $lockStmt->execute([$sq['id']]);

                if ($lockStmt->fetch()) {
                    $this->pdo->prepare("DELETE FROM shipyard_queue WHERE id = ?")->execute([$sq['id']]);
                    $this->pdo->prepare("
                        INSERT INTO planet_ships (planet_id, ship_key, quantity)
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE quantity = quantity + ?
                    ")->execute([$planetId, $sKey, $qty, $qty]);
                }

                $this->pdo->commit();
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logError("processShipyardQueue Hatası: " . $e->getMessage());
        }
    }

    private function logError(string $msg): void {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/system.log', date('[Y-m-d H:i:s] ') . $msg . PHP_EOL, FILE_APPEND);
    }
}