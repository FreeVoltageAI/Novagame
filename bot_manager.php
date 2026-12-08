<?php
// bot_manager.php - NovaSektör v2 Yapay Zekâ Bot Komutan Yönetim Sayfası

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/core/AiBotEngine.php';

$sessionUserId = (int)(
    $_SESSION['user_id']
    ?? $_SESSION['uid']
    ?? $_SESSION['id']
    ?? ($userId ?? 0)
);

$roleVal = strtolower((string)(
    $user['role']
    ?? $user['user_role']
    ?? ($_SESSION['role'] ?? ($_SESSION['user_role'] ?? ''))
));

if ($roleVal === '' && $sessionUserId > 0 && isset($pdo)) {
    try {
        $stmtRole = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
        $stmtRole->execute([$sessionUserId]);
        $roleVal = strtolower((string)($stmtRole->fetchColumn() ?: ''));
    } catch (Throwable $e) {}
}

// Yalnızca admin rolündeki hesap erişebilir
if ($roleVal !== 'admin') {
    echo '<div style="padding:24px;color:#fca5a5;">Bu sayfaya erişim yetkiniz yok.</div>';
    exit;
}

$botEngine = new AiBotEngine($pdo);
$botEngine->ensureBotSchema();

$alertMsg = '';
$alertOk  = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_bot') {
        $res = $botEngine->createBotAccount(
            (string)($_POST['username'] ?? ''),
            (string)($_POST['password'] ?? ''),
            (string)($_POST['personality'] ?? 'balanced'),
            (int)($_POST['tick_interval'] ?? 180),
            (string)($_POST['planet_name'] ?? '')
        );
        $alertOk  = (bool)$res['ok'];
        $alertMsg = (string)$res['msg'];
    } elseif ($action === 'toggle_bot') {
        $botEngine->toggleBot((int)($_POST['bot_user_id'] ?? 0));
        $alertOk  = true;
        $alertMsg = 'Bot durumu güncellendi.';
    } elseif ($action === 'run_now') {
        $res = $botEngine->runBotTurn((int)($_POST['bot_user_id'] ?? 0));
        $alertOk  = (bool)$res['ok'];
        $alertMsg = !empty($res['summary'])
            ? "{$res['username']} hamle yaptı: {$res['summary']}"
            : (string)($res['msg'] ?? 'Tur tamamlandı.');
    } elseif ($action === 'delete_bot') {
        $botEngine->deleteBot((int)($_POST['bot_user_id'] ?? 0));
        $alertOk  = true;
        $alertMsg = 'Bot hesabı ve kolonileri silindi.';
    }
}

$bots = $botEngine->getAllBots();
$personalityLabels = [
    'balanced'  => '⚖️ Dengeli Komutan',
    'economist' => '⛏️ Ekonomist / Madenci',
    'raider'    => '⚔️ Akıncı / Savaşçı',
];
?>

<div style="max-width:1100px;margin:0 auto;padding:18px;">
    <h2 style="margin:0 0 14px;color:#e2e8f0;">🤖 AI Bot Komutan Yönetimi</h2>

    <?php if ($alertMsg !== ''): ?>
        <div style="margin-bottom:14px;padding:12px 16px;border-radius:10px;border:1px solid <?= $alertOk ? '#22c55e' : '#ef4444' ?>;background:<?= $alertOk ? 'rgba(34,197,94,.14)' : 'rgba(239,68,68,.14)' ?>;color:#f8fafc;">
            <?= htmlspecialchars($alertMsg) ?>
        </div>
    <?php endif; ?>

    <!-- Yeni Bot Ekleme Formu -->
    <div style="background:rgba(15,23,42,.88);border:1px solid rgba(56,189,248,.25);border-radius:12px;padding:18px;margin-bottom:20px;">
        <h3 style="margin:0 0 12px;font-size:1.05rem;color:#38bdf8;">➕ Yeni AI Bot Oyuncu Oluştur</h3>
        <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;align-items:end;">
            <input type="hidden" name="action" value="create_bot">

            <div>
                <label style="display:block;font-size:.82rem;color:#94a3b8;margin-bottom:4px;">Bot Kullanıcı Adı</label>
                <input type="text" name="username" required placeholder="Örn: Komutan_Alfa"
                       style="width:100%;padding:9px 10px;border-radius:8px;border:1px solid #334155;background:#0f172a;color:#f8fafc;">
            </div>

            <div>
                <label style="display:block;font-size:.82rem;color:#94a3b8;margin-bottom:4px;">Giriş Şifresi</label>
                <input type="text" name="password" required placeholder="En az 4 karakter"
                       style="width:100%;padding:9px 10px;border-radius:8px;border:1px solid #334155;background:#0f172a;color:#f8fafc;">
            </div>

            <div>
                <label style="display:block;font-size:.82rem;color:#94a3b8;margin-bottom:4px;">Başlangıç Gezegen Adı</label>
                <input type="text" name="planet_name" placeholder="Boş bırakılırsa otomatik"
                       style="width:100%;padding:9px 10px;border-radius:8px;border:1px solid #334155;background:#0f172a;color:#f8fafc;">
            </div>

            <div>
                <label style="display:block;font-size:.82rem;color:#94a3b8;margin-bottom:4px;">Oyun Tarzı</label>
                <select name="personality" style="width:100%;padding:9px 10px;border-radius:8px;border:1px solid #334155;background:#0f172a;color:#f8fafc;">
                    <option value="balanced">⚖️ Dengeli Komutan</option>
                    <option value="economist">⛏️ Ekonomist / Madenci</option>
                    <option value="raider">⚔️ Akıncı / Savaşçı</option>
                </select>
            </div>

            <div>
                <label style="display:block;font-size:.82rem;color:#94a3b8;margin-bottom:4px;">Hamle Aralığı (Saniye)</label>
                <input type="number" name="tick_interval" value="180" min="60" max="86400"
                       style="width:100%;padding:9px 10px;border-radius:8px;border:1px solid #334155;background:#0f172a;color:#f8fafc;">
            </div>

            <div>
                <button type="submit" style="width:100%;padding:10px 14px;border:none;border-radius:8px;background:linear-gradient(135deg,#0284c7,#2563eb);color:#fff;font-weight:700;cursor:pointer;">
                    Botu Ekle
                </button>
            </div>
        </form>
    </div>

    <!-- Mevcut Botlar Tablosu -->
    <div style="background:rgba(15,23,42,.88);border:1px solid rgba(148,163,184,.2);border-radius:12px;padding:18px;overflow-x:auto;">
        <h3 style="margin:0 0 12px;font-size:1.05rem;color:#e2e8f0;">📋 Kayıtlı Bot Komutanlar (<?= count($bots) ?>)</h3>

        <?php if (empty($bots)): ?>
            <p style="color:#94a3b8;margin:0;">Henüz eklenmiş bir bot yok. Yukarıdaki formdan ilk botunu ekleyebilirsin.</p>
        <?php else: ?>
            <table style="width:100%;border-collapse:collapse;font-size:.88rem;color:#e2e8f0;">
                <thead>
                    <tr style="border-bottom:1px solid #334155;text-align:left;color:#94a3b8;">
                        <th style="padding:8px;">Komutan</th>
                        <th style="padding:8px;">Tarz</th>
                        <th style="padding:8px;">Koloni & Koordinat</th>
                        <th style="padding:8px;">Aralık</th>
                        <th style="padding:8px;">Son Hamle</th>
                        <th style="padding:8px;">Durum</th>
                        <th style="padding:8px;">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bots as $b): ?>
                        <?php
                            $coordItems = array_filter(array_map('trim', explode(',', (string)($b['planet_coords'] ?? ''))));
                        ?>
                        <tr style="border-bottom:1px solid rgba(51,65,85,.5);">
                            <td style="padding:8px;font-weight:700;"><?= htmlspecialchars($b['username']) ?></td>
                            <td style="padding:8px;"><?= $personalityLabels[$b['personality']] ?? htmlspecialchars($b['personality']) ?></td>
                            <td style="padding:8px;">
                                <div style="font-weight:600;"><?= (int)$b['planet_count'] ?> Gezegen</div>
                                <?php if (!empty($coordItems)): ?>
                                    <div style="font-size:.76rem;color:#38bdf8;line-height:1.45;margin-top:2px;">
                                        <?= htmlspecialchars(implode(' • ', $coordItems)) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding:8px;"><?= (int)$b['tick_interval'] ?> sn</td>
                            <td style="padding:8px;color:#cbd5e1;">
                                <?= htmlspecialchars($b['last_action']) ?>
                                <?php if ((int)$b['last_tick_at'] > 0): ?>
                                    <div style="font-size:.75rem;color:#64748b;"><?= date('d.m.Y H:i:s', (int)$b['last_tick_at']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="padding:8px;">
                                <?= ((int)$b['is_active'] === 1) ? '<span style="color:#4ade80;">● Aktif</span>' : '<span style="color:#f87171;">● Duraklatıldı</span>' ?>
                            </td>
                            <td style="padding:8px;white-space:nowrap;">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="run_now">
                                    <input type="hidden" name="bot_user_id" value="<?= (int)$b['user_id'] ?>">
                                    <button type="submit" style="padding:5px 9px;border:none;border-radius:6px;background:#0ea5e9;color:#fff;cursor:pointer;">▶ 1 Tur Oynat</button>
                                </form>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="toggle_bot">
                                    <input type="hidden" name="bot_user_id" value="<?= (int)$b['user_id'] ?>">
                                    <button type="submit" style="padding:5px 9px;border:none;border-radius:6px;background:#475569;color:#fff;cursor:pointer;">
                                        <?= ((int)$b['is_active'] === 1) ? 'Duraklat' : 'Başlat' ?>
                                    </button>
                                </form>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Bu botu ve gezegenlerini silmek istediğine emin misin?');">
                                    <input type="hidden" name="action" value="delete_bot">
                                    <input type="hidden" name="bot_user_id" value="<?= (int)$b['user_id'] ?>">
                                    <button type="submit" style="padding:5px 9px;border:none;border-radius:6px;background:#dc2626;color:#fff;cursor:pointer;">Sil</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>