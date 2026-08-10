<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

header('Content-Type: application/json');
requireLogin();

$action = $_GET['action'] ?? '';
$db = getDB();
$userId = getUserId();

function updateResources($db, $villageId) {
    $stmt = $db->prepare('SELECT v.*, GROUP_CONCAT(CONCAT(vb.building_type, ":", vb.level) SEPARATOR ",") as buildings_raw
        FROM villages v
        LEFT JOIN village_buildings vb ON vb.village_id = v.id
        WHERE v.id = ?
        GROUP BY v.id');
    $stmt->execute([$villageId]);
    $village = $stmt->fetch();
    if (!$village) return null;

    $buildings = [];
    if ($village['buildings_raw']) {
        foreach (explode(',', $village['buildings_raw']) as $b) {
            [$type, $level] = explode(':', $b);
            $buildings[$type] = (int)$level;
        }
    }

    $lastUpdate = strtotime($village['last_resource_update']);
    $now = time();
    $elapsed = ($now - $lastUpdate) / 3600.0;

    if ($elapsed > 0.001) {
        $woodRate = getProductionRate('timber_camp', $buildings['timber_camp'] ?? 0);
        $clayRate = getProductionRate('clay_pit', $buildings['clay_pit'] ?? 0);
        $ironRate = getProductionRate('iron_mine', $buildings['iron_mine'] ?? 0);
        $maxStorage = getWarehouseCapacity($buildings['warehouse'] ?? 0);

        $newWood = min($maxStorage, $village['wood'] + ($woodRate * $elapsed));
        $newClay = min($maxStorage, $village['clay'] + ($clayRate * $elapsed));
        $newIron = min($maxStorage, $village['iron'] + ($ironRate * $elapsed));

        $update = $db->prepare('UPDATE villages SET wood = ?, clay = ?, iron = ?, last_resource_update = NOW() WHERE id = ?');
        $update->execute([$newWood, $newClay, $newIron, $villageId]);

        $village['wood'] = $newWood;
        $village['clay'] = $newClay;
        $village['iron'] = $newIron;
    }

    return ['village' => $village, 'buildings' => $buildings];
}

function processQueues($db, $villageId) {
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare('SELECT * FROM building_queue WHERE village_id = ? AND completes_at <= ? ORDER BY completes_at ASC');
    $stmt->execute([$villageId, $now]);
    $completed = $stmt->fetchAll();

    foreach ($completed as $item) {
        $db->prepare('UPDATE village_buildings SET level = ? WHERE village_id = ? AND building_type = ?')
           ->execute([$item['target_level'], $villageId, $item['building_type']]);
        $db->prepare('DELETE FROM building_queue WHERE id = ?')->execute([$item['id']]);

        if ($item['building_type'] === 'farm') {
            $maxPop = getFarmCapacity($item['target_level']);
            $db->prepare('UPDATE villages SET max_population = ? WHERE id = ?')->execute([$maxPop, $villageId]);
        }
    }

    $stmt = $db->prepare('SELECT * FROM troop_queue WHERE village_id = ? AND completes_at <= ? ORDER BY completes_at ASC');
    $stmt->execute([$villageId, $now]);
    $completed = $stmt->fetchAll();

    foreach ($completed as $item) {
        $db->prepare('UPDATE village_troops SET quantity = quantity + ? WHERE village_id = ? AND troop_type = ?')
           ->execute([$item['quantity'], $villageId, $item['troop_type']]);
        $db->prepare('DELETE FROM troop_queue WHERE id = ?')->execute([$item['id']]);
    }
}

if ($action === 'info') {
    $villageId = $_GET['village_id'] ?? null;

    if (!$villageId) {
        $stmt = $db->prepare('SELECT id FROM villages WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        $villageId = $row ? $row['id'] : null;
    }

    if (!$villageId) jsonError('Aldeia não encontrada.');

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $owner = $stmt->fetch();
    if (!$owner || $owner['user_id'] != $userId) jsonError('Sem permissão.');

    processQueues($db, $villageId);
    $data = updateResources($db, $villageId);
    if (!$data) jsonError('Aldeia não encontrada.');

    $buildings = $data['buildings'];
    $village = $data['village'];
    unset($village['buildings_raw']);

    $stmt = $db->prepare('SELECT troop_type, quantity FROM village_troops WHERE village_id = ?');
    $stmt->execute([$villageId]);
    $troops = [];
    foreach ($stmt->fetchAll() as $t) {
        $troops[$t['troop_type']] = (int)$t['quantity'];
    }

    $stmt = $db->prepare('SELECT * FROM building_queue WHERE village_id = ? ORDER BY completes_at ASC');
    $stmt->execute([$villageId]);
    $buildQueue = $stmt->fetchAll();

    $stmt = $db->prepare('SELECT * FROM troop_queue WHERE village_id = ? ORDER BY completes_at ASC');
    $stmt->execute([$villageId]);
    $troopQueue = $stmt->fetchAll();

    $totalPop = 0;
    foreach ($buildings as $type => $level) {
        $totalPop += getBuildingPopulation($type, $level);
    }
    foreach ($troops as $type => $qty) {
        global $TROOPS;
        $totalPop += $qty * ($TROOPS[$type]['pop'] ?? 1);
    }

    $woodRate = getProductionRate('timber_camp', $buildings['timber_camp'] ?? 0);
    $clayRate = getProductionRate('clay_pit', $buildings['clay_pit'] ?? 0);
    $ironRate = getProductionRate('iron_mine', $buildings['iron_mine'] ?? 0);
    $maxStorage = getWarehouseCapacity($buildings['warehouse'] ?? 0);
    $maxPop = getFarmCapacity($buildings['farm'] ?? 0);

    $incomingAttacks = $db->prepare('SELECT COUNT(*) as cnt FROM commands WHERE target_village_id = ? AND command_type = "attack" AND arrival_time > NOW()');
    $incomingAttacks->execute([$villageId]);
    $attacks = $incomingAttacks->fetch()['cnt'];

    jsonResponse([
        'village' => [
            'id' => (int)$village['id'],
            'name' => $village['name'],
            'x' => (int)$village['x'],
            'y' => (int)$village['y'],
            'points' => (int)$village['points'],
            'wood' => floor($village['wood']),
            'clay' => floor($village['clay']),
            'iron' => floor($village['iron']),
            'population' => $totalPop,
            'max_population' => $maxPop,
            'loyalty' => (float)($village['loyalty'] ?? 100),
        ],
        'buildings' => $buildings,
        'troops' => $troops,
        'build_queue' => $buildQueue,
        'troop_queue' => $troopQueue,
        'production' => [
            'wood' => round($woodRate, 2),
            'clay' => round($clayRate, 2),
            'iron' => round($ironRate, 2),
        ],
        'max_storage' => $maxStorage,
        'incoming_attacks' => (int)$attacks,
    ]);
}

elseif ($action === 'rename' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $villageId = $data['village_id'] ?? null;
    $name = trim($data['name'] ?? '');

    if (!$villageId || strlen($name) < 2 || strlen($name) > 50) {
        jsonError('Nome inválido.');
    }

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$villageId]);
    $owner = $stmt->fetch();
    if (!$owner || $owner['user_id'] != $userId) jsonError('Sem permissão.');

    $db->prepare('UPDATE villages SET name = ? WHERE id = ?')->execute([$name, $villageId]);
    jsonResponse(['success' => true]);
}

elseif ($action === 'list') {
    $stmt = $db->prepare('SELECT id, name, x, y, points FROM villages WHERE user_id = ?');
    $stmt->execute([$userId]);
    jsonResponse(['villages' => $stmt->fetchAll()]);
}

else {
    jsonError('Ação inválida.', 404);
}
