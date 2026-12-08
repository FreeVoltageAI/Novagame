<?php
// logout.php - NovaSektör v2 Güvenli Çıkış

require_once __DIR__ . '/config/database.php';

// =========================================================================
// === [destroyPlayerSession] BAŞLANGICI: Oturumu ve çerezi tamamen temizler ===
// =========================================================================
function destroyPlayerSession(): void {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_unset();
    session_destroy();

    header("Location: login.php");
    exit;
}
// =========================================================================
// === [destroyPlayerSession] BİTİŞİ ===
// =========================================================================

destroyPlayerSession();