<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

header('Content-Type: application/json');
requireLogin();

$action = $_GET['action'] ?? '';
$db = getDB();

if ($action === 'data') {
    $minX = (int)($_GET['min_x'] ?? 0);
    $minY = (int)($_GET['min_y'] ?? 0);
    $maxX = (int)($_GET['max_x'] ?? 50);
    $maxY = (int)($_GET['max_y'] ?? 50);

    $range = 100;
    if (($maxX - $minX) > $range) $maxX = $minX + $range;
    if (($maxY - $minY) > $range) $maxY = $minY + $range;

    $stmt = $db->prepare('SELECT v.id, v.name, v.x, v.y, v.points, v.user_id, u.username
        FROM villages v JOIN users u ON u.id = v.user_id
        WHERE v.x BETWEEN ? AND ? AND v.y BETWEEN ? AND ?');
    $stmt->execute([$minX, $maxX, $minY, $maxY]);

    jsonResponse(['villages' => $stmt->fetchAll()]);
}

elseif ($action === 'village_info') {
    $villageId = (int)($_GET['village_id'] ?? 0);
    if (!$villageId) jsonError('ID necessário.');

    $stmt = $db->prepare('SELECT v.id, v.name, v.x, v.y, v.points, v.user_id, u.username
        FROM villages v JOIN users u ON u.id = v.user_id
        WHERE v.id = ?');
    $stmt->execute([$villageId]);
    $village = $stmt->fetch();
    if (!$village) jsonError('Aldeia não encontrada.');

    jsonResponse(['village' => $village]);
}

else {
    jsonError('Ação inválida.', 404);
}
