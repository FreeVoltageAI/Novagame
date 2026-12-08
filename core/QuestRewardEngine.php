<?php
// core/QuestRewardEngine.php - NovaSektör v2 Günlük Giriş Ödülü (7 Günlük Seri) ve Günlük Görev Motoru

class QuestRewardEngine {
    private PDO $pdo;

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
    // === [getDailyRewardSchedule] BAŞLANGICI: 7 günlük giriş ödülü kataloğu ===
    // =========================================================================
    public function getDailyRewardSchedule(): array {
        return [
            1 => ['label' => '1. Gün', 'metal' => 1000, 'carbon' => 600,  'silicon' => 300,  'helium3' => 100,  'ship_key' => null,            'ship_qty' => 0],
            2 => ['label' => '2. Gün', 'metal' => 1800, 'carbon' => 1100, 'silicon' => 550,  'helium3' => 200,  'ship_key' => null,            'ship_qty' => 0],
            3 => ['label' => '3. Gün', 'metal' => 2800, 'carbon' => 1800, 'silicon' => 900,  'helium3' => 350,  'ship_key' => 'small_cargo',   'ship_qty' => 2],
            4 => ['label' => '4. Gün', 'metal' => 4000, 'carbon' => 2500, 'silicon' => 1300, 'helium3' => 500,  'ship_key' => null,            'ship_qty' => 0],
            5 => ['label' => '5. Gün', 'metal' => 5500, 'carbon' => 3500, 'silicon' => 1800, 'helium3' => 750,  'ship_key' => 'light_fighter', 'ship_qty' => 5],
            6 => ['label' => '6. Gün', 'metal' => 7500, 'carbon' => 4800, 'silicon' => 2500, 'helium3' => 1000, 'ship_key' => null,            'ship_qty' => 0],
            7 => ['label' => '7. Gün', 'metal' => 12000,'carbon' => 8000, 'silicon' => 4500, 'helium3' => 2000, 'ship_key' => 'cruiser',       'ship_qty' => 2],
        ];
    }
    // =========================================================================
    // === [getDailyRewardSchedule] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getQuestDefinitions] BAŞLANGICI: Günlük komutan görev şablonları ===
    // =========================================================================
    public function getQuestDefinitions(): array {
        return [
            'daily_build' => [
                'title'   => '🏗️ Koloni Altyapısı',
                'desc'    => 'Herhangi bir tesis veya bina inşaatı başlat.',
                'target'  => 1,
                'metal'   => 1200,
                'carbon'  => 800,
                'silicon' => 400,
                'helium3' => 150,
            ],
            'daily_fleet' => [
                'title'   => '🛸 Sektör Operasyonu',
                'desc'    => 'Galakside herhangi bir filo seferi başlat (Madencilik, Korsan, Kargo vb.).',
                'target'  => 2,
                'metal'   => 2000,
                'carbon'  => 1400,
                'silicon' => 700,
                'helium3' => 300,
            ],
            'daily_ship' => [
                'title'   => '🚀 Tersane Seferberliği',
                'desc'    => 'Uzay Tersanesinde en az 3 adet gemi üretimi başlat.',
                'target'  => 3,
                'metal'   => 1800,
                'carbon'  => 1200,
                'silicon' => 600,
                'helium3' => 250,
            ],
        ];
    }
    // =========================================================================
    // === [getQuestDefinitions] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getDailyLoginStatus] BAŞLANGICI: Kullanıcının günlük seri durumunu döndürür ===
    // =========================================================================
    public function getDailyLoginStatus(int $userId): array {
        $today     = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $schedule  = $this->getDailyRewardSchedule();

        $stmt = $this->pdo->prepare("SELECT streak_day, last_claim_date FROM user_daily_rewards WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row) {
            return [
                'claimed_today' => false,
                'current_day'   => 1,
                'schedule'      => $schedule,
            ];
        }

        $lastDate  = (string)$row['last_claim_date'];
        $streakDay = max(1, min(7, (int)$row['streak_day']));

        if ($lastDate === $today) {
            return [
                'claimed_today' => true,
                'current_day'   => $streakDay,
                'schedule'      => $schedule,
            ];
        }

        // Dün alındıysa bir sonraki güne geç (7'den sonra 1'e döner), ara verildiyse 1'e sıfırla
        if ($lastDate === $yesterday) {
            $nextDay = ($streakDay >= 7) ? 1 : ($streakDay + 1);
        } else {
            $nextDay = 1;
        }

        return [
            'claimed_today' => false,
            'current_day'   => $nextDay,
            'schedule'      => $schedule,
        ];
    }
    // =========================================================================
    // === [getDailyLoginStatus] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [claimDailyLoginReward] BAŞLANGICI: Günlük giriş ödülünü gezegene aktarır ===
    // =========================================================================
    public function claimDailyLoginReward(int $userId, int $planetId): array {
        $today  = date('Y-m-d');
        $status = $this->getDailyLoginStatus($userId);

        if ($status['claimed_today']) {
            return ['ok' => false, 'msg' => 'Bugünkü giriş ödülünü zaten aldın!'];
        }

        $day    = (int)$status['current_day'];
        $reward = $status['schedule'][$day] ?? $status['schedule'][1];

        try {
            $this->pdo->beginTransaction();

            $stmtP = $this->pdo->prepare("SELECT id FROM planets WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtP->execute([$planetId, $userId]);
            if (!$stmtP->fetch()) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Aktif koloni bulunamadı!'];
            }

            // Kaynakları ekle
            $this->pdo->prepare("
                UPDATE planets
                SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ?, helium3 = helium3 + ?
                WHERE id = ?
            ")->execute([$reward['metal'], $reward['carbon'], $reward['silicon'], $reward['helium3'], $planetId]);

            // Varsa bonus gemiyi ekle
            $bonusNote = '';
            if (!empty($reward['ship_key']) && (int)$reward['ship_qty'] > 0) {
                $this->pdo->prepare("
                    INSERT INTO planet_ships (planet_id, ship_key, quantity)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE quantity = quantity + ?
                ")->execute([$planetId, $reward['ship_key'], (int)$reward['ship_qty'], (int)$reward['ship_qty']]);
                $bonusNote = " + {$reward['ship_qty']}x Bonus Gemi";
            }

            // Seri kaydını güncelle
            $this->pdo->prepare("
                INSERT INTO user_daily_rewards (user_id, streak_day, last_claim_date)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE streak_day = VALUES(streak_day), last_claim_date = VALUES(last_claim_date)
            ")->execute([$userId, $day, $today]);

            $this->pdo->commit();
            return [
                'ok'  => true,
                'msg' => "{$reward['label']} Giriş Ödülü alındı: +{$reward['metal']} Metal, +{$reward['carbon']} Karbon, +{$reward['silicon']} Silisyum, +{$reward['helium3']} H3{$bonusNote}!"
            ];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'msg' => 'Ödül aktarılırken hata oluştu: ' . $e->getMessage()];
        }
    }
    // =========================================================================
    // === [claimDailyLoginReward] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [getUserDailyQuests] BAŞLANGICI: Bugünün görev ilerlemelerini getirir ===
    // =========================================================================
    public function getUserDailyQuests(int $userId): array {
        $today = date('Y-m-d');
        $defs  = $this->getQuestDefinitions();

        $stmt = $this->pdo->prepare("SELECT quest_key, progress, is_claimed FROM user_daily_quests WHERE user_id = ? AND quest_date = ?");
        $stmt->execute([$userId, $today]);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[$r['quest_key']] = $r;
        }

        $result = [];
        foreach ($defs as $qKey => $def) {
            $prog    = isset($rows[$qKey]) ? (int)$rows[$qKey]['progress'] : 0;
            $claimed = isset($rows[$qKey]) ? ((int)$rows[$qKey]['is_claimed'] === 1) : false;
            $done    = ($prog >= $def['target']);

            $result[$qKey] = array_merge($def, [
                'key'        => $qKey,
                'progress'   => min($def['target'], $prog),
                'is_done'    => $done,
                'is_claimed' => $claimed,
            ]);
        }

        return $result;
    }
    // =========================================================================
    // === [getUserDailyQuests] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [recordProgress] BAŞLANGICI: Oyun içi aksiyonlarda görev ilerlemesini artırır ===
    // =========================================================================
    public function recordProgress(int $userId, string $questKey, int $amount = 1): void {
        if ($userId <= 0 || $amount <= 0) return;
        $defs = $this->getQuestDefinitions();
        if (!isset($defs[$questKey])) return;

        $today = date('Y-m-d');
        try {
            $this->pdo->prepare("
                INSERT INTO user_daily_quests (user_id, quest_date, quest_key, progress, is_claimed)
                VALUES (?, ?, ?, ?, 0)
                ON DUPLICATE KEY UPDATE progress = progress + VALUES(progress)
            ")->execute([$userId, $today, $questKey, $amount]);
        } catch (Exception $e) {}
    }
    // =========================================================================
    // === [recordProgress] BİTİŞİ ===
    // =========================================================================


    // =========================================================================
    // === [claimQuestReward] BAŞLANGICI: Tamamlanan günlük görevin ödülünü verir ===
    // =========================================================================
    public function claimQuestReward(int $userId, int $planetId, string $questKey): array {
        $today = date('Y-m-d');
        $defs  = $this->getQuestDefinitions();

        if (!isset($defs[$questKey])) {
            return ['ok' => false, 'msg' => 'Geçersiz görev anahtarı!'];
        }

        $def = $defs[$questKey];

        try {
            $this->pdo->beginTransaction();

            $stmtQ = $this->pdo->prepare("
                SELECT progress, is_claimed
                FROM user_daily_quests
                WHERE user_id = ? AND quest_date = ? AND quest_key = ?
                FOR UPDATE
            ");
            $stmtQ->execute([$userId, $today, $questKey]);
            $qRow = $stmtQ->fetch();

            if (!$qRow || (int)$qRow['progress'] < $def['target']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Bu görev henüz tamamlanmadı!'];
            }

            if ((int)$qRow['is_claimed'] === 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'msg' => 'Bu görevin ödülünü zaten aldın!'];
            }

            $this->pdo->prepare("
                UPDATE planets
                SET metal = metal + ?, carbon = carbon + ?, silicon = silicon + ?, helium3 = helium3 + ?
                WHERE id = ? AND user_id = ?
            ")->execute([$def['metal'], $def['carbon'], $def['silicon'], $def['helium3'], $planetId, $userId]);

            $this->pdo->prepare("
                UPDATE user_daily_quests
                SET is_claimed = 1
                WHERE user_id = ? AND quest_date = ? AND quest_key = ?
            ")->execute([$userId, $today, $questKey]);

            $this->pdo->commit();
            return [
                'ok'  => true,
                'msg' => "Görev Ödülü alındı ({$def['title']}): +{$def['metal']} Metal, +{$def['carbon']} Karbon, +{$def['silicon']} Silisyum, +{$def['helium3']} H3!"
            ];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'msg' => 'Görev ödülü hatası: ' . $e->getMessage()];
        }
    }
    // =========================================================================
    // === [claimQuestReward] BİTİŞİ ===
    // =========================================================================
}