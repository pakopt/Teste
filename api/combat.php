<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

header('Content-Type: application/json');
requireLogin();

$action = $_GET['action'] ?? '';
$db = getDB();
$userId = getUserId();

function travelTime($x1, $y1, $x2, $y2, $troops) {
    global $TROOPS;
    $distance = sqrt(pow($x2 - $x1, 2) + pow($y2 - $y1, 2));
    $slowest = 0;
    foreach ($troops as $type => $qty) {
        if ($qty > 0 && isset($TROOPS[$type])) {
            $slowest = max($slowest, $TROOPS[$type]['speed']);
        }
    }
    if ($slowest <= 0) return 60;
    return max(60, floor($distance / 1.0 * $slowest * 60 / SPEED_FACTOR));
}

if ($action === 'attack' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $sourceId = (int)($data['source_village_id'] ?? 0);
    $targetId = (int)($data['target_village_id'] ?? 0);

    $stmt = $db->prepare('SELECT user_id FROM villages WHERE id = ?');
    $stmt->execute([$sourceId]);
    $source = $stmt->fetch();
    if (!$source || $source['user_id'] != $userId) jsonError('Sem permissão.');

    if ($sourceId === $targetId) jsonError('Não pode atacar sua própria aldeia.');

    $stmt = $db->prepare('SELECT * FROM villages WHERE id = ?');
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();
    if (!$target) jsonError('Aldeia alvo não encontrada.');

    global $TROOPS;
    $troopTypes = ['spear', 'sword', 'archer', 'light_cavalry', 'heavy_cavalry', 'ram', 'catapult'];
    $sentTroops = [];
    $totalSent = 0;

    foreach ($troopTypes as $type) {
        $qty = (int)($data[$type] ?? 0);
        if ($qty < 0) $qty = 0;
        $sentTroops[$type] = $qty;
        $totalSent += $qty;
    }

    if ($totalSent === 0) jsonError('Envie pelo menos uma tropa.');

    $stmt = $db->prepare('SELECT troop_type, quantity FROM village_troops WHERE village_id = ?');
    $stmt->execute([$sourceId]);
    $available = [];
    foreach ($stmt->fetchAll() as $t) {
        $available[$t['troop_type']] = (int)$t['quantity'];
    }

    foreach ($sentTroops as $type => $qty) {
        if ($qty > ($available[$type] ?? 0)) {
            jsonError('Tropas insuficientes: ' . ($TROOPS[$type]['name'] ?? $type));
        }
    }

    $stmt = $db->prepare('SELECT x, y FROM villages WHERE id = ?');
    $stmt->execute([$sourceId]);
    $srcCoords = $stmt->fetch();
    $travelSecs = travelTime($srcCoords['x'], $srcCoords['y'], $target['x'], $target['y'], $sentTroops);
    $arrivalTime = date('Y-m-d H:i:s', time() + $travelSecs);

    $db->beginTransaction();
    try {
        foreach ($sentTroops as $type => $qty) {
            if ($qty > 0) {
                $db->prepare('UPDATE village_troops SET quantity = quantity - ? WHERE village_id = ? AND troop_type = ?')
                   ->execute([$qty, $sourceId, $type]);
            }
        }

        $db->prepare('INSERT INTO commands (source_village_id, target_village_id, command_type, spear, sword, archer, light_cavalry, heavy_cavalry, ram, catapult, arrival_time) VALUES (?, ?, "attack", ?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([
               $sourceId, $targetId,
               $sentTroops['spear'], $sentTroops['sword'], $sentTroops['archer'],
               $sentTroops['light_cavalry'], $sentTroops['heavy_cavalry'],
               $sentTroops['ram'], $sentTroops['catapult'],
               $arrivalTime
           ]);

        $db->commit();
        jsonResponse([
            'success' => true,
            'message' => 'Ataque enviado!',
            'arrival_time' => $arrivalTime,
            'travel_seconds' => $travelSecs,
        ]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError('Erro ao enviar ataque.');
    }
}

elseif ($action === 'commands') {
    $villageId = (int)($_GET['village_id'] ?? 0);
    if (!$villageId) jsonError('ID da aldeia necessário.');

    $outgoing = $db->prepare('SELECT c.*, v.name as target_name, v.x as target_x, v.y as target_y
        FROM commands c JOIN villages v ON v.id = c.target_village_id
        WHERE c.source_village_id = ? AND c.arrival_time > NOW()
        ORDER BY c.arrival_time ASC');
    $outgoing->execute([$villageId]);

    $incoming = $db->prepare('SELECT c.*, v.name as source_name, v.x as source_x, v.y as source_y
        FROM commands c JOIN villages v ON v.id = c.source_village_id
        WHERE c.target_village_id = ? AND c.arrival_time > NOW() AND c.command_type = "attack"
        ORDER BY c.arrival_time ASC');
    $incoming->execute([$villageId]);

    jsonResponse([
        'outgoing' => $outgoing->fetchAll(),
        'incoming' => $incoming->fetchAll(),
    ]);
}

elseif ($action === 'reports') {
    $stmt = $db->prepare('SELECT id, title, report_type, is_read, created_at FROM reports WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
    $stmt->execute([$userId]);
    jsonResponse(['reports' => $stmt->fetchAll()]);
}

elseif ($action === 'report') {
    $reportId = (int)($_GET['report_id'] ?? 0);
    $stmt = $db->prepare('SELECT * FROM reports WHERE id = ? AND user_id = ?');
    $stmt->execute([$reportId, $userId]);
    $report = $stmt->fetch();
    if (!$report) jsonError('Relatório não encontrado.');

    if (!$report['is_read']) {
        $db->prepare('UPDATE reports SET is_read = 1 WHERE id = ?')->execute([$reportId]);
    }

    jsonResponse(['report' => $report]);
}

else {
    jsonError('Ação inválida.', 404);
}
