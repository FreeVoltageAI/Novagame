<?php
// admin.php - NovaSektör v2 Kapsamlı Komuta, Maden, Bina, Tersane & Ekonomi Yönetim Paneli
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/core/AiBotEngine.php';

// =========================================================================
// === [ADMIN YETKİ KONTROLÜ] BAŞLANGICI ===
// =========================================================================
$stmtRole = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
$stmtRole->execute([$userId]);
$currentUserRole = (string)($stmtRole->fetchColumn() ?: 'player');

if ($currentUserRole !== 'admin') {
    echo '<div class="alert error">⛔ Bu alana yalnızca Sistem Yöneticisi (Admin) erişebilir.</div></main></div></body></html>';
    exit;
}

$adminMsg  = '';
$adminType = '';
$activeTab = preg_replace('/[^a-z]/', '', $_GET['tab'] ?? $_POST['active_tab'] ?? 'economy');
$botEngine = new AiBotEngine($pdo);
$botEngine->ensureBotSchema();
// =========================================================================
// === [ADMIN YETKİ KONTROLÜ] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [saveCatalogOverrides] BAŞLANGICI: Bina, Gemi ve Araştırma ayarlarını kaydeder ===
// =========================================================================
function saveCatalogOverrides(PDO $pdo, string $category, array $itemsPost): array {
    $allowedFields = [
        'building' => ['name', 'base_m', 'base_c', 'base_s', 'factor', 'base_time', 'energy'],
        'ship'     => ['name', 'metal', 'carbon', 'silicon', 'time', 'att', 'def', 'cargo', 'fuel', 'req_shipyard'],
        'research' => ['name', 'base_m', 'base_c', 'base_s', 'factor', 'base_time', 'req_lab'],
    ];

    if (!isset($allowedFields[$category])) {
        return ['ok' => false, 'msg' => 'Geçersiz kategori!'];
    }

    $fields = $allowedFields[$category];
    $stmtUpsert = $pdo->prepare("
        INSERT INTO game_overrides (category, item_key, data_json)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)
    ");

    $count = 0;
    foreach ($itemsPost as $rawKey => $vals) {
        $key = preg_replace('/[^a-z0-9_]/', '', (string)$rawKey);
        if ($key === '' || !is_array($vals)) continue;

        $cleanData = [];
        foreach ($fields as $f) {
            if (!isset($vals[$f])) continue;
            if ($f === 'name') {
                $cleanData[$f] = trim((string)$vals[$f]);
            } elseif ($f === 'factor') {
                $cleanData[$f] = max(1.01, min(5.0, (float)$vals[$f]));
            } else {
                $cleanData[$f] = max(0, (int)$vals[$f]);
            }
        }

        if (!empty($cleanData)) {
            $stmtUpsert->execute([$category, $key, json_encode($cleanData, JSON_UNESCAPED_UNICODE)]);
            $count++;
        }
    }

    return ['ok' => true, 'msg' => "{$count} adet kayıt güncellendi ve oyun motorlarına aktarıldı!"];
}
// =========================================================================
// === [saveCatalogOverrides] BİTİŞİ ===
// =========================================================================


// =========================================================================
// === [handleAdminPost] BAŞLANGICI: Form işlemlerini yönlendirir ===
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['admin_action'] ?? '';

    try {
        if ($action === 'save_mining_settings') {
            $globalMult  = max(0.0, min(100.0, (float)($_POST['mining_global_mult'] ?? 1.0)));
            $metalMult   = max(0.0, min(100.0, (float)($_POST['metal_mult'] ?? 1.0)));
            $carbonMult  = max(0.0, min(100.0, (float)($_POST['carbon_mult'] ?? 1.0)));
            $siliconMult = max(0.0, min(100.0, (float)($_POST['silicon_mult'] ?? 1.0)));
            $heliumMult  = max(0.0, min(100.0, (float)($_POST['helium3_mult'] ?? 1.0)));

            $stmtSet = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $stmtSet->execute(['mining_global_mult', (string)$globalMult]);
            $stmtSet->execute(['metal_mult', (string)$metalMult]);
            $stmtSet->execute(['carbon_mult', (string)$carbonMult]);
            $stmtSet->execute(['silicon_mult', (string)$siliconMult]);
            $stmtSet->execute(['helium3_mult', (string)$heliumMult]);

            $adminMsg  = "Maden üretim çarpanları güncellendi (Genel: {$globalMult}x)!";
            $adminType = 'success';
        } elseif ($action === 'save_pirate_settings') {
            $pirateMult    = max(0.0, min(100.0, (float)($_POST['pirate_loot_mult'] ?? 1.0)));
            $baseMetal     = max(0, (int)($_POST['pirate_base_metal'] ?? 2200));
            $baseCarbon    = max(0, (int)($_POST['pirate_base_carbon'] ?? 1500));
            $baseSilicon   = max(0, (int)($_POST['pirate_base_silicon'] ?? 900));
            $baseHelium3   = max(0, (int)($_POST['pirate_base_helium3'] ?? 180));

            $stmtSet = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $stmtSet->execute(['pirate_loot_mult', (string)$pirateMult]);
            $stmtSet->execute(['pirate_base_metal', (string)$baseMetal]);
            $stmtSet->execute(['pirate_base_carbon', (string)$baseCarbon]);
            $stmtSet->execute(['pirate_base_silicon', (string)$baseSilicon]);
            $stmtSet->execute(['pirate_base_helium3', (string)$baseHelium3]);

            $adminMsg  = "Korsan baskını ödül ayarları güncellendi (Çarpan: {$pirateMult}x)!";
            $adminType = 'success';
        } elseif ($action === 'save_site_settings') {
            $newSiteName = trim((string)($_POST['site_name'] ?? ''));
            $newSiteLogo = trim((string)($_POST['site_logo'] ?? 'assets/logo.png'));

            if (isset($_FILES['logo_file']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo((string)$_FILES['logo_file']['name'], PATHINFO_EXTENSION));
                $allowedExts = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
                if (in_array($ext, $allowedExts, true)) {
                    $assetsDir = __DIR__ . '/assets';
                    if (!is_dir($assetsDir)) {
                        @mkdir($assetsDir, 0755, true);
                    }
                    $fileName = 'custom_logo_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['logo_file']['tmp_name'], $assetsDir . '/' . $fileName)) {
                        $newSiteLogo = 'assets/' . $fileName;
                    }
                }
            }

            if ($newSiteName !== '') {
                $stmtSet = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                $stmtSet->execute(['site_name', $newSiteName]);
                $stmtSet->execute(['site_logo', $newSiteLogo !== '' ? $newSiteLogo : 'assets/logo.png']);

                $adminMsg  = "Oyun adı \"{$newSiteName}\" ve logo ayarları güncellendi!";
                $adminType = 'success';
            } else {
                $adminMsg  = 'Oyun adı boş bırakılamaz!';
                $adminType = 'error';
            }
        } elseif ($action === 'save_buildings') {
            $res = saveCatalogOverrides($pdo, 'building', $_POST['items'] ?? []);
            $adminMsg = $res['msg'];
            $adminType = $res['ok'] ? 'success' : 'error';
        } elseif ($action === 'save_ships') {
            $res = saveCatalogOverrides($pdo, 'ship', $_POST['items'] ?? []);
            $adminMsg = $res['msg'];
            $adminType = $res['ok'] ? 'success' : 'error';
        } elseif ($action === 'save_researches') {
            $res = saveCatalogOverrides($pdo, 'research', $_POST['items'] ?? []);
            $adminMsg = $res['msg'];
            $adminType = $res['ok'] ? 'success' : 'error';
        } elseif ($action === 'reset_category') {
            $cat = preg_replace('/[^a-z]/', '', $_POST['reset_cat'] ?? '');
            $pdo->prepare("DELETE FROM game_overrides WHERE category = ?")->execute([$cat]);
            $adminMsg = 'Seçili kategori varsayılan fabrika ayarlarına sıfırlandı.';
            $adminType = 'success';
        } elseif ($action === 'grant_resources') {
            $targetPid = (int)($_POST['target_planet_id'] ?? 0);
            $addM = (float)($_POST['add_metal'] ?? 0);
            $addC = (float)($_POST['add_carbon'] ?? 0);
            $addS = (float)($_POST['add_silicon'] ?? 0);
            $addH = (float)($_POST['add_helium3'] ?? 0);

            if ($targetPid > 0) {
                $pdo->prepare("
                    UPDATE planets
                    SET metal = GREATEST(0, metal + ?),
                        carbon = GREATEST(0, carbon + ?),
                        silicon = GREATEST(0, silicon + ?),
                        helium3 = GREATEST(0, helium3 + ?)
                    WHERE id = ?
                ")->execute([$addM, $addC, $addS, $addH, $targetPid]);
                $adminMsg = "Gezegen #{$targetPid} kaynak stokları güncellendi.";
                $adminType = 'success';
            }
        } elseif ($action === 'set_building_level') {
            $targetPid = (int)($_POST['target_planet_id'] ?? 0);
            $bCol      = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['building_col'] ?? ''));
            $bLv       = max(0, min(999, (int)($_POST['building_level'] ?? 0)));

            $allowedCols = ['metal_mine', 'carbon_mine', 'silicon_mine', 'helium_plant', 'solar_plant', 'fusion_reactor', 'robot_factory', 'shipyard', 'research_lab'];
            if ($targetPid > 0 && in_array($bCol, $allowedCols, true)) {
                $pdo->prepare("UPDATE planets SET `{$bCol}` = ? WHERE id = ?")->execute([$bLv, $targetPid]);
                $adminMsg  = "Gezegen #{$targetPid} için {$bCol} seviyesi Sv.{$bLv} yapıldı.";
                $adminType = 'success';
            }
        } elseif ($action === 'grant_ships') {
            $targetPid = (int)($_POST['target_planet_id'] ?? 0);
            $shipKey   = preg_replace('/[^a-z0-9_]/', '', $_POST['ship_key'] ?? '');
            $qty       = (int)($_POST['ship_qty'] ?? 0);

            if ($targetPid > 0 && $shipKey !== '' && $qty !== 0) {
                $pdo->prepare("
                    INSERT INTO planet_ships (planet_id, ship_key, quantity)
                    VALUES (?, ?, GREATEST(0, ?))
                    ON DUPLICATE KEY UPDATE quantity = GREATEST(0, quantity + ?)
                ")->execute([$targetPid, $shipKey, $qty, $qty]);
                $adminMsg = "Gezegen #{$targetPid} filosuna {$qty}x {$shipKey} işlendi.";
                $adminType = 'success';
            }
        } elseif ($action === 'recalc_shipyard') {
            $targetPid = (int)($_POST['target_planet_id'] ?? 0);
            if ($targetPid > 0 && isset($queueEngine)) {
                $queueEngine->recalculateShipyardQueue($targetPid);
                $adminMsg  = "Gezegen #{$targetPid} tersane kuyruğu yeniden hizalandı.";
                $adminType = 'success';
            }
        } elseif ($action === 'clear_stuck_queues') {
            $targetPid = (int)($_POST['target_planet_id'] ?? 0);
            if ($targetPid > 0) {
                $pdo->prepare("DELETE FROM shipyard_queue WHERE planet_id = ?")->execute([$targetPid]);
                $pdo->prepare("DELETE FROM building_queue WHERE planet_id = ?")->execute([$targetPid]);
                $adminMsg  = "Gezegen #{$targetPid} aktif bina ve tersane kuyrukları temizlendi.";
                $adminType = 'success';
            }
        } elseif ($action === 'reset_player_password') {
            $targetUid = (int)($_POST['target_user_id'] ?? 0);
            $newPass   = (string)($_POST['new_password'] ?? '');

            $stmtTargetU = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            $stmtTargetU->execute([$targetUid]);
            $targetUserRow = $stmtTargetU->fetch() ?: null;

            $passCol = null;
            if ($targetUserRow) {
                foreach (['password_hash', 'password'] as $candCol) {
                    if (array_key_exists($candCol, $targetUserRow)) {
                        $passCol = $candCol;
                        break;
                    }
                }
            }

            if (!$targetUserRow || $targetUid <= 0) {
                $adminMsg  = 'Geçerli bir oyuncu seçilmelidir!';
                $adminType = 'error';
            } elseif (mb_strlen($newPass) < 6) {
                $adminMsg  = 'Yeni şifre en az 6 karakter olmalıdır!';
                $adminType = 'error';
            } elseif (!$passCol) {
                $adminMsg  = 'users tablosunda şifre sütunu bulunamadı.';
                $adminType = 'error';
            } else {
                $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET `{$passCol}` = ? WHERE id = ?")->execute([$newHash, $targetUid]);
                $targetLabel = (string)($targetUserRow['username'] ?? ('#' . $targetUid));
                $adminMsg    = "\"{$targetLabel}\" adlı oyuncunun şifresi güncellendi.";
                $adminType   = 'success';
            }
        } elseif ($action === 'broadcast_msg') {
            $subj = trim((string)($_POST['subject'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            if ($subj !== '' && $body !== '') {
                $allUsers = $pdo->query("SELECT id FROM users")->fetchAll(PDO::FETCH_COLUMN);
                $stmtMsg  = $pdo->prepare("INSERT INTO messages (sender_id, recipient_id, subject, body, type) VALUES (NULL, ?, ?, ?, 'system')");
                foreach ($allUsers as $uid) {
                    $stmtMsg->execute([(int)$uid, '📢 ' . $subj, $body]);
                }
                $adminMsg = count($allUsers) . ' komutana sistem duyurusu gönderildi.';
                $adminType = 'success';
            }
        } elseif ($action === 'create_bot') {
            $res = $botEngine->createBotAccount(
                (string)($_POST['username'] ?? ''),
                (string)($_POST['password'] ?? ''),
                (string)($_POST['personality'] ?? 'balanced'),
                (int)($_POST['tick_interval'] ?? 180),
                (string)($_POST['planet_name'] ?? '')
            );
            if (!empty($res['ok'])) {
                $newBotName   = trim((string)($_POST['username'] ?? ''));
                $atkCooldownM = max(5, min(1440, (int)($_POST['attack_cooldown_min'] ?? 60)));
                $atkChancePct = max(0, min(100, (int)($_POST['attack_chance'] ?? 20)));
                try {
                    $stmtNewBot = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                    $stmtNewBot->execute([$newBotName]);
                    $createdUid = (int)$stmtNewBot->fetchColumn();
                    if ($createdUid > 0) {
                        $pdo->prepare("UPDATE ai_bots SET attack_cooldown = ?, attack_chance = ? WHERE user_id = ?")
                            ->execute([$atkCooldownM * 60, $atkChancePct, $createdUid]);
                    }
                } catch (Exception $e) {}
            }
            $adminMsg  = (string)$res['msg'];
            $adminType = !empty($res['ok']) ? 'success' : 'error';
        } elseif ($action === 'update_bot_attack') {
            $bUid         = (int)($_POST['bot_user_id'] ?? 0);
            $tickInt      = max(60, min(86400, (int)($_POST['tick_interval'] ?? 180)));
            $atkCooldownM = max(5, min(1440, (int)($_POST['attack_cooldown_min'] ?? 60)));
            $atkChancePct = max(0, min(100, (int)($_POST['attack_chance'] ?? 20)));
            if ($bUid > 0) {
                $pdo->prepare("DELETE FROM site_settings WHERE setting_key IN ('bot_attack_cooldown', 'bot_attack_chance')")->execute();
                $pdo->prepare("
                    UPDATE ai_bots
                    SET tick_interval = ?, attack_cooldown = ?, attack_chance = ?
                    WHERE user_id = ?
                ")->execute([$tickInt, $atkCooldownM * 60, $atkChancePct, $bUid]);
                $adminMsg  = 'Botun hamle aralığı ve saldırı sıklığı ayarları güncellendi.';
                $adminType = 'success';
            }
        } elseif ($action === 'bulk_update_bot_attack') {
            $atkCooldownM = max(5, min(1440, (int)($_POST['bulk_cooldown_min'] ?? 60)));
            $atkChancePct = max(0, min(100, (int)($_POST['bulk_attack_chance'] ?? 20)));
            $pdo->prepare("DELETE FROM site_settings WHERE setting_key IN ('bot_attack_cooldown', 'bot_attack_chance')")->execute();
            $pdo->prepare("UPDATE ai_bots SET attack_cooldown = ?, attack_chance = ?")
                ->execute([$atkCooldownM * 60, $atkChancePct]);
            $adminMsg  = "Tüm botlar için saldırı bekleme süresi {$atkCooldownM} dk ve saldırı ihtimali %{$atkChancePct} olarak güncellendi.";
            $adminType = 'success';
        } elseif ($action === 'toggle_bot') {
            $botEngine->toggleBot((int)($_POST['bot_user_id'] ?? 0));
            $adminMsg  = 'Bot durumu güncellendi.';
            $adminType = 'success';
        } elseif ($action === 'run_bot_now') {
            $res = $botEngine->runBotTurn((int)($_POST['bot_user_id'] ?? 0));
            $adminMsg  = !empty($res['summary'])
                ? "{$res['username']} hamle yaptı: {$res['summary']}"
                : (string)($res['msg'] ?? 'Bot turu tamamlandı.');
            $adminType = !empty($res['ok']) ? 'success' : 'error';
        } elseif ($action === 'delete_bot') {
            $botEngine->deleteBot((int)($_POST['bot_user_id'] ?? 0));
            $adminMsg  = 'Bot hesabı ve kolonileri silindi.';
            $adminType = 'success';
        } elseif ($action === 'clear_log') {
            $targetLog     = (($_POST['log_file'] ?? 'bot_cron') === 'system') ? 'system.log' : 'bot_cron.log';
            $logTargetPath = __DIR__ . '/logs/' . $targetLog;
            if (is_file($logTargetPath)) {
                @file_put_contents($logTargetPath, '[' . date('Y-m-d H:i:s') . "] Log yönetici tarafından temizlendi.\n");
            }
            $adminMsg  = "{$targetLog} dosyası temizlendi.";
            $adminType = 'success';
        } elseif ($action === 'clear_attack_logs') {
            $pdo->exec("DROP TABLE IF EXISTS combat_logs");
            $atkLogPath = __DIR__ . '/logs/attacks.log';
            if (is_file($atkLogPath)) {
                @file_put_contents($atkLogPath, '[' . date('Y-m-d H:i:s') . "] Saldırı logları yönetici tarafından temizlendi.\n");
            }
            $adminMsg  = 'Tüm saldırı logları temizlendi.';
            $adminType = 'success';
        }
    } catch (Exception $e) {
        $adminMsg  = 'İşlem hatası: ' . $e->getMessage();
        $adminType = 'error';
    }
}
// =========================================================================
// === [handleAdminPost] BİTİŞİ ===
// =========================================================================

// Güncel site, maden & korsan ödül ayarlarını oku
$currentSiteName = defined('GAME_NAME') ? GAME_NAME : 'NovaSektör v2';
$currentSiteLogo = defined('GAME_LOGO') ? GAME_LOGO : 'assets/logo.png';
$miningSettings  = [
    'mining_global_mult' => '1.0',
    'metal_mult'         => '1.0',
    'carbon_mult'        => '1.0',
    'silicon_mult'       => '1.0',
    'helium3_mult'       => '1.0',
];
$pirateSettings  = [
    'pirate_loot_mult'    => '1.0',
    'pirate_base_metal'   => '2200',
    'pirate_base_carbon'  => '1500',
    'pirate_base_silicon' => '900',
    'pirate_base_helium3' => '180',
];

try {
    $stmtS = $pdo->query("SELECT setting_key, setting_value FROM site_settings");
    foreach ($stmtS->fetchAll() as $sr) {
        $k = (string)$sr['setting_key'];
        if ($k === 'site_name' && trim((string)$sr['setting_value']) !== '') {
            $currentSiteName = (string)$sr['setting_value'];
        } elseif ($k === 'site_logo' && trim((string)$sr['setting_value']) !== '') {
            $currentSiteLogo = (string)$sr['setting_value'];
        } elseif (isset($miningSettings[$k])) {
            $miningSettings[$k] = (string)$sr['setting_value'];
        } elseif (isset($pirateSettings[$k])) {
            $pirateSettings[$k] = (string)$sr['setting_value'];
        }
    }
} catch (Exception $e) {}

$buildingsCatalog  = $buildEngine->getBuildingCatalog();
$shipsCatalog      = $techShipEngine->getShipCatalog();
$researchesCatalog = $techShipEngine->getResearchCatalog();

$allUsers = $pdo->query("
    SELECT id, username, role
    FROM users
    ORDER BY id ASC
")->fetchAll();

$allPlanets = $pdo->query("
    SELECT p.id, p.planet_name, p.galaxy, p.system, p.position, u.username, u.role
    FROM planets p
    JOIN users u ON u.id = p.user_id
    ORDER BY u.id ASC, p.id ASC
")->fetchAll();

$bots = $activeTab === 'bots' ? $botEngine->getAllBots() : [];
$personalityLabels = [
    'balanced'  => '⚖️ Dengeli Komutan',
    'economist' => '⛏️ Ekonomist / Madenci',
    'raider'    => '⚔️ Akıncı / Savaşçı',
];

$logPath = __DIR__ . '/logs/system.log';
$recentLogs = '';
if (is_file($logPath)) {
    $lines = @file($logPath, FILE_IGNORE_NEW_LINES) ?: [];
    $recentLogs = implode("\n", array_slice($lines, -25));
}
?>

<style>
    .adm-header { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .adm-header h2 { margin: 0; font-size: 17px; color: #f8fafc; }
    .adm-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
    .adm-tab { background: #0f172a; border: 1px solid #1e293b; color: #94a3b8; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 12.5px; font-weight: 700; }
    .adm-tab:hover { border-color: #38bdf8; color: #fff; }
    .adm-tab.active { background: #1d4ed8; border-color: #3b82f6; color: #fff; }

    .adm-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 16px; margin-bottom: 18px; }
    .adm-card h3 { margin: 0 0 12px 0; font-size: 15px; color: #f1f5f9; border-bottom: 1px solid #1e293b; padding-bottom: 8px; display: flex; justify-content: space-between; align-items: center; }
    .adm-table-wrap { overflow-x: auto; }
    .adm-table { width: 100%; border-collapse: collapse; font-size: 12px; }
    .adm-table th { background: #090d16; color: #94a3b8; text-align: left; padding: 8px 8px; border-bottom: 1px solid #1e293b; font-size: 11px; white-space: nowrap; }
    .adm-table td { padding: 6px 6px; border-bottom: 1px solid #1e293b; vertical-align: middle; }
    .adm-in { background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 5px 7px; border-radius: 5px; font-size: 12px; width: 78px; }
    .adm-in.name { width: 155px; }
    .adm-in:focus { outline: none; border-color: #38bdf8; }

    .adm-actions { display: flex; justify-content: space-between; align-items: center; margin-top: 14px; flex-wrap: wrap; gap: 10px; }
    .btn-save { background: #16a34a; color: #fff; border: none; padding: 9px 18px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; }
    .btn-save:hover { background: #15803d; }
    .btn-reset { background: #7f1d1d; color: #fecaca; border: 1px solid #991b1b; padding: 7px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; }
    .btn-sub { background: #0284c7; color: #fff; border: none; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; }
    .adm-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
    .adm-field { margin-bottom: 10px; }
    .adm-field label { display: block; font-size: 11.5px; color: #94a3b8; margin-bottom: 4px; font-weight: 600; }
    .adm-field input, .adm-field select, .adm-field textarea { width: 100%; background: #090d16; border: 1px solid #334155; color: #f8fafc; padding: 8px 10px; border-radius: 6px; font-size: 12.5px; }
    .log-box { background: #090d16; border: 1px solid #1e293b; border-radius: 6px; padding: 10px; color: #94a3b8; font-family: monospace; font-size: 11px; max-height: 220px; overflow-y: auto; white-space: pre-wrap; }
</style>

<?php if ($adminMsg !== ''): ?>
    <div class="alert <?php echo $adminType; ?>">
        <?php echo ($adminType === 'success' ? '✅ ' : '⚠️ ') . htmlspecialchars($adminMsg); ?>
    </div>
<?php endif; ?>

<div class="adm-header">
    <div>
        <h2>🛡️ <?php echo htmlspecialchars($currentSiteName); ?> — Merkezi Admin & Denge Yönetim Paneli</h2>
        <span style="font-size:12px; color:#94a3b8;">Maden çarpanları, korsan ödülleri, bina/tersane/araştırma dengeleri, AI botlar, saldırı logları ve oyuncu kolonileri</span>
    </div>
    <span style="background:#1e293b; color:#38bdf8; padding:5px 10px; border-radius:6px; font-size:11.5px; font-weight:700;">Yetki: ADMIN</span>
</div>

<div class="adm-tabs">
    <a href="admin.php?tab=economy" class="adm-tab <?php echo $activeTab === 'economy' ? 'active' : ''; ?>">⛏️ Maden & Üretim</a>
    <a href="admin.php?tab=pirates" class="adm-tab <?php echo $activeTab === 'pirates' ? 'active' : ''; ?>">🏴‍☠️ Korsan Ödülleri</a>
    <a href="admin.php?tab=buildings" class="adm-tab <?php echo $activeTab === 'buildings' ? 'active' : ''; ?>">🏗️ Bina Yönetimi</a>
    <a href="admin.php?tab=ships" class="adm-tab <?php echo $activeTab === 'ships' ? 'active' : ''; ?>">🚀 Tersane & Gemi</a>
    <a href="admin.php?tab=researches" class="adm-tab <?php echo $activeTab === 'researches' ? 'active' : ''; ?>">🔬 Araştırma</a>
    <a href="admin.php?tab=bots" class="adm-tab <?php echo $activeTab === 'bots' ? 'active' : ''; ?>">🤖 AI Botlar</a>
    <a href="admin.php?tab=attacks" class="adm-tab <?php echo $activeTab === 'attacks' ? 'active' : ''; ?>">⚔️ Saldırı Logları</a>
    <a href="admin.php?tab=inspect" class="adm-tab <?php echo $activeTab === 'inspect' ? 'active' : ''; ?>">🔍 Oyuncu İnceleme</a>
    <a href="admin.php?tab=players" class="adm-tab <?php echo $activeTab === 'players' ? 'active' : ''; ?>">👥 Oyuncu & Kuyruk</a>
    <a href="admin.php?tab=logs" class="adm-tab <?php echo $activeTab === 'logs' ? 'active' : ''; ?>">📜 Log Okuyucu</a>
    <a href="admin.php?tab=settings" class="adm-tab <?php echo $activeTab === 'settings' ? 'active' : ''; ?>">⚙️ Genel Ayarlar</a>
</div>

<?php if ($activeTab === 'economy'): ?>
    <div class="adm-card">
        <h3>⛏️ Maden & Saatlik Üretim Çarpanları</h3>
        <form method="POST" action="admin.php?tab=economy">
            <input type="hidden" name="admin_action" value="save_mining_settings">
            <div class="adm-grid-2">
                <div>
                    <div class="adm-field">
                        <label>⚡ Genel Üretim Çarpanı (Tüm madenler için çarpan — örn. 1.0, 2.0, 5.0)</label>
                        <input type="number" step="0.1" min="0" max="100" name="mining_global_mult" value="<?php echo htmlspecialchars($miningSettings['mining_global_mult']); ?>" required>
                    </div>
                    <div class="adm-field">
                        <label>🔹 Metal Çarpanı</label>
                        <input type="number" step="0.1" min="0" max="100" name="metal_mult" value="<?php echo htmlspecialchars($miningSettings['metal_mult']); ?>" required>
                    </div>
                    <div class="adm-field">
                        <label>🟢 Karbon Çarpanı</label>
                        <input type="number" step="0.1" min="0" max="100" name="carbon_mult" value="<?php echo htmlspecialchars($miningSettings['carbon_mult']); ?>" required>
                    </div>
                </div>
                <div>
                    <div class="adm-field">
                        <label>🟣 Silisyum Çarpanı</label>
                        <input type="number" step="0.1" min="0" max="100" name="silicon_mult" value="<?php echo htmlspecialchars($miningSettings['silicon_mult']); ?>" required>
                    </div>
                    <div class="adm-field">
                        <label>⛽ Helyum-3 Çarpanı</label>
                        <input type="number" step="0.1" min="0" max="100" name="helium3_mult" value="<?php echo htmlspecialchars($miningSettings['helium3_mult']); ?>" required>
                    </div>
                </div>
            </div>
            <div class="adm-actions">
                <span style="font-size:11.5px; color:#94a3b8;">* Kaydedildiğinde `EconomyEngine::getHourlyProduction()` tüm koloniler için yeni çarpanları kullanır.</span>
                <button type="submit" class="btn-save">💾 Maden Ayarlarını Kaydet</button>
            </div>
        </form>
    </div>

<?php elseif ($activeTab === 'pirates'): ?>
    <div class="adm-card">
        <h3>🏴‍☠️ Korsan Baskını Ganimet & Ödül Ayarları</h3>
        <form method="POST" action="admin.php?tab=pirates">
            <input type="hidden" name="admin_action" value="save_pirate_settings">
            <div class="adm-grid-2">
                <div>
                    <div class="adm-field">
                        <label>⚡ Genel Ganimet Çarpanı (örn. 1.0 varsayılan, 2.0 iki kat ödül)</label>
                        <input type="number" step="0.1" min="0" max="100" name="pirate_loot_mult" value="<?php echo htmlspecialchars($pirateSettings['pirate_loot_mult']); ?>" required>
                    </div>
                    <div class="adm-field">
                        <label>🔹 Temel Metal Ödülü (Varsayılan: 2200)</label>
                        <input type="number" step="1" min="0" name="pirate_base_metal" value="<?php echo htmlspecialchars($pirateSettings['pirate_base_metal']); ?>" required>
                    </div>
                    <div class="adm-field">
                        <label>🟢 Temel Karbon Ödülü (Varsayılan: 1500)</label>
                        <input type="number" step="1" min="0" name="pirate_base_carbon" value="<?php echo htmlspecialchars($pirateSettings['pirate_base_carbon']); ?>" required>
                    </div>
                </div>
                <div>
                    <div class="adm-field">
                        <label>🟣 Temel Silisyum Ödülü (Varsayılan: 900)</label>
                        <input type="number" step="1" min="0" name="pirate_base_silicon" value="<?php echo htmlspecialchars($pirateSettings['pirate_base_silicon']); ?>" required>
                    </div>
                    <div class="adm-field">
                        <label>⛽ Temel Helyum-3 Ödülü (Varsayılan: 180)</label>
                        <input type="number" step="1" min="0" name="pirate_base_helium3" value="<?php echo htmlspecialchars($pirateSettings['pirate_base_helium3']); ?>" required>
                    </div>
                </div>
            </div>
            <div class="adm-actions">
                <span style="font-size:11.5px; color:#94a3b8;">* Korsan seviyesi arttıkça ödül katlanarak büyür; değişiklikler bir sonraki korsan baskınında geçerli olur.</span>
                <button type="submit" class="btn-save">💾 Korsan Ödüllerini Kaydet</button>
            </div>
        </form>
    </div>

<?php elseif ($activeTab === 'buildings'): ?>
    <div class="adm-card">
        <h3>
            <span>🏗️ Tesis & Bina Maliyet Ayarları</span>
            <form method="POST" action="admin.php?tab=buildings" onsubmit="return confirm('Tüm bina ayarları varsayılan değerlere dönsün mü?');">
                <input type="hidden" name="admin_action" value="reset_category">
                <input type="hidden" name="reset_cat" value="building">
                <button type="submit" class="btn-reset">↺ Varsayılanlara Sıfırla</button>
            </form>
        </h3>
        <form method="POST" action="admin.php?tab=buildings">
            <input type="hidden" name="admin_action" value="save_buildings">
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Anahtar</th>
                            <th>Bina Adı</th>
                            <th>🔹 Metal</th>
                            <th>🟢 Karbon</th>
                            <th>🟣 Silisyum</th>
                            <th>📈 Çarpan</th>
                            <th>⏱️ Süre (sn)</th>
                            <th>⚡ Enerji</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($buildingsCatalog as $k => $b): ?>
                            <tr>
                                <td style="color:#64748b; font-family:monospace;"><?php echo htmlspecialchars($k); ?></td>
                                <td><input type="text" class="adm-in name" name="items[<?php echo $k; ?>][name]" value="<?php echo htmlspecialchars($b['name']); ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_m]" value="<?php echo (int)$b['base_m']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_c]" value="<?php echo (int)$b['base_c']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_s]" value="<?php echo (int)$b['base_s']; ?>"></td>
                                <td><input type="number" step="0.05" class="adm-in" name="items[<?php echo $k; ?>][factor]" value="<?php echo (float)$b['factor']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_time]" value="<?php echo (int)$b['base_time']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][energy]" value="<?php echo (int)($b['energy'] ?? 0); ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="adm-actions">
                <span style="font-size:11.5px; color:#94a3b8;">* Değişiklikler bir sonraki bina yükseltmesinde anında geçerli olur.</span>
                <button type="submit" class="btn-save">💾 Bina Ayarlarını Kaydet</button>
            </div>
        </form>
    </div>

<?php elseif ($activeTab === 'ships'): ?>
    <div class="adm-card">
        <h3>
            <span>🚀 Uzay Tersanesi & Gemi Maliyet / Stat Ayarları</span>
            <form method="POST" action="admin.php?tab=ships" onsubmit="return confirm('Tüm gemi ayarları varsayılan değerlere dönsün mü?');">
                <input type="hidden" name="admin_action" value="reset_category">
                <input type="hidden" name="reset_cat" value="ship">
                <button type="submit" class="btn-reset">↺ Varsayılanlara Sıfırla</button>
            </form>
        </h3>
        <form method="POST" action="admin.php?tab=ships">
            <input type="hidden" name="admin_action" value="save_ships">
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Gemi Adı</th>
                            <th>🔹 Metal</th>
                            <th>🟢 Karbon</th>
                            <th>🟣 Silisyum</th>
                            <th>⏱️ Süre</th>
                            <th>⚔️ Saldırı</th>
                            <th>🛡️ Zırh</th>
                            <th>📦 Kargo</th>
                            <th>⛽ Yakıt</th>
                            <th>🏭 Tersane</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shipsCatalog as $k => $s): ?>
                            <tr>
                                <td><input type="text" class="adm-in name" name="items[<?php echo $k; ?>][name]" value="<?php echo htmlspecialchars($s['name']); ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][metal]" value="<?php echo (int)$s['metal']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][carbon]" value="<?php echo (int)$s['carbon']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][silicon]" value="<?php echo (int)$s['silicon']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][time]" value="<?php echo (int)$s['time']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][att]" value="<?php echo (int)$s['att']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][def]" value="<?php echo (int)$s['def']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][cargo]" value="<?php echo (int)$s['cargo']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][fuel]" value="<?php echo (int)$s['fuel']; ?>"></td>
                                <td><input type="number" class="adm-in" style="width:55px;" name="items[<?php echo $k; ?>][req_shipyard]" value="<?php echo (int)$s['req_shipyard']; ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="adm-actions">
                <span style="font-size:11.5px; color:#94a3b8;">* Saldırı, Zırh ve Kargo değişiklikleri anında uygulanır.</span>
                <button type="submit" class="btn-save">💾 Tersane & Gemi Ayarlarını Kaydet</button>
            </div>
        </form>
    </div>

<?php elseif ($activeTab === 'researches'): ?>
    <div class="adm-card">
        <h3>
            <span>🔬 Bilimsel Araştırma Maliyet & Süre Ayarları</span>
            <form method="POST" action="admin.php?tab=researches" onsubmit="return confirm('Tüm araştırma ayarları varsayılan değerlere dönsün mü?');">
                <input type="hidden" name="admin_action" value="reset_category">
                <input type="hidden" name="reset_cat" value="research">
                <button type="submit" class="btn-reset">↺ Varsayılanlara Sıfırla</button>
            </form>
        </h3>
        <form method="POST" action="admin.php?tab=researches">
            <input type="hidden" name="admin_action" value="save_researches">
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Anahtar</th>
                            <th>Teknoloji Adı</th>
                            <th>🔹 Metal</th>
                            <th>🟢 Karbon</th>
                            <th>🟣 Silisyum</th>
                            <th>📈 Çarpan</th>
                            <th>⏱️ Süre (sn)</th>
                            <th>🧪 Min Lab</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($researchesCatalog as $k => $r): ?>
                            <tr>
                                <td style="color:#64748b; font-family:monospace;"><?php echo htmlspecialchars($k); ?></td>
                                <td><input type="text" class="adm-in name" name="items[<?php echo $k; ?>][name]" value="<?php echo htmlspecialchars($r['name']); ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_m]" value="<?php echo (int)$r['base_m']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_c]" value="<?php echo (int)$r['base_c']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_s]" value="<?php echo (int)$r['base_s']; ?>"></td>
                                <td><input type="number" step="0.05" class="adm-in" name="items[<?php echo $k; ?>][factor]" value="<?php echo (float)$r['factor']; ?>"></td>
                                <td><input type="number" class="adm-in" name="items[<?php echo $k; ?>][base_time]" value="<?php echo (int)$r['base_time']; ?>"></td>
                                <td><input type="number" class="adm-in" style="width:60px;" name="items[<?php echo $k; ?>][req_lab]" value="<?php echo (int)$r['req_lab']; ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="adm-actions">
                <span style="font-size:11.5px; color:#94a3b8;">* Teknoloji maliyet ve laboratuvar gereksinimleri tüm oyuncular için güncellenir.</span>
                <button type="submit" class="btn-save">💾 Araştırma Ayarlarını Kaydet</button>
            </div>
        </form>
    </div>

<?php elseif ($activeTab === 'bots'): ?>
    <div class="adm-card">
        <h3>➕ Yeni AI Bot Oyuncu Oluştur</h3>
        <form method="POST" action="admin.php?tab=bots" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:10px;align-items:end;">
            <input type="hidden" name="admin_action" value="create_bot">
            <div class="adm-field" style="margin-bottom:0;">
                <label>Bot Kullanıcı Adı</label>
                <input type="text" name="username" required placeholder="Örn: Komutan_Alfa">
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Giriş Şifresi</label>
                <input type="text" name="password" required placeholder="En az 4 karakter">
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Başlangıç Gezegen Adı</label>
                <input type="text" name="planet_name" placeholder="Boşsa otomatik">
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Oyun Tarzı</label>
                <select name="personality">
                    <option value="balanced">⚖️ Dengeli Komutan</option>
                    <option value="economist">⛏️ Ekonomist / Madenci</option>
                    <option value="raider">⚔️ Akıncı / Savaşçı</option>
                </select>
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Hamle Aralığı (sn)</label>
                <input type="number" name="tick_interval" value="180" min="60" max="86400">
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Saldırı Bekleme (dk)</label>
                <input type="number" name="attack_cooldown_min" value="60" min="5" max="1440">
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Saldırı İhtimali (%)</label>
                <input type="number" name="attack_chance" value="20" min="0" max="100">
            </div>
            <div>
                <button type="submit" class="btn-save" style="width:100%;">Botu Ekle</button>
            </div>
        </form>
    </div>

    <div class="adm-card">
        <h3>⚔️ Tüm Botlar İçin Toplu Saldırı Sıklığı Ayarı</h3>
        <form method="POST" action="admin.php?tab=bots" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;align-items:end;">
            <input type="hidden" name="admin_action" value="bulk_update_bot_attack">
            <div class="adm-field" style="margin-bottom:0;">
                <label>Saldırılar Arası Minimum Bekleme (Dakika)</label>
                <input type="number" name="bulk_cooldown_min" value="60" min="5" max="1440" required>
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Tur Başına PvP Saldırı İhtimali (%0 - %100)</label>
                <input type="number" name="bulk_attack_chance" value="20" min="0" max="100" required>
            </div>
            <div>
                <button type="submit" class="btn-sub" style="width:100%;padding:9px 14px;">⚡ Tüm Botlara Uygula</button>
            </div>
        </form>
        <div style="font-size:11px;color:#94a3b8;margin-top:8px;">
            * Not: Ekonomist tarzındaki botlar bu ayardan bağımsız olarak PvP saldırısı başlatmaz. İhtimali <strong>0</strong> yaparsanız botlar oyunculara hiç saldırmaz (sadece korsan avlar).
        </div>
    </div>

    <div class="adm-card">
        <h3>📋 Kayıtlı Bot Komutanlar (<?php echo count($bots); ?>)</h3>
        <?php if (empty($bots)): ?>
            <p style="color:#94a3b8;margin:0;">Henüz eklenmiş bir bot yok. Yukarıdaki formdan ilk botunu ekleyebilirsin.</p>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Komutan</th>
                            <th>Tarz</th>
                            <th>Koloni & Koordinat</th>
                            <th>Hamle & Saldırı Ayarı</th>
                            <th>Son Hamle</th>
                            <th>Durum</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bots as $b): ?>
                            <?php
                                $coordItems = array_filter(array_map('trim', explode(',', (string)($b['planet_coords'] ?? ''))));
                                $cdMin      = max(5, (int)round(((int)($b['attack_cooldown'] ?? 3600)) / 60));
                                $atkPct     = (int)($b['attack_chance'] ?? 20);
                                $lastAtkTs  = (int)($b['last_attack_at'] ?? 0);
                            ?>
                            <tr>
                                <td style="font-weight:700;color:#f8fafc;"><?php echo htmlspecialchars($b['username']); ?></td>
                                <td><?php echo $personalityLabels[$b['personality']] ?? htmlspecialchars($b['personality']); ?></td>
                                <td>
                                    <div style="font-weight:600;"><?php echo (int)$b['planet_count']; ?> Gezegen</div>
                                    <?php if (!empty($coordItems)): ?>
                                        <div style="font-size:11px;color:#38bdf8;line-height:1.4;margin-top:2px;">
                                            <?php echo htmlspecialchars(implode(' • ', $coordItems)); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="min-width:255px;">
                                    <form method="POST" action="admin.php?tab=bots" style="display:flex;gap:5px;align-items:center;flex-wrap:wrap;">
                                        <input type="hidden" name="admin_action" value="update_bot_attack">
                                        <input type="hidden" name="bot_user_id" value="<?php echo (int)$b['user_id']; ?>">
                                        <label style="font-size:10.5px;color:#94a3b8;" title="Hamle Aralığı (sn)">
                                            Tur:<input type="number" class="adm-in" style="width:58px;padding:3px 5px;" name="tick_interval" value="<?php echo (int)$b['tick_interval']; ?>" min="60" max="86400">sn
                                        </label>
                                        <label style="font-size:10.5px;color:#94a3b8;" title="Saldırı Bekleme Süresi (dk)">
                                            Bekle:<input type="number" class="adm-in" style="width:52px;padding:3px 5px;" name="attack_cooldown_min" value="<?php echo $cdMin; ?>" min="5" max="1440">dk
                                        </label>
                                        <label style="font-size:10.5px;color:#94a3b8;" title="Saldırı İhtimali (%)">
                                            %<input type="number" class="adm-in" style="width:46px;padding:3px 5px;" name="attack_chance" value="<?php echo $atkPct; ?>" min="0" max="100">
                                        </label>
                                        <button type="submit" class="btn-save" style="padding:4px 8px;font-size:11px;">Kaydet</button>
                                    </form>
                                    <?php if ($lastAtkTs > 0): ?>
                                        <div style="font-size:10.5px;color:#f59e0b;margin-top:3px;">
                                            Son saldırı: <?php echo date('d.m.Y H:i', $lastAtkTs); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="color:#cbd5e1;">
                                    <?php echo htmlspecialchars($b['last_action']); ?>
                                    <?php if ((int)$b['last_tick_at'] > 0): ?>
                                        <div style="font-size:10.5px;color:#64748b;"><?php echo date('d.m.Y H:i:s', (int)$b['last_tick_at']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo ((int)$b['is_active'] === 1) ? '<span style="color:#4ade80;">● Aktif</span>' : '<span style="color:#f87171;">● Duraklatıldı</span>'; ?>
                                </td>
                                <td style="white-space:nowrap;">
                                    <form method="POST" action="admin.php?tab=bots" style="display:inline;">
                                        <input type="hidden" name="admin_action" value="run_bot_now">
                                        <input type="hidden" name="bot_user_id" value="<?php echo (int)$b['user_id']; ?>">
                                        <button type="submit" class="btn-sub" style="padding:5px 9px;">▶ 1 Tur</button>
                                    </form>
                                    <form method="POST" action="admin.php?tab=bots" style="display:inline;">
                                        <input type="hidden" name="admin_action" value="toggle_bot">
                                        <input type="hidden" name="bot_user_id" value="<?php echo (int)$b['user_id']; ?>">
                                        <button type="submit" class="btn-sub" style="padding:5px 9px;background:#475569;">
                                            <?php echo ((int)$b['is_active'] === 1) ? 'Duraklat' : 'Başlat'; ?>
                                        </button>
                                    </form>
                                    <form method="POST" action="admin.php?tab=bots" style="display:inline;" onsubmit="return confirm('Bu botu ve gezegenlerini silmek istediğine emin misin?');">
                                        <input type="hidden" name="admin_action" value="delete_bot">
                                        <input type="hidden" name="bot_user_id" value="<?php echo (int)$b['user_id']; ?>">
                                        <button type="submit" class="btn-reset" style="padding:5px 9px;">Sil</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($activeTab === 'attacks'): ?>
    <?php
        $atkSearch = trim((string)($_GET['aq'] ?? ''));
        $atkLimit  = max(10, min(200, (int)($_GET['alimit'] ?? 50)));
        $attackRows = [];

        try {
            $chkLogs = $pdo->query("SHOW TABLES LIKE 'combat_logs'")->fetchColumn();
            if ($chkLogs) {
                $sqlAtk = "
                    SELECT *
                    FROM combat_logs
                    WHERE 1=1
                ";
                $paramsAtk = [];
                if ($atkSearch !== '') {
                    $sqlAtk .= " AND (
                        attacker_name LIKE ? OR defender_name LIKE ?
                        OR origin_planet_name LIKE ? OR target_planet_name LIKE ?
                        OR attacker_units_summary LIKE ? OR defender_units_summary LIKE ?
                        OR attacker_losses_summary LIKE ? OR defender_losses_summary LIKE ?
                    )";
                    $like = '%' . $atkSearch . '%';
                    $paramsAtk = [$like, $like, $like, $like, $like, $like, $like, $like];
                }
                $sqlAtk .= " ORDER BY id DESC LIMIT " . (int)$atkLimit;
                $stmtAtk = $pdo->prepare($sqlAtk);
                $stmtAtk->execute($paramsAtk);
                $attackRows = $stmtAtk->fetchAll();
            }
        } catch (Exception $e) {}
    ?>
    <div class="adm-card">
        <h3>
            <span>⚔️ PvP Saldırı, Birim & Kayıp Logları (<?php echo count($attackRows); ?>)</span>
            <form method="POST" action="admin.php?tab=attacks" onsubmit="return confirm('Tüm saldırı logları silinsin mi?');">
                <input type="hidden" name="admin_action" value="clear_attack_logs">
                <button type="submit" class="btn-reset">🗑️ Saldırı Loglarını Temizle</button>
            </form>
        </h3>

        <form method="GET" action="admin.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end;margin-bottom:14px;">
            <input type="hidden" name="tab" value="attacks">
            <div class="adm-field" style="margin-bottom:0;">
                <label>Komutan / Gezegen / Birim Filtresi</label>
                <input type="text" name="aq" value="<?php echo htmlspecialchars($atkSearch); ?>" placeholder="Örn: Komutan_Alfa, Avcı, Koloni">
            </div>
            <div class="adm-field" style="margin-bottom:0;">
                <label>Kayıt Limiti</label>
                <select name="alimit">
                    <?php foreach ([25, 50, 100, 200] as $lim): ?>
                        <option value="<?php echo $lim; ?>" <?php echo $atkLimit === $lim ? 'selected' : ''; ?>>Son <?php echo $lim; ?> saldırı</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn-sub" style="width:100%;">🔍 Filtrele / Yenile</button>
            </div>
        </form>

        <?php if (empty($attackRows)): ?>
            <p style="color:#94a3b8;margin:0;">Henüz kayıtlı PvP saldırı logu bulunmuyor.</p>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Tarih</th>
                            <th>Saldıran</th>
                            <th>Saldıran Birimler</th>
                            <th>Savunan Birimler</th>
                            <th>Saldıran Kayıp</th>
                            <th>Savunan Kayıp</th>
                            <th>Sonuç & Yağma</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attackRows as $ar): ?>
                            <?php
                                $isAttWin = stripos((string)($ar['outcome'] ?? ''), 'SALDIRAN') !== false;
                                $attUnitsTxt  = (string)($ar['attacker_units_summary'] ?? 'Birim yok');
                                $defUnitsTxt  = (string)($ar['defender_units_summary'] ?? 'Savunma birimi yok');
                                $attLossesTxt = (string)($ar['attacker_losses_summary'] ?? 'Kayıp yok');
                                $defLossesTxt = (string)($ar['defender_losses_summary'] ?? 'Kayıp yok');
                            ?>
                            <tr>
                                <td style="white-space:nowrap;color:#94a3b8;font-size:11px;">
                                    <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string)$ar['created_at']))); ?>
                                </td>
                                <td style="min-width:165px;">
                                    <div style="font-weight:700;color:#f87171;">⚔️ <?php echo htmlspecialchars((string)$ar['attacker_name']); ?></div>
                                    <div style="font-size:10.5px;color:#94a3b8;">
                                        <?php echo htmlspecialchars((string)$ar['origin_planet_name'] . ' ' . (string)$ar['origin_coord']); ?>
                                    </div>
                                    <div style="font-size:11px;color:#38bdf8;margin-top:3px;">
                                        🛡️ → <?php echo htmlspecialchars((string)$ar['defender_name']); ?>
                                        <span style="color:#64748b;">(<?php echo htmlspecialchars((string)$ar['target_planet_name'] . ' ' . (string)$ar['target_coord']); ?>)</span>
                                    </div>
                                </td>
                                <td style="min-width:160px;color:#e2e8f0;"><?php echo htmlspecialchars($attUnitsTxt); ?></td>
                                <td style="min-width:160px;color:#e2e8f0;"><?php echo htmlspecialchars($defUnitsTxt); ?></td>
                                <td style="min-width:150px;color:#fca5a5;font-weight:600;"><?php echo htmlspecialchars($attLossesTxt); ?></td>
                                <td style="min-width:150px;color:#fdba74;font-weight:600;"><?php echo htmlspecialchars($defLossesTxt); ?></td>
                                <td style="min-width:150px;">
                                    <div style="font-weight:700;color:<?php echo $isAttWin ? '#4ade80' : '#f87171'; ?>;">
                                        <?php echo htmlspecialchars((string)$ar['outcome']); ?>
                                    </div>
                                    <div style="font-size:10.5px;color:#94a3b8;margin-top:2px;">
                                        M: <?php echo number_format((float)$ar['loot_metal']); ?> |
                                        K: <?php echo number_format((float)$ar['loot_carbon']); ?> |
                                        S: <?php echo number_format((float)$ar['loot_silicon']); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($activeTab === 'inspect'): ?>
    <?php
        $inspUserId = (int)($_GET['uid'] ?? ($allUsers[0]['id'] ?? 0));

        $inspUser = null;
        foreach ($allUsers as $uRow) {
            if ((int)$uRow['id'] === $inspUserId) {
                $inspUser = $uRow;
                break;
            }
        }
        if (!$inspUser && !empty($allUsers)) {
            $inspUser   = $allUsers[0];
            $inspUserId = (int)$inspUser['id'];
        }

        // Seçili oyuncunun TÜM gezegenlerini çek
        $inspPlanets = [];
        if ($inspUserId > 0) {
            $stmtP = $pdo->prepare("SELECT * FROM planets WHERE user_id = ? ORDER BY id ASC");
            $stmtP->execute([$inspUserId]);
            $inspPlanets = $stmtP->fetchAll();
        }

        // Araştırma seviyelerini user_research tablosundan çek
        $inspResearches = [];
        if ($inspUserId > 0) {
            try {
                $stmtR = $pdo->prepare("SELECT research_key, level FROM user_research WHERE user_id = ?");
                $stmtR->execute([$inspUserId]);
                foreach ($stmtR->fetchAll() as $rRow) {
                    $inspResearches[(string)$rRow['research_key']] = (int)$rRow['level'];
                }
            } catch (Exception $e) {}
        }

        // Tüm gezegenler için gemi ve aktif kuyruk verilerini çek
        $planetShipsMap  = [];
        $planetBQueueMap = [];
        $planetSQueueMap = [];

        if (!empty($inspPlanets)) {
            $pids = array_map(fn($p) => (int)$p['id'], $inspPlanets);
            $placeholders = implode(',', array_fill(0, count($pids), '?'));

            try {
                $stmtSh = $pdo->prepare("SELECT planet_id, ship_key, quantity FROM planet_ships WHERE planet_id IN ({$placeholders}) AND quantity > 0");
                $stmtSh->execute($pids);
                foreach ($stmtSh->fetchAll() as $shRow) {
                    $planetShipsMap[(int)$shRow['planet_id']][(string)$shRow['ship_key']] = (int)$shRow['quantity'];
                }
            } catch (Exception $e) {}

            try {
                $stmtBq = $pdo->prepare("SELECT * FROM building_queue WHERE planet_id IN ({$placeholders}) ORDER BY id ASC");
                $stmtBq->execute($pids);
                foreach ($stmtBq->fetchAll() as $bqRow) {
                    $planetBQueueMap[(int)$bqRow['planet_id']][] = $bqRow;
                }
            } catch (Exception $e) {}

            try {
                $stmtSq = $pdo->prepare("SELECT * FROM shipyard_queue WHERE planet_id IN ({$placeholders}) ORDER BY id ASC");
                $stmtSq->execute($pids);
                foreach ($stmtSq->fetchAll() as $sqRow) {
                    $planetSQueueMap[(int)$sqRow['planet_id']][] = $sqRow;
                }
            } catch (Exception $e) {}
        }

        $buildingColsLabels = [
            'metal_mine'     => 'Metal Madeni',
            'carbon_mine'    => 'Karbon Madeni',
            'silicon_mine'   => 'Silisyum Madeni',
            'helium_plant'   => 'Helyum Tesisi',
            'solar_plant'    => 'Güneş Santrali',
            'fusion_reactor' => 'Füzyon Reaktörü',
            'robot_factory'  => 'Robot Fabrikası',
            'shipyard'       => 'Uzay Tersanesi',
            'research_lab'   => 'Araştırma Lab',
        ];
    ?>

    <div class="adm-card">
        <h3>🔍 Oyuncu & Tüm Gezegenleri İnceleme</h3>
        <form method="GET" action="admin.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;align-items:end;">
            <input type="hidden" name="tab" value="inspect">
            <div class="adm-field" style="margin-bottom:0;">
                <label>Komutan / Oyuncu Seç</label>
                <select name="uid">
                    <?php foreach ($allUsers as $u): ?>
                        <option value="<?php echo (int)$u['id']; ?>" <?php echo $inspUserId === (int)$u['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars("#{$u['id']} — {$u['username']} ({$u['role']})"); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn-sub" style="width:100%;">🔎 Tüm Gezegenleri Göster</button>
            </div>
        </form>

        <?php if (!empty($inspPlanets)): ?>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:12px;padding-top:10px;border-top:1px solid #1e293b;">
                <?php foreach ($inspPlanets as $idxP => $pChip): ?>
                    <a href="#planet-card-<?php echo (int)$pChip['id']; ?>"
                       style="background:#090d16;border:1px solid #334155;color:#38bdf8;padding:4px 10px;border-radius:999px;font-size:11px;text-decoration:none;font-weight:600;">
                        #<?php echo ($idxP + 1); ?> <?php echo htmlspecialchars((string)$pChip['planet_name']); ?>
                        [<?php echo (int)$pChip['galaxy'] . ':' . (int)$pChip['system'] . ':' . (int)$pChip['position']; ?>]
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($inspUser): ?>
        <div class="adm-card">
            <h3>
                <span>🔬 <?php echo htmlspecialchars((string)$inspUser['username']); ?> — Araştırma Seviyeleri</span>
                <span style="font-size:11.5px;color:#38bdf8;">ID #<?php echo (int)$inspUser['id']; ?> • Toplam Gezegen: <?php echo count($inspPlanets); ?></span>
            </h3>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Teknoloji</th>
                            <th>Anahtar</th>
                            <th>Seviye</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($researchesCatalog as $rk => $rSpec): ?>
                            <?php $rLv = (int)($inspResearches[$rk] ?? 0); ?>
                            <tr>
                                <td style="font-weight:600;color:#f8fafc;"><?php echo htmlspecialchars((string)($rSpec['name'] ?? $rk)); ?></td>
                                <td style="color:#64748b;font-family:monospace;"><?php echo htmlspecialchars((string)$rk); ?></td>
                                <td>
                                    <span style="color:<?php echo $rLv > 0 ? '#4ade80' : '#94a3b8'; ?>;font-weight:700;">
                                        Sv. <?php echo $rLv; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (empty($inspPlanets)): ?>
            <div class="adm-card">
                <p style="color:#94a3b8;margin:0;">Bu oyuncuya ait kayıtlı gezegen bulunamadı.</p>
            </div>
        <?php else: ?>
            <?php foreach ($inspPlanets as $idxP => $pl): ?>
                <?php
                    $pid    = (int)$pl['id'];
                    $pShips = $planetShipsMap[$pid] ?? [];
                    $bQueue = $planetBQueueMap[$pid] ?? [];
                    $sQueue = $planetSQueueMap[$pid] ?? [];
                ?>
                <div id="planet-card-<?php echo $pid; ?>" class="adm-card">
                    <h3>
                        <span>🪐 <?php echo ($idxP + 1) . '. Gezegen — ' . htmlspecialchars((string)$pl['planet_name']); ?> [<?php echo (int)$pl['galaxy'] . ':' . (int)$pl['system'] . ':' . (int)$pl['position']; ?>]</span>
                        <span style="font-size:11.5px;color:#94a3b8;">
                            M: <?php echo number_format((float)($pl['metal'] ?? 0)); ?> |
                            K: <?php echo number_format((float)($pl['carbon'] ?? 0)); ?> |
                            S: <?php echo number_format((float)($pl['silicon'] ?? 0)); ?> |
                            H3: <?php echo number_format((float)($pl['helium3'] ?? 0)); ?>
                        </span>
                    </h3>

                    <div class="adm-grid-2" style="margin-bottom:12px;">
                        <div>
                            <div style="font-size:12px;font-weight:700;color:#38bdf8;margin-bottom:6px;">🏗️ Bina Seviyeleri</div>
                            <div class="adm-table-wrap">
                                <table class="adm-table">
                                    <thead>
                                        <tr>
                                            <th>Tesis / Bina</th>
                                            <th>Seviye</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($buildingColsLabels as $bCol => $bLabel): ?>
                                            <?php $bLv = (int)($pl[$bCol] ?? 0); ?>
                                            <tr>
                                                <td style="color:#e2e8f0;"><?php echo htmlspecialchars($bLabel); ?></td>
                                                <td style="font-weight:700;color:<?php echo $bLv > 0 ? '#4ade80' : '#94a3b8'; ?>;">Sv. <?php echo $bLv; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div>
                            <div style="font-size:12px;font-weight:700;color:#38bdf8;margin-bottom:6px;">🚀 Filo & Savunma</div>
                            <div class="adm-table-wrap" style="margin-bottom:10px;">
                                <table class="adm-table">
                                    <thead>
                                        <tr>
                                            <th>Birim</th>
                                            <th>Adet</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($pShips)): ?>
                                            <tr><td colspan="2" style="color:#94a3b8;">Gezegende kayıtlı gemi yok.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($pShips as $sKey => $sQty): ?>
                                                <tr>
                                                    <td style="color:#e2e8f0;"><?php echo htmlspecialchars((string)($shipsCatalog[$sKey]['name'] ?? $sKey)); ?></td>
                                                    <td style="font-weight:700;color:#f8fafc;"><?php echo number_format($sQty); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <tr>
                                            <td style="color:#cbd5e1;">Savunma Bataryası</td>
                                            <td style="font-weight:700;color:#38bdf8;">Sv. <?php echo (int)($pl['defense_turret'] ?? 0); ?></td>
                                        </tr>
                                        <tr>
                                            <td style="color:#cbd5e1;">Kalkan Kubbesi</td>
                                            <td style="font-weight:700;color:#38bdf8;">Sv. <?php echo (int)($pl['shield_dome'] ?? 0); ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div style="font-size:12px;font-weight:700;color:#38bdf8;margin-bottom:6px;">⏳ Aktif Kuyruklar</div>
                            <div class="log-box" style="max-height:110px;">
<?php
    $qLines = [];
    foreach ($bQueue as $bq) {
        $qTarget = (string)($bq['building_key'] ?? $bq['building_col'] ?? $bq['item_key'] ?? 'Bina');
        $qEnd    = isset($bq['finish_time']) ? date('H:i:s', (int)$bq['finish_time']) : '';
        $qLines[] = "[Bina] {$qTarget}" . ($qEnd !== '' ? " (Bitiş: {$qEnd})" : '');
    }
    foreach ($sQueue as $sq) {
        $qShip = (string)($sq['ship_key'] ?? 'Gemi');
        $qCnt  = (int)($sq['quantity'] ?? $sq['count'] ?? 1);
        $qEnd  = isset($sq['finish_time']) ? date('H:i:s', (int)$sq['finish_time']) : '';
        $qLines[] = "[Tersane] {$qCnt}x {$qShip}" . ($qEnd !== '' ? " (Bitiş: {$qEnd})" : '');
    }
    echo htmlspecialchars(!empty($qLines) ? implode("\n", $qLines) : 'Aktif bina veya tersane kuyruğu yok.');
?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>

<?php elseif ($activeTab === 'players'): ?>
    <div class="adm-grid-2">
        <div class="adm-card">
            <h3>💎 Koloniye Kaynak Ekle / Çıkar</h3>
            <form method="POST" action="admin.php?tab=players">
                <input type="hidden" name="admin_action" value="grant_resources">
                <div class="adm-field">
                    <label>Hedef Koloni</label>
                    <select name="target_planet_id" required>
                        <?php foreach ($allPlanets as $pl): ?>
                            <option value="<?php echo (int)$pl['id']; ?>">
                                <?php echo htmlspecialchars("{$pl['username']} — {$pl['planet_name']} [{$pl['galaxy']}:{$pl['system']}:{$pl['position']}]"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div class="adm-field"><label>🔹 Metal (+/-)</label><input type="number" name="add_metal" value="5000"></div>
                    <div class="adm-field"><label>🟢 Karbon (+/-)</label><input type="number" name="add_carbon" value="5000"></div>
                    <div class="adm-field"><label>🟣 Silisyum (+/-)</label><input type="number" name="add_silicon" value="2500"></div>
                    <div class="adm-field"><label>⛽ Helyum-3 (+/-)</label><input type="number" name="add_helium3" value="1000"></div>
                </div>
                <button type="submit" class="btn-save" style="width:100%;">⚡ Kaynakları Uygula</button>
            </form>
        </div>

        <div class="adm-card">
            <h3>🛸 Koloniye Gemi Takviyesi Gönder</h3>
            <form method="POST" action="admin.php?tab=players">
                <input type="hidden" name="admin_action" value="grant_ships">
                <div class="adm-field">
                    <label>Hedef Koloni</label>
                    <select name="target_planet_id" required>
                        <?php foreach ($allPlanets as $pl): ?>
                            <option value="<?php echo (int)$pl['id']; ?>">
                                <?php echo htmlspecialchars("{$pl['username']} — {$pl['planet_name']} [{$pl['galaxy']}:{$pl['system']}:{$pl['position']}]"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Gemi Sınıfı</label>
                    <select name="ship_key" required>
                        <?php foreach ($shipsCatalog as $sk => $sv): ?>
                            <option value="<?php echo htmlspecialchars($sk); ?>"><?php echo htmlspecialchars($sv['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Adet (+/-)</label>
                    <input type="number" name="ship_qty" value="10" required>
                </div>
                <button type="submit" class="btn-save" style="width:100%;">🚀 Gemileri Filoya Ekle</button>
            </form>
        </div>
    </div>

    <div class="adm-grid-2">
        <div class="adm-card">
            <h3>🏗️ Koloni Bina Seviyesi Ayarla</h3>
            <form method="POST" action="admin.php?tab=players">
                <input type="hidden" name="admin_action" value="set_building_level">
                <div class="adm-field">
                    <label>Hedef Koloni</label>
                    <select name="target_planet_id" required>
                        <?php foreach ($allPlanets as $pl): ?>
                            <option value="<?php echo (int)$pl['id']; ?>">
                                <?php echo htmlspecialchars("{$pl['username']} — {$pl['planet_name']} [{$pl['galaxy']}:{$pl['system']}:{$pl['position']}]"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:grid; grid-template-columns:2fr 1fr; gap:8px;">
                    <div class="adm-field">
                        <label>Bina / Tesis</label>
                        <select name="building_col">
                            <option value="metal_mine">Metal Madeni (metal_mine)</option>
                            <option value="carbon_mine">Karbon Madeni (carbon_mine)</option>
                            <option value="silicon_mine">Silisyum Madeni (silicon_mine)</option>
                            <option value="helium_plant">Helyum Tesisi (helium_plant)</option>
                            <option value="solar_plant">Güneş Santrali (solar_plant)</option>
                            <option value="fusion_reactor">Füzyon Reaktörü (fusion_reactor)</option>
                            <option value="robot_factory">Robot Fabrikası (robot_factory)</option>
                            <option value="shipyard">Uzay Tersanesi (shipyard)</option>
                            <option value="research_lab">Araştırma Lab (research_lab)</option>
                        </select>
                    </div>
                    <div class="adm-field">
                        <label>Yeni Seviye</label>
                        <input type="number" name="building_level" min="0" max="999" value="10" required>
                    </div>
                </div>
                <button type="submit" class="btn-sub" style="width:100%;">🏗️ Bina Seviyesini Güncelle</button>
            </form>
        </div>

        <div class="adm-card">
            <h3>🛠️ Kuyruk Bakım & Hizalama</h3>
            <form method="POST" action="admin.php?tab=players" style="margin-bottom:10px;">
                <input type="hidden" name="admin_action" value="recalc_shipyard">
                <div class="adm-field">
                    <label>Hedef Koloni</label>
                    <select name="target_planet_id" required>
                        <?php foreach ($allPlanets as $pl): ?>
                            <option value="<?php echo (int)$pl['id']; ?>">
                                <?php echo htmlspecialchars("{$pl['username']} — {$pl['planet_name']} [{$pl['galaxy']}:{$pl['system']}:{$pl['position']}]"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-sub" style="width:100%;">⏱️ Tersane Kuyruğunu Yeniden Hizala</button>
            </form>
            <form method="POST" action="admin.php?tab=players" onsubmit="return confirm('Seçili gezegenin aktif bina ve tersane kuyrukları silinsin mi?');">
                <input type="hidden" name="admin_action" value="clear_stuck_queues">
                <div class="adm-field">
                    <select name="target_planet_id" required>
                        <?php foreach ($allPlanets as $pl): ?>
                            <option value="<?php echo (int)$pl['id']; ?>">
                                <?php echo htmlspecialchars("{$pl['username']} — {$pl['planet_name']} [{$pl['galaxy']}:{$pl['system']}:{$pl['position']}]"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-reset" style="width:100%;">🗑️ Aktif Kuyrukları Temizle</button>
            </form>
        </div>
    </div>

    <div class="adm-card">
        <h3>🔑 Oyuncu Şifresi Değiştir</h3>
        <form method="POST" action="admin.php?tab=players">
            <input type="hidden" name="admin_action" value="reset_player_password">
            <div class="adm-grid-2">
                <div class="adm-field">
                    <label>Hedef Oyuncu</label>
                    <select name="target_user_id" required>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?php echo (int)$u['id']; ?>">
                                <?php echo htmlspecialchars("#{$u['id']} — {$u['username']} ({$u['role']})"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Yeni Şifre (En az 6 karakter)</label>
                    <input type="password" name="new_password" minlength="6" required autocomplete="new-password" placeholder="Yeni şifreyi girin">
                </div>
            </div>
            <button type="submit" class="btn-sub">🔑 Oyuncu Şifresini Güncelle</button>
        </form>
    </div>

    <div class="adm-card">
        <h3>📢 Tüm Komutanlara Sistem Duyurusu Gönder</h3>
        <form method="POST" action="admin.php?tab=players">
            <input type="hidden" name="admin_action" value="broadcast_msg">
            <div class="adm-field">
                <label>Duyuru Başlığı</label>
                <input type="text" name="subject" required placeholder="Örn: Evren Denge Güncellemesi v2.1">
            </div>
            <div class="adm-field">
                <label>Duyuru İçeriği</label>
                <textarea name="body" rows="3" required placeholder="Tüm oyuncuların gelen kutusuna düşecek mesaj..."></textarea>
            </div>
            <button type="submit" class="btn-save">📨 Tüm Oyunculara Gönder</button>
        </form>
    </div>

    <div class="adm-card">
        <h3>📜 Son Sistem Logları (logs/system.log)</h3>
        <div class="log-box"><?php echo htmlspecialchars($recentLogs !== '' ? $recentLogs : 'Henüz log kaydı yok.'); ?></div>
    </div>

<?php elseif ($activeTab === 'logs'): ?>
    <?php
        $selectedLogKey = (($_GET['log'] ?? $_POST['log_file'] ?? 'bot_cron') === 'system') ? 'system' : 'bot_cron';
        $selectedFile   = $selectedLogKey === 'system' ? 'system.log' : 'bot_cron.log';
        $fullLogPath    = __DIR__ . '/logs/' . $selectedFile;
        $lineLimit      = max(20, min(500, (int)($_GET['limit'] ?? 100)));
        $searchFilter   = trim((string)($_GET['q'] ?? ''));

        $parsedLines = [];
        $fileSizeKb  = is_file($fullLogPath) ? number_format((float)filesize($fullLogPath) / 1024, 1) : '0.0';

        if (is_file($fullLogPath)) {
            $rawLines  = @file($fullLogPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $tailLines = array_reverse(array_slice($rawLines, -$lineLimit));

            foreach ($tailLines as $lineStr) {
                if ($searchFilter !== '' && mb_stripos($lineStr, $searchFilter) === false) {
                    continue;
                }
                $parsedLines[] = $lineStr;
            }
        }
    ?>
    <div class="adm-card">
        <h3>
            <span>📜 Canlı Log Okuyucu — <?php echo htmlspecialchars($selectedFile); ?> (<?php echo $fileSizeKb; ?> KB)</span>
            <form method="POST" action="admin.php?tab=logs&log=<?php echo urlencode($selectedLogKey); ?>" onsubmit="return confirm('<?php echo htmlspecialchars($selectedFile); ?> dosyasını sıfırlamak istediğine emin misin?');">
                <input type="hidden" name="admin_action" value="clear_log">
                <input type="hidden" name="log_file" value="<?php echo htmlspecialchars($selectedLogKey); ?>">
                <button type="submit" class="btn-reset">🗑️ Logu Temizle</button>
            </form>
        </h3>

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
            <a href="admin.php?tab=logs&log=bot_cron&limit=<?php echo $lineLimit; ?>&q=<?php echo urlencode($searchFilter); ?>"
               class="adm-tab <?php echo $selectedLogKey === 'bot_cron' ? 'active' : ''; ?>" style="margin-bottom:0;">
                🤖 Cron Bot Logu (bot_cron.log)
            </a>
            <a href="admin.php?tab=logs&log=system&limit=<?php echo $lineLimit; ?>&q=<?php echo urlencode($searchFilter); ?>"
               class="adm-tab <?php echo $selectedLogKey === 'system' ? 'active' : ''; ?>" style="margin-bottom:0;">
                ⚠️ Sistem Hata Logu (system.log)
            </a>
        </div>

        <form method="GET" action="admin.php" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;align-items:end;margin-bottom:14px;">
            <input type="hidden" name="tab" value="logs">
            <input type="hidden" name="log" value="<?php echo htmlspecialchars($selectedLogKey); ?>">

            <div class="adm-field" style="margin-bottom:0;">
                <label>Satır Limiti</label>
                <select name="limit">
                    <?php foreach ([50, 100, 200, 500] as $lim): ?>
                        <option value="<?php echo $lim; ?>" <?php echo $lineLimit === $lim ? 'selected' : ''; ?>>Son <?php echo $lim; ?> satır</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="adm-field" style="margin-bottom:0;">
                <label>Kelime / Komutan Filtresi</label>
                <input type="text" name="q" value="<?php echo htmlspecialchars($searchFilter); ?>" placeholder="Örn: Han_Solo, Koloni, Hata">
            </div>

            <div style="display:flex;gap:8px;">
                <button type="submit" class="btn-sub" style="width:100%;">🔍 Filtrele / Yenile</button>
            </div>
        </form>

        <div class="log-box" style="max-height:420px;line-height:1.5;">
<?php if (empty($parsedLines)): ?>
Gösterilecek log kaydı bulunamadı.
<?php else: ?>
<?php foreach ($parsedLines as $idx => $entry): ?>
<?php
    $lineColor = '#cbd5e1';
    if (stripos($entry, 'hata') !== false || stripos($entry, 'error') !== false || stripos($entry, '403') !== false) {
        $lineColor = '#f87171';
    } elseif (stripos($entry, 'koloni') !== false || stripos($entry, 'saldırı') !== false || stripos($entry, 'tersane') !== false || stripos($entry, 'bina') !== false) {
        $lineColor = '#4ade80';
    }
?>
<div style="padding:4px 6px;border-bottom:1px solid rgba(30,41,59,.7);color:<?php echo $lineColor; ?>;"><?php echo ($idx + 1) . '. ' . htmlspecialchars($entry); ?></div>
<?php endforeach; ?>
<?php endif; ?>
        </div>
    </div>

<?php elseif ($activeTab === 'settings'): ?>
    <div class="adm-card">
        <h3>⚙️ Genel Oyun Kimliği & Logo Ayarları</h3>
        <form method="POST" action="admin.php?tab=settings" enctype="multipart/form-data">
            <input type="hidden" name="admin_action" value="save_site_settings">
            <div class="adm-grid-2">
                <div>
                    <div class="adm-field">
                        <label>🪐 Oyun / Evren Adı</label>
                        <input type="text" name="site_name" value="<?php echo htmlspecialchars($currentSiteName); ?>" required placeholder="Örn: NovaSektör v2">
                    </div>
                    <div class="adm-field">
                        <label>🖼️ Logo Dosya Yolu veya Harici URL</label>
                        <input type="text" name="site_logo" value="<?php echo htmlspecialchars($currentSiteLogo); ?>" placeholder="assets/logo.png">
                    </div>
                    <div class="adm-field">
                        <label>📤 Veya Yeni Logo Yükle (PNG, JPG, WEBP, SVG)</label>
                        <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp,.svg">
                    </div>
                </div>
                <div style="background:#090d16; border:1px solid #1e293b; border-radius:8px; padding:16px; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center;">
                    <span style="font-size:11px; color:#64748b; margin-bottom:10px;">AKTİF LOGO & BAŞLIK ÖN İZLEMESİ</span>
                    <img src="<?php echo htmlspecialchars($currentSiteLogo); ?>" alt="Oyun Logosu" style="max-height:72px; max-width:220px; border-radius:8px; margin-bottom:10px; border:1px solid #334155;" onerror="this.style.display='none'">
                    <strong style="font-size:16px; color:#38bdf8;"><?php echo htmlspecialchars($currentSiteName); ?></strong>
                </div>
            </div>
            <div class="adm-actions">
                <span style="font-size:11.5px; color:#94a3b8;">* Kaydettiğiniz anda tüm oyun arayüzünde yeni oyun adı ve logo aktif olur.</span>
                <button type="submit" class="btn-save">💾 Oyun Adı & Logoyu Kaydet</button>
            </div>
        </form>
    </div>
<?php endif; ?>

    </main>
</div>
</body>
</html>