<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

header('Content-Type: application/json');
requireLogin();

$action = $_GET['action'] ?? '';
$db = getDB();
$userId = getUserId();

if ($action === 'train' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $villageId = (int)($data['village_id'] ?? 0);
    $troopType = $data['troop_type'] ?? '';
    $quantity = (int)($data['quantity'] ?? 0);

    global $TROOPS;
    if (!isset($TROOPS[$troopType])) jsonError('Tipo de tropa inválido.');
    if ($quantity < 1 || $quantity > 500) jsonError('Quantidade inválida (1-500).');

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $owner = $stmt->fetch();
    if (!$owner || $owner['user_id'] != $userId) jsonError('Sem permissão.');

    $troop = $TROOPS[$troopType];

    $stmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = "barracks"');
    $stmt->execute([$villageId]);
    $barracks = $stmt->fetch();
    $barracksLevel = $barracks ? (int)$barracks['level'] : 0;

    if ($barracksLevel < $troop['min_barracks']) {
        jsonError('Quartel nível ' . $troop['min_barracks'] . ' necessário.');
    }

    $totalCost = [
        'wood' => $troop['wood'] * $quantity,
        'clay' => $troop['clay'] * $quantity,
        'iron' => $troop['iron'] * $quantity,
    ];

    $stmt = $db->prepare('SELECT wood, clay, iron, max_population FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $res = $stmt->fetch();

    if ($res['wood'] < $totalCost['wood'] || $res['clay'] < $totalCost['clay'] || $res['iron'] < $totalCost['iron']) {
        jsonError('Recursos insuficientes.');
    }

    $stmt = $db->prepare('SELECT SUM(vt.quantity * ?) as troop_pop FROM village_troops vt WHERE vt.village_id = ?');
    $currentPop = 0;
    $stmtT = $db->prepare('SELECT troop_type, quantity FROM village_troops WHERE village_id = ?');
    $stmtT->execute([$villageId]);
    foreach ($stmtT->fetchAll() as $t) {
        $currentPop += $t['quantity'] * ($TROOPS[$t['troop_type']]['pop'] ?? 1);
    }

    $stmtBld = $db->prepare('SELECT building_type, level FROM village_buildings WHERE village_id = ?');
    $stmtBld->execute([$villageId]);
    foreach ($stmtBld->fetchAll() as $b) {
        $currentPop += getBuildingPopulation($b['building_type'], (int)$b['level']);
    }

    $queuePop = 0;
    $stmtQ = $db->prepare('SELECT troop_type, quantity FROM troop_queue WHERE village_id = ?');
    $stmtQ->execute([$villageId]);
    foreach ($stmtQ->fetchAll() as $q) {
        $queuePop += $q['quantity'] * ($TROOPS[$q['troop_type']]['pop'] ?? 1);
    }

    $newPop = $troop['pop'] * $quantity;
    $maxPop = (int)$res['max_population'];
    if ($currentPop + $queuePop + $newPop > $maxPop) {
        jsonError('População insuficiente na fazenda.');
    }

    $timePerUnit = getRecruitTime($troopType, $barracksLevel);
    $totalTime = $timePerUnit * $quantity;

    $lastInQueue = $db->prepare('SELECT MAX(completes_at) as last_time FROM troop_queue WHERE village_id = ?');
    $lastInQueue->execute([$villageId]);
    $last = $lastInQueue->fetch();
    $startTime = ($last && $last['last_time']) ? max(time(), strtotime($last['last_time'])) : time();
    $completesAt = date('Y-m-d H:i:s', $startTime + $totalTime);

    $db->beginTransaction();
    try {
        $db->prepare('UPDATE villages SET wood = wood - ?, clay = clay - ?, iron = iron - ? WHERE id = ?')
           ->execute([$totalCost['wood'], $totalCost['clay'], $totalCost['iron'], $villageId]);

        $db->prepare('INSERT INTO troop_queue (village_id, troop_type, quantity, completes_at) VALUES (?, ?, ?, ?)')
           ->execute([$villageId, $troopType, $quantity, $completesAt]);

        $db->commit();
        jsonResponse([
            'success' => true,
            'message' => $quantity . 'x ' . $troop['name'] . ' em treinamento!',
            'completes_at' => $completesAt,
        ]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError('Erro ao recrutar.');
    }
}

elseif ($action === 'info') {
    $villageId = (int)($_GET['village_id'] ?? 0);
    if (!$villageId) jsonError('ID da aldeia necessário.');

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $owner = $stmt->fetch();
    if (!$owner || $owner['user_id'] != $userId) jsonError('Sem permissão.');

    $stmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = "barracks"');
    $stmt->execute([$villageId]);
    $barracks = $stmt->fetch();
    $barracksLevel = $barracks ? (int)$barracks['level'] : 0;

    $troopsInfo = [];
    foreach ($TROOPS as $type => $config) {
        $available = $barracksLevel >= $config['min_barracks'];
        $troopsInfo[$type] = [
            'name' => $config['name'],
            'description' => $config['description'],
            'cost' => ['wood' => $config['wood'], 'clay' => $config['clay'], 'iron' => $config['iron']],
            'pop' => $config['pop'],
            'time' => $available ? getRecruitTime($type, $barracksLevel) : $config['time'],
            'attack' => $config['attack'],
            'def_general' => $config['def_general'],
            'def_cavalry' => $config['def_cavalry'],
            'def_archer' => $config['def_archer'],
            'speed' => $config['speed'],
            'carry' => $config['carry'],
            'min_barracks' => $config['min_barracks'],
            'available' => $available,
        ];
    }

    jsonResponse(['troops' => $troopsInfo, 'barracks_level' => $barracksLevel]);
}

elseif ($action === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $queueId = (int)($data['queue_id'] ?? 0);

    $stmt = $db->prepare('SELECT tq.*, v.user_id FROM troop_queue tq JOIN villages v ON v.id = tq.village_id WHERE tq.id = ?');
    $stmt->execute([$queueId]);
    $item = $stmt->fetch();
    if (!$item || $item['user_id'] != $userId) jsonError('Item não encontrado.');

    global $TROOPS;
    $troop = $TROOPS[$item['troop_type']];
    $refund = [
        'wood' => floor($troop['wood'] * $item['quantity'] * 0.8),
        'clay' => floor($troop['clay'] * $item['quantity'] * 0.8),
        'iron' => floor($troop['iron'] * $item['quantity'] * 0.8),
    ];

    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM troop_queue WHERE id = ?')->execute([$queueId]);
        $db->prepare('UPDATE villages SET wood = wood + ?, clay = clay + ?, iron = iron + ? WHERE id = ?')
           ->execute([$refund['wood'], $refund['clay'], $refund['iron'], $item['village_id']]);
        $db->commit();
        jsonResponse(['success' => true, 'message' => 'Treinamento cancelado.']);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError('Erro ao cancelar.');
    }
}

else {
    jsonError('Ação inválida.', 404);
}
