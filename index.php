<?php
// index.php - NovaSektör v2 Ana Giriş Noktası

require_once __DIR__ . '/config/database.php';

if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
    header("Location: overview.php");
    exit;
}

header("Location: login.php");
exit;