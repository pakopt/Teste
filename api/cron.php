<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

$db = getDB();
$now = date('Y-m-d H:i:s');

$stmt = $db->prepare('SELECT * FROM building_queue WHERE completes_at <= ?');
$stmt->execute([$now]);
foreach ($stmt->fetchAll() as $item) {
    $db->prepare('UPDATE village_buildings SET level = ? WHERE village_id = ? AND building_type = ?')
       ->execute([$item['target_level'], $item['village_id'], $item['building_type']]);
    $db->prepare('DELETE FROM building_queue WHERE id = ?')->execute([$item['id']]);

    if ($item['building_type'] === 'farm') {
        $maxPop = getFarmCapacity($item['target_level']);
        $db->prepare('UPDATE villages SET max_population = ? WHERE id = ?')->execute([$maxPop, $item['village_id']]);
    }

    $buildings = [];
    $bStmt = $db->prepare('SELECT building_type, level FROM village_buildings WHERE village_id = ?');
    $bStmt->execute([$item['village_id']]);
    foreach ($bStmt->fetchAll() as $b) $buildings[$b['building_type']] = (int)$b['level'];
    $points = calculatePoints($buildings);
    $db->prepare('UPDATE villages SET points = ? WHERE id = ?')->execute([$points, $item['village_id']]);
}

$stmt = $db->prepare('SELECT * FROM troop_queue WHERE completes_at <= ?');
$stmt->execute([$now]);
foreach ($stmt->fetchAll() as $item) {
    $db->prepare('UPDATE village_troops SET quantity = quantity + ? WHERE village_id = ? AND troop_type = ?')
       ->execute([$item['quantity'], $item['village_id'], $item['troop_type']]);
    $db->prepare('DELETE FROM troop_queue WHERE id = ?')->execute([$item['id']]);
}

$stmt = $db->prepare('SELECT * FROM commands WHERE arrival_time <= ? AND is_returning = 0 AND command_type = "attack"');
$stmt->execute([$now]);
$attacks = $stmt->fetchAll();

foreach ($attacks as $cmd) {
    global $TROOPS;

    $defStmt = $db->prepare('SELECT troop_type, quantity FROM village_troops WHERE village_id = ?');
    $defStmt->execute([$cmd['target_village_id']]);
    $defTroops = [];
    foreach ($defStmt->fetchAll() as $t) {
        $defTroops[$t['troop_type']] = (int)$t['quantity'];
    }

    $wallStmt = $db->prepare('SELECT level FROM village_buildings WHERE village_id = ? AND building_type = "wall"');
    $wallStmt->execute([$cmd['target_village_id']]);
    $wall = $wallStmt->fetch();
    $wallLevel = $wall ? (int)$wall['level'] : 0;
    $wallBonus = 1 + ($wallLevel * 0.05);

    $atkTroops = [
        'spear' => (int)$cmd['spear'],
        'sword' => (int)$cmd['sword'],
        'archer' => (int)$cmd['archer'],
        'light_cavalry' => (int)$cmd['light_cavalry'],
        'heavy_cavalry' => (int)$cmd['heavy_cavalry'],
        'ram' => (int)$cmd['ram'],
        'catapult' => (int)$cmd['catapult'],
    ];

    $totalAttack = 0;
    foreach ($atkTroops as $type => $qty) {
        if (isset($TROOPS[$type])) {
            $totalAttack += $TROOPS[$type]['attack'] * $qty;
        }
    }

    $totalDefense = 0;
    $isCavalryAttack = (($atkTroops['light_cavalry'] + $atkTroops['heavy_cavalry']) * 2) >
                        ($atkTroops['spear'] + $atkTroops['sword'] + $atkTroops['archer']);

    foreach ($defTroops as $type => $qty) {
        if (isset($TROOPS[$type])) {
            $defStat = $isCavalryAttack ? $TROOPS[$type]['def_cavalry'] : $TROOPS[$type]['def_general'];
            $totalDefense += $defStat * $qty;
        }
    }
    $totalDefense = max(1, floor($totalDefense * $wallBonus));

    if ($totalAttack <= 0) $totalAttack = 1;

    $attackerWins = $totalAttack > $totalDefense;
    $ratio = $attackerWins ? ($totalDefense / $totalAttack) : ($totalAttack / $totalDefense);
    $lossPercentWinner = pow($ratio, 1.5);

    $survivingAtk = [];
    $survivingDef = [];

    if ($attackerWins) {
        foreach ($atkTroops as $type => $qty) {
            $survivingAtk[$type] = max(0, floor($qty * (1 - $lossPercentWinner)));
        }
        foreach ($defTroops as $type => $qty) {
            $survivingDef[$type] = 0;
        }
    } else {
        foreach ($atkTroops as $type => $qty) {
            $survivingAtk[$type] = 0;
        }
        foreach ($defTroops as $type => $qty) {
            $survivingDef[$type] = max(0, floor($qty * (1 - $lossPercentWinner)));
        }
    }

    $lootWood = 0; $lootClay = 0; $lootIron = 0;
    if ($attackerWins) {
        $totalCarry = 0;
        foreach ($survivingAtk as $type => $qty) {
            $totalCarry += $qty * ($TROOPS[$type]['carry'] ?? 0);
        }

        $targetRes = $db->prepare('SELECT wood, clay, iron FROM villages WHERE id = ?');
        $targetRes->execute([$cmd['target_village_id']]);
        $tRes = $targetRes->fetch();

        $available = floor($tRes['wood']) + floor($tRes['clay']) + floor($tRes['iron']);
        $lootTotal = min($totalCarry, $available);

        $lootWood = min(floor($tRes['wood']), floor($lootTotal / 3));
        $lootClay = min(floor($tRes['clay']), floor($lootTotal / 3));
        $lootIron = min(floor($tRes['iron']), $lootTotal - $lootWood - $lootClay);

        $db->prepare('UPDATE villages SET wood = wood - ?, clay = clay - ?, iron = iron - ? WHERE id = ?')
           ->execute([$lootWood, $lootClay, $lootIron, $cmd['target_village_id']]);

        $srcRes = $db->prepare('SELECT wood, clay, iron FROM villages WHERE id = ?');
        $srcRes->execute([$cmd['source_village_id']]);
        $db->prepare('UPDATE villages SET wood = wood + ?, clay = clay + ?, iron = iron + ? WHERE id = ?')
           ->execute([$lootWood, $lootClay, $lootIron, $cmd['source_village_id']]);
    }

    if ($wallLevel > 0 && $atkTroops['ram'] > 0 && $attackerWins) {
        $wallDamage = min($wallLevel, max(1, floor($survivingAtk['ram'] / 3)));
        $newWall = max(0, $wallLevel - $wallDamage);
        $db->prepare('UPDATE village_buildings SET level = ? WHERE village_id = ? AND building_type = "wall"')
           ->execute([$newWall, $cmd['target_village_id']]);
    }

    foreach ($survivingDef as $type => $qty) {
        $db->prepare('UPDATE village_troops SET quantity = ? WHERE village_id = ? AND troop_type = ?')
           ->execute([$qty, $cmd['target_village_id'], $type]);
    }

    foreach ($survivingAtk as $type => $qty) {
        if ($qty > 0) {
            $db->prepare('UPDATE village_troops SET quantity = quantity + ? WHERE village_id = ? AND troop_type = ?')
               ->execute([$qty, $cmd['source_village_id'], $type]);
        }
    }

    $srcVillage = $db->prepare('SELECT name, user_id FROM villages WHERE id = ?');
    $srcVillage->execute([$cmd['source_village_id']]);
    $srcV = $srcVillage->fetch();

    $tgtVillage = $db->prepare('SELECT name, user_id FROM villages WHERE id = ?');
    $tgtVillage->execute([$cmd['target_village_id']]);
    $tgtV = $tgtVillage->fetch();

    $result = $attackerWins ? 'VITÓRIA' : 'DERROTA';
    $reportContent = json_encode([
        'result' => $result,
        'attacker_troops' => $atkTroops,
        'attacker_surviving' => $survivingAtk,
        'defender_troops' => $defTroops,
        'defender_surviving' => $survivingDef,
        'wall_level' => $wallLevel,
        'loot' => ['wood' => $lootWood, 'clay' => $lootClay, 'iron' => $lootIron],
    ], JSON_UNESCAPED_UNICODE);

    $atkTitle = $result . ': ' . $srcV['name'] . ' atacou ' . $tgtV['name'];
    $db->prepare('INSERT INTO reports (user_id, title, content, report_type) VALUES (?, ?, ?, "attack")')
       ->execute([$srcV['user_id'], $atkTitle, $reportContent]);

    $defResult = $attackerWins ? 'DERROTA' : 'VITÓRIA';
    $defTitle = $defResult . ': ' . $tgtV['name'] . ' foi atacada por ' . $srcV['name'];
    $db->prepare('INSERT INTO reports (user_id, title, content, report_type) VALUES (?, ?, ?, "defense")')
       ->execute([$tgtV['user_id'], $defTitle, $reportContent]);

    $db->prepare('DELETE FROM commands WHERE id = ?')->execute([$cmd['id']]);
}

echo json_encode(['processed' => count($attacks) . ' attacks, builds and recruits updated.']);
