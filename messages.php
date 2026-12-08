<?php
// messages.php - NovaSektör v2 Rapor Arşivi ve Komuta Gelen Kutusu
require_once __DIR__ . '/includes/header.php';

$feedbackMsg  = '';
$feedbackType = '';

// =========================================================================
// === [handleMessageActions] BAŞLANGICI: Okundu işaretleme ve silme işlemleri ===
// =========================================================================
function handleMessageActions(PDO $pdo, int $userId): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return ['msg' => '', 'type' => ''];
    }

    try {
        // Tümünü okundu işaretle
        if (isset($_POST['mark_all_read'])) {
            $pdo->prepare("UPDATE messages SET is_read = 1 WHERE recipient_id = ? AND is_read = 0")
                ->execute([$userId]);
            return ['msg' => 'Tüm raporlar ve mesajlar okundu olarak işaretlendi.', 'type' => 'success'];
        }

        // Tekil mesajı okundu işaretle
        if (isset($_POST['mark_read_id'])) {
            $msgId = (int)$_POST['mark_read_id'];
            $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = ? AND recipient_id = ?")
                ->execute([$msgId, $userId]);
            return ['msg' => '', 'type' => ''];
        }

        // Tekil mesajı sil
        if (isset($_POST['delete_msg_id'])) {
            $msgId = (int)$_POST['delete_msg_id'];
            $pdo->prepare("DELETE FROM messages WHERE id = ? AND recipient_id = ?")
                ->execute([$msgId, $userId]);
            return ['msg' => 'Rapor arşivden silindi.', 'type' => 'success'];
        }

        // Okunmuş tüm raporları temizle
        if (isset($_POST['clear_read_all'])) {
            $pdo->prepare("DELETE FROM messages WHERE recipient_id = ? AND is_read = 1")
                ->execute([$userId]);
            return ['msg' => 'Okunmuş tüm eski raporlar temizlendi.', 'type' => 'success'];
        }
    } catch (Exception $e) {
        return ['msg' => 'İşlem sırasında hata oluştu: ' . $e->getMessage(), 'type' => 'error'];
    }

    return ['msg' => '', 'type' => ''];
}
// =========================================================================
// === [handleMessageActions] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [getFilteredMessages] BAŞLANGICI: Seçili kategoriye göre raporları çeker ===
// =========================================================================
function getFilteredMessages(PDO $pdo, int $userId, string $filterType): array {
    $allowedFilters = ['all', 'combat_report', 'anomaly_report', 'mining_report', 'espionage_report', 'transport_report', 'system'];
    if (!in_array($filterType, $allowedFilters, true)) {
        $filterType = 'all';
    }

    // Kategori bazlı toplam ve okunmamış sayaçları çek
    $stmtCounts = $pdo->prepare("
        SELECT type, COUNT(*) AS total_cnt, SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) AS unread_cnt
        FROM messages
        WHERE recipient_id = ?
        GROUP BY type
    ");
    $stmtCounts->execute([$userId]);
    $counts = [];
    foreach ($stmtCounts->fetchAll() as $row) {
        $counts[$row['type']] = [
            'total'  => (int)$row['total_cnt'],
            'unread' => (int)$row['unread_cnt']
        ];
    }

    // Mesaj listesini getir
    if ($filterType === 'all') {
        $stmt = $pdo->prepare("
            SELECT * FROM messages 
            WHERE recipient_id = ? 
            ORDER BY is_read ASC, id DESC 
            LIMIT 60
        ");
        $stmt->execute([$userId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT * FROM messages 
            WHERE recipient_id = ? AND type = ? 
            ORDER BY is_read ASC, id DESC 
            LIMIT 60
        ");
        $stmt->execute([$userId, $filterType]);
    }

    return [
        'filter'   => $filterType,
        'counts'   => $counts,
        'messages' => $stmt->fetchAll()
    ];
}
// =========================================================================
// === [getFilteredMessages] BİTİŞİ ===
// =========================================================================


$actRes = handleMessageActions($pdo, $userId);
if ($actRes['msg'] !== '') {
    $feedbackMsg  = $actRes['msg'];
    $feedbackType = $actRes['type'];
}

$activeFilter = preg_replace('/[^a-z_]/', '', (string)($_GET['type'] ?? 'all'));
$msgData      = getFilteredMessages($pdo, $userId, $activeFilter);
$activeFilter = $msgData['filter'];
$counts       = $msgData['counts'];
$messages     = $msgData['messages'];

// Üst bardaki okunmamış sayacını güncel tut
$stmtUnread = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND is_read = 0");
$stmtUnread->execute([$userId]);
$unreadCount = (int)$stmtUnread->fetchColumn();

$tabs = [
    'all'              => ['label' => '📬 Tümü',            'badge_color' => '#38bdf8'],
    'combat_report'    => ['label' => '⚔️ Savaş Raporları', 'badge_color' => '#f87171'],
    'anomaly_report'   => ['label' => '🌀 Hasar Testleri',  'badge_color' => '#c084fc'],
    'mining_report'    => ['label' => '⛏️ Madencilik',      'badge_color' => '#34d399'],
    'espionage_report' => ['label' => '🛰️ Casusluk',        'badge_color' => '#a5b4fc'],
    'transport_report' => ['label' => '📦 Lojistik',        'badge_color' => '#38bdf8'],
    'system'           => ['label' => '🌌 Sistem & Koloni', 'badge_color' => '#fbbf24'],
];
?>

<!-- =========================================================================
     === [messagesMinimalStyle] BAŞLANGICI: Minimalist rapor kutusu CSS ===
     ========================================================================= -->
<style>
    .msg-header { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .msg-header h2 { margin: 0; font-size: 16px; font-weight: 700; color: #f1f5f9; }
    .bulk-actions { display: flex; gap: 7px; flex-wrap: wrap; }
    .btn-bulk { background: #1e293b; color: #e2e8f0; border: 1px solid #334155; padding: 6px 11px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; transition: background-color 0.15s ease; }
    .btn-bulk:hover { background: #334155; color: #38bdf8; }
    .btn-bulk.danger:hover { background: #7f1d1d; color: #fecaca; border-color: #991b1b; }
    .tab-strip { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
    .tab-btn { background: #0f172a; border: 1px solid #1e293b; color: #cbd5e1; text-decoration: none; padding: 7px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; transition: border-color 0.15s ease, background-color 0.15s ease; }
    .tab-btn:hover { border-color: #38bdf8; color: #fff; }
    .tab-btn.active { background: #1d4ed8; border-color: #38bdf8; color: #fff; }
    .tab-unread { background: #dc2626; color: #fff; font-size: 10.5px; padding: 1px 6px; border-radius: 10px; font-weight: 800; }
    .report-list { display: flex; flex-direction: column; gap: 10px; }
    .report-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px; transition: border-color 0.15s ease; }
    .report-card.unread { border-left: 3px solid #38bdf8; background: #111b30; }
    .report-card.unread.type-combat_report { border-left-color: #ef4444; }
    .report-card.unread.type-anomaly_report { border-left-color: #a855f7; }
    .report-card.unread.type-mining_report { border-left-color: #10b981; }
    .report-card.unread.type-espionage_report { border-left-color: #818cf8; }
    .report-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 8px; flex-wrap: wrap; }
    .report-title { font-size: 14px; font-weight: 700; color: #f8fafc; margin: 0; }
    .report-meta { font-size: 11px; color: #64748b; display: flex; align-items: center; gap: 8px; }
    .new-tag { background: #0284c7; color: #fff; font-size: 9.5px; font-weight: 800; padding: 2px 5px; border-radius: 4px; text-transform: uppercase; vertical-align: middle; margin-right: 4px; }
    .report-body { background: #090d16; border: 1px solid #1e293b; border-radius: 6px; padding: 10px 12px; font-size: 12.5px; color: #cbd5e1; line-height: 1.5; white-space: pre-line; margin-bottom: 9px; }
    .report-actions { display: flex; justify-content: flex-end; gap: 6px; }
    .btn-mini { background: #1e293b; color: #cbd5e1; border: 1px solid #334155; padding: 4px 9px; border-radius: 5px; font-size: 11.5px; font-weight: 600; cursor: pointer; }
    .btn-mini.read { color: #34d399; border-color: #065f46; }
    .btn-mini.read:hover { background: #065f46; color: #fff; }
    .btn-mini.del:hover { background: #991b1b; color: #fff; border-color: #b91c1c; }
</style>
<!-- =========================================================================
     === [messagesMinimalStyle] BİTİŞİ ===
     ========================================================================= -->

<?php if ($feedbackMsg !== ''): ?>
    <div class="alert <?php echo $feedbackType; ?>">
        <?php echo ($feedbackType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($feedbackMsg); ?>
    </div>
<?php endif; ?>

<div class="msg-header">
    <div>
        <h2>📬 Komuta Raporları ve Gelen Kutusu</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Okunmamış Rapor: <strong style="color:#38bdf8;"><?php echo $unreadCount; ?></strong>
        </span>
    </div>

    <div class="bulk-actions">
        <form method="POST" action="messages.php?type=<?php echo htmlspecialchars($activeFilter); ?>" style="display:inline;">
            <button type="submit" name="mark_all_read" value="1" class="btn-bulk">✔️ Tümünü Okundu İşaretle</button>
        </form>
        <form method="POST" action="messages.php?type=<?php echo htmlspecialchars($activeFilter); ?>" style="display:inline;" onsubmit="return confirm('Okunmuş tüm raporlar silinsin mi?');">
            <button type="submit" name="clear_read_all" value="1" class="btn-bulk danger">🗑️ Okunmuşları Temizle</button>
        </form>
    </div>
</div>

<!-- KATEGORİ FİLTRE SEKMELERİ -->
<div class="tab-strip">
    <?php foreach ($tabs as $tKey => $tInfo):
        $uCnt = ($tKey === 'all') ? $unreadCount : ($counts[$tKey]['unread'] ?? 0);
    ?>
        <a href="messages.php?type=<?php echo $tKey; ?>" class="tab-btn <?php echo $activeFilter === $tKey ? 'active' : ''; ?>">
            <span><?php echo $tInfo['label']; ?></span>
            <?php if ($uCnt > 0): ?>
                <span class="tab-unread"><?php echo $uCnt; ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<!-- RAPOR LİSTESİ -->
<?php if (empty($messages)): ?>
    <div class="report-card" style="text-align:center; padding:32px; color:#64748b; font-size:13px;">
        Bu kategoride görüntülenecek rapor veya mesaj bulunmuyor.
    </div>
<?php else: ?>
    <div class="report-list">
        <?php foreach ($messages as $m):
            $isUnread = ((int)$m['is_read'] === 0);
            $mType    = htmlspecialchars($m['type'] ?? 'system');
        ?>
            <div class="report-card <?php echo $isUnread ? 'unread' : ''; ?> type-<?php echo $mType; ?>">
                <div class="report-top">
                    <h4 class="report-title">
                        <?php if ($isUnread): ?><span class="new-tag">YENİ</span><?php endif; ?>
                        <?php echo htmlspecialchars($m['subject']); ?>
                    </h4>
                    <div class="report-meta">
                        <span>🕒 <?php echo htmlspecialchars($m['created_at'] ?? ''); ?></span>
                    </div>
                </div>

                <div class="report-body"><?php echo htmlspecialchars($m['body']); ?></div>

                <div class="report-actions">
                    <?php if ($isUnread): ?>
                        <form method="POST" action="messages.php?type=<?php echo htmlspecialchars($activeFilter); ?>">
                            <input type="hidden" name="mark_read_id" value="<?php echo (int)$m['id']; ?>">
                            <button type="submit" class="btn-mini read">✔️ Okundu İşaretle</button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" action="messages.php?type=<?php echo htmlspecialchars($activeFilter); ?>">
                        <input type="hidden" name="delete_msg_id" value="<?php echo (int)$m['id']; ?>">
                        <button type="submit" class="btn-mini del">🗑️ Sil</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

    </main>
</div>
</body>
</html>