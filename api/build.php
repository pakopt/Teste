<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

header('Content-Type: application/json');
requireLogin();

$action = $_GET['action'] ?? '';
$db = getDB();
$userId = getUserId();

if ($action === 'upgrade' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $villageId = (int)($data['village_id'] ?? 0);
    $buildingType = $data['building_type'] ?? '';

    global $BUILDINGS;
    if (!isset($BUILDINGS[$buildingType])) jsonError('Edifício inválido.');

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $owner = $stmt->fetch();
    if (!$owner || $owner['user_id'] != $userId) jsonError('Sem permissão.');

    $stmt = $db->prepare('SELECT COUNT(*) as cnt FROM building_queue WHERE village_id = ?');
    $stmt->execute([$villageId]);
    if ($stmt->fetch()['cnt'] >= MAX_BUILD_QUEUE) {
        jsonError('Fila de construção cheia (máximo ' . MAX_BUILD_QUEUE . ').');
    }

    $stmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = ?');
    $stmt->execute([$villageId, $buildingType]);
    $building = $stmt->fetch();
    $currentLevel = $building ? (int)$building['level'] : 0;

    $pendingStmt = $db->prepare('SELECT MAX(target_level) as max_lvl FROM building_queue WHERE village_id = ? AND building_type = ?');
    $pendingStmt->execute([$villageId, $buildingType]);
    $pending = $pendingStmt->fetch();
    if ($pending && $pending['max_lvl']) {
        $currentLevel = (int)$pending['max_lvl'];
    }

    $targetLevel = $currentLevel + 1;
    $maxLevel = $BUILDINGS[$buildingType]['max_level'];
    if ($targetLevel > $maxLevel) jsonError('Nível máximo atingido.');

    $minHQ = $BUILDINGS[$buildingType]['min_hq'];
    if ($minHQ > 0) {
        $stmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = "headquarters"');
        $stmt->execute([$villageId]);
        $hq = $stmt->fetch();
        if (!$hq || $hq['level'] < $minHQ) {
            jsonError('Edifício Principal nível ' . $minHQ . ' necessário.');
        }
    }

    $minBarracks = $BUILDINGS[$buildingType]['min_barracks'];
    if ($minBarracks > 0) {
        $stmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = "barracks"');
        $stmt->execute([$villageId]);
        $bar = $stmt->fetch();
        if (!$bar || $bar['level'] < $minBarracks) {
            jsonError('Quartel nível ' . $minBarracks . ' necessário.');
        }
    }

    $cost = getBuildingCost($buildingType, $targetLevel);

    $stmt = $db->prepare('SELECT wood, clay, iron FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $res = $stmt->fetch();

    if ($res['wood'] < $cost['wood'] || $res['clay'] < $cost['clay'] || $res['iron'] < $cost['iron']) {
        jsonError('Recursos insuficientes.');
    }

    $stmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = "headquarters"');
    $stmt->execute([$villageId]);
    $hqData = $stmt->fetch();
    $hqLevel = $hqData ? (int)$hqData['level'] : 1;

    $buildTime = getBuildingTime($buildingType, $targetLevel, $hqLevel);

    $lastInQueue = $db->prepare('SELECT MAX(completes_at) as last_time FROM building_queue WHERE village_id = ?');
    $lastInQueue->execute([$villageId]);
    $last = $lastInQueue->fetch();
    $startTime = ($last && $last['last_time']) ? max(time(), strtotime($last['last_time'])) : time();
    $completesAt = date('Y-m-d H:i:s', $startTime + $buildTime);

    $db->beginTransaction();
    try {
        $db->prepare('UPDATE villages SET wood = wood - ?, clay = clay - ?, iron = iron - ? WHERE id = ?')
           ->execute([$cost['wood'], $cost['clay'], $cost['iron'], $villageId]);

        $db->prepare('INSERT INTO building_queue (village_id, building_type, target_level, completes_at) VALUES (?, ?, ?, ?)')
           ->execute([$villageId, $buildingType, $targetLevel, $completesAt]);

        $db->commit();

        jsonResponse([
            'success' => true,
            'message' => $BUILDINGS[$buildingType]['name'] . ' nível ' . $targetLevel . ' em construção!',
            'completes_at' => $completesAt,
            'build_time' => $buildTime,
        ]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError('Erro ao iniciar construção.');
    }
}

elseif ($action === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $queueId = (int)($data['queue_id'] ?? 0);

    $stmt = $db->prepare('SELECT bq.*, v.user_id FROM building_queue bq JOIN villages v ON v.id = bq.village_id WHERE bq.id = ?');
    $stmt->execute([$queueId]);
    $item = $stmt->fetch();

    if (!$item || $item['user_id'] != $userId) jsonError('Item não encontrado.');

    $cost = getBuildingCost($item['building_type'], $item['target_level']);
    $refundWood = floor($cost['wood'] * 0.8);
    $refundClay = floor($cost['clay'] * 0.8);
    $refundIron = floor($cost['iron'] * 0.8);

    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM building_queue WHERE id = ?')->execute([$queueId]);
        $db->prepare('UPDATE villages SET wood = wood + ?, clay = clay + ?, iron = iron + ? WHERE id = ?')
           ->execute([$refundWood, $refundClay, $refundIron, $item['village_id']]);
        $db->commit();
        jsonResponse(['success' => true, 'message' => 'Construção cancelada. 80% dos recursos devolvidos.']);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError('Erro ao cancelar.');
    }
}

elseif ($action === 'info') {
    $villageId = (int)($_GET['village_id'] ?? 0);
    if (!$villageId) jsonError('ID da aldeia necessário.');

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $owner = $stmt->fetch();
    if (!$owner || $owner['user_id'] != $userId) jsonError('Sem permissão.');

    $stmt = $db->prepare('SELECT building_type, level FROM village_buildings WHERE village_id = ?');
    $stmt->execute([$villageId]);
    $buildings = [];
    foreach ($stmt->fetchAll() as $b) {
        $buildings[$b['building_type']] = (int)$b['level'];
    }

    $hqLevel = $buildings['headquarters'] ?? 1;
    $buildingsInfo = [];

    foreach ($BUILDINGS as $type => $config) {
        $currentLevel = $buildings[$type] ?? 0;
        $nextLevel = $currentLevel + 1;
        $cost = ($nextLevel <= $config['max_level']) ? getBuildingCost($type, $nextLevel) : null;
        $time = ($nextLevel <= $config['max_level']) ? getBuildingTime($type, $nextLevel, $hqLevel) : null;

        $buildingsInfo[$type] = [
            'name' => $config['name'],
            'level' => $currentLevel,
            'max_level' => $config['max_level'],
            'description' => $config['description'],
            'next_cost' => $cost,
            'next_time' => $time,
        ];
    }

    jsonResponse(['buildings' => $buildingsInfo]);
}

else {
    jsonError('Ação inválida.', 404);
}
