<?php

$BUILDINGS = [
    'headquarters' => [
        'name' => 'Edifício Principal',
        'base_wood' => 90, 'base_clay' => 80, 'base_iron' => 70,
        'base_time' => 180, 'factor' => 1.26, 'max_level' => 30,
        'base_pop' => 5, 'pop_factor' => 1.17,
        'min_hq' => 0, 'min_barracks' => 0,
        'description' => 'Centro da aldeia. Reduz o tempo de construção.'
    ],
    'timber_camp' => [
        'name' => 'Serraria',
        'base_wood' => 50, 'base_clay' => 60, 'base_iron' => 40,
        'base_time' => 120, 'factor' => 1.25, 'max_level' => 30,
        'base_pop' => 2, 'pop_factor' => 1.17,
        'min_hq' => 0, 'min_barracks' => 0,
        'base_production' => 30, 'prod_factor' => 1.163,
        'description' => 'Produz madeira para construções.'
    ],
    'clay_pit' => [
        'name' => 'Poço de Argila',
        'base_wood' => 65, 'base_clay' => 50, 'base_iron' => 40,
        'base_time' => 120, 'factor' => 1.25, 'max_level' => 30,
        'base_pop' => 2, 'pop_factor' => 1.17,
        'min_hq' => 0, 'min_barracks' => 0,
        'base_production' => 30, 'prod_factor' => 1.163,
        'description' => 'Produz argila para construções.'
    ],
    'iron_mine' => [
        'name' => 'Mina de Ferro',
        'base_wood' => 75, 'base_clay' => 65, 'base_iron' => 70,
        'base_time' => 150, 'factor' => 1.25, 'max_level' => 30,
        'base_pop' => 2, 'pop_factor' => 1.17,
        'min_hq' => 0, 'min_barracks' => 0,
        'base_production' => 30, 'prod_factor' => 1.163,
        'description' => 'Produz ferro para construções e tropas.'
    ],
    'warehouse' => [
        'name' => 'Armazém',
        'base_wood' => 60, 'base_clay' => 50, 'base_iron' => 40,
        'base_time' => 120, 'factor' => 1.265, 'max_level' => 30,
        'base_pop' => 0, 'pop_factor' => 1.15,
        'min_hq' => 1, 'min_barracks' => 0,
        'base_storage' => 1000, 'storage_factor' => 1.229,
        'description' => 'Aumenta a capacidade de armazenamento.'
    ],
    'farm' => [
        'name' => 'Fazenda',
        'base_wood' => 45, 'base_clay' => 40, 'base_iron' => 30,
        'base_time' => 100, 'factor' => 1.3, 'max_level' => 30,
        'base_pop' => 0, 'pop_factor' => 1.0,
        'min_hq' => 1, 'min_barracks' => 0,
        'base_max_pop' => 240, 'max_pop_factor' => 1.172,
        'description' => 'Aumenta a população máxima da aldeia.'
    ],
    'barracks' => [
        'name' => 'Quartel',
        'base_wood' => 200, 'base_clay' => 170, 'base_iron' => 90,
        'base_time' => 300, 'factor' => 1.26, 'max_level' => 25,
        'base_pop' => 7, 'pop_factor' => 1.17,
        'min_hq' => 3, 'min_barracks' => 0,
        'description' => 'Permite treinar tropas. Reduz tempo de recrutamento.'
    ],
    'wall' => [
        'name' => 'Muralha',
        'base_wood' => 50, 'base_clay' => 100, 'base_iron' => 20,
        'base_time' => 200, 'factor' => 1.26, 'max_level' => 20,
        'base_pop' => 0, 'pop_factor' => 1.17,
        'min_hq' => 2, 'min_barracks' => 0,
        'defense_bonus' => 0.05,
        'description' => 'Aumenta a defesa da aldeia.'
    ],
];

$TROOPS = [
    'spear' => [
        'name' => 'Lanceiro',
        'wood' => 50, 'clay' => 30, 'iron' => 10,
        'pop' => 1, 'time' => 120,
        'attack' => 10,
        'def_general' => 15, 'def_cavalry' => 45, 'def_archer' => 20,
        'speed' => 18, 'carry' => 25,
        'min_barracks' => 1,
        'description' => 'Unidade defensiva básica. Forte contra cavalaria.'
    ],
    'sword' => [
        'name' => 'Espadachim',
        'wood' => 30, 'clay' => 30, 'iron' => 70,
        'pop' => 1, 'time' => 180,
        'attack' => 25,
        'def_general' => 50, 'def_cavalry' => 15, 'def_archer' => 40,
        'speed' => 22, 'carry' => 15,
        'min_barracks' => 3,
        'description' => 'Boa defesa geral. Forte contra infantaria.'
    ],
    'archer' => [
        'name' => 'Arqueiro',
        'wood' => 100, 'clay' => 30, 'iron' => 60,
        'pop' => 1, 'time' => 180,
        'attack' => 15,
        'def_general' => 50, 'def_cavalry' => 40, 'def_archer' => 5,
        'speed' => 18, 'carry' => 10,
        'min_barracks' => 5,
        'description' => 'Unidade defensiva versátil.'
    ],
    'light_cavalry' => [
        'name' => 'Cavalaria Leve',
        'wood' => 125, 'clay' => 100, 'iron' => 250,
        'pop' => 4, 'time' => 360,
        'attack' => 130,
        'def_general' => 30, 'def_cavalry' => 40, 'def_archer' => 30,
        'speed' => 10, 'carry' => 80,
        'min_barracks' => 10,
        'description' => 'Unidade ofensiva rápida. Grande capacidade de saque.'
    ],
    'heavy_cavalry' => [
        'name' => 'Cavalaria Pesada',
        'wood' => 200, 'clay' => 150, 'iron' => 600,
        'pop' => 6, 'time' => 600,
        'attack' => 150,
        'def_general' => 200, 'def_cavalry' => 80, 'def_archer' => 180,
        'speed' => 11, 'carry' => 50,
        'min_barracks' => 15,
        'description' => 'Unidade poderosa. Forte ataque e defesa.'
    ],
    'ram' => [
        'name' => 'Aríete',
        'wood' => 300, 'clay' => 200, 'iron' => 200,
        'pop' => 5, 'time' => 480,
        'attack' => 2,
        'def_general' => 20, 'def_cavalry' => 50, 'def_archer' => 20,
        'speed' => 30, 'carry' => 0,
        'min_barracks' => 10,
        'description' => 'Destrói muralhas inimigas.'
    ],
    'catapult' => [
        'name' => 'Catapulta',
        'wood' => 320, 'clay' => 400, 'iron' => 100,
        'pop' => 8, 'time' => 600,
        'attack' => 100,
        'def_general' => 100, 'def_cavalry' => 50, 'def_archer' => 100,
        'speed' => 30, 'carry' => 0,
        'min_barracks' => 12,
        'description' => 'Destrói edifícios inimigos.'
    ],
];

function getBuildingCost($type, $level) {
    global $BUILDINGS;
    $b = $BUILDINGS[$type];
    return [
        'wood' => floor($b['base_wood'] * pow($b['factor'], $level - 1)),
        'clay' => floor($b['base_clay'] * pow($b['factor'], $level - 1)),
        'iron' => floor($b['base_iron'] * pow($b['factor'], $level - 1)),
    ];
}

function getBuildingTime($type, $level, $hqLevel) {
    global $BUILDINGS;
    $b = $BUILDINGS[$type];
    $baseTime = $b['base_time'] * pow($b['factor'], $level - 1);
    $reduction = pow(0.95, $hqLevel);
    return max(10, floor($baseTime * $reduction / SPEED_FACTOR));
}

function getBuildingPopulation($type, $level) {
    global $BUILDINGS;
    $b = $BUILDINGS[$type];
    if ($level <= 0) return 0;
    return floor($b['base_pop'] * pow($b['pop_factor'], $level - 1));
}

function getProductionRate($type, $level) {
    global $BUILDINGS;
    $b = $BUILDINGS[$type];
    if (!isset($b['base_production']) || $level <= 0) return 0;
    return $b['base_production'] * pow($b['prod_factor'], $level - 1);
}

function getWarehouseCapacity($level) {
    global $BUILDINGS;
    $b = $BUILDINGS['warehouse'];
    if ($level <= 0) return $b['base_storage'];
    return floor($b['base_storage'] * pow($b['storage_factor'], $level - 1));
}

function getFarmCapacity($level) {
    global $BUILDINGS;
    $b = $BUILDINGS['farm'];
    if ($level <= 0) return $b['base_max_pop'];
    return floor($b['base_max_pop'] * pow($b['max_pop_factor'], $level - 1));
}

function getRecruitTime($troopType, $barracksLevel) {
    global $TROOPS;
    $t = $TROOPS[$troopType];
    $reduction = pow(0.95, $barracksLevel);
    return max(5, floor($t['time'] * $reduction / SPEED_FACTOR));
}

function calculatePoints($buildings) {
    $points = 0;
    foreach ($buildings as $type => $level) {
        for ($i = 1; $i <= $level; $i++) {
            $cost = getBuildingCost($type, $i);
            $points += floor(($cost['wood'] + $cost['clay'] + $cost['iron']) / 10);
        }
    }
    return $points;
}
