<?php
// api/galaxy_data.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/database.php';

$g = isset($_GET['g']) ? max(1, min(9, (int)$_GET['g'])) : 1;
$s = isset($_GET['s']) ? max(1, min(99, (int)$_GET['s'])) : 1;

try {
    $stmtPlanets = $pdo->prepare("
        SELECT p.id, p.user_id, p.planet_name, p.galaxy, p.system, p.position, u.username
        FROM planets p
        LEFT JOIN users u ON u.id = p.user_id
        WHERE p.galaxy = ? AND p.system = ?
        ORDER BY p.position ASC
    ");
    $stmtPlanets->execute([$g, $s]);
    $planets = $stmtPlanets->fetchAll(PDO::FETCH_ASSOC);

    $stmtMissions = $pdo->prepare("
        SELECT m.id, m.user_id, m.mission_type, m.target_galaxy, m.target_system, m.target_position, m.arrival_time, u.username
        FROM fleet_missions m
        LEFT JOIN users u ON u.id = m.user_id
        WHERE m.status = 'traveling' AND m.target_galaxy = ? AND m.target_system = ?
        ORDER BY m.arrival_time ASC
    ");
    $stmtMissions->execute([$g, $s]);
    $missions = $stmtMissions->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok' => true,
        'server_time' => time(),
        'galaxy' => $g,
        'system' => $s,
        'planets' => $planets,
        'missions' => $missions,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Veri alınamadı'], JSON_UNESCAPED_UNICODE);
}