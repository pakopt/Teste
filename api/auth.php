<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/game_config.php';

header('Content-Type: application/json');
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

if ($action === 'register' && $method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $username = trim($data['username'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    if (strlen($username) < 3 || strlen($username) > 30) {
        jsonError('Nome de usuário deve ter entre 3 e 30 caracteres.');
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        jsonError('Nome de usuário só pode conter letras, números e _');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonError('Email inválido.');
    }
    if (strlen($password) < 6) {
        jsonError('Senha deve ter pelo menos 6 caracteres.');
    }

    $db = getDB();

    $stmt = $db->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
    $stmt->execute([$username, $email]);
    if ($stmt->fetch()) {
        jsonError('Usuário ou email já registrado.');
    }

    $db->beginTransaction();
    try {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $db->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$username, $email, $hash]);
        $userId = $db->lastInsertId();

        $x = rand(50, WORLD_SIZE - 50);
        $y = rand(50, WORLD_SIZE - 50);
        $attempts = 0;
        while ($attempts < 100) {
            $check = $db->prepare('SELECT id FROM villages WHERE x = ? AND y = ?');
            $check->execute([$x, $y]);
            if (!$check->fetch()) break;
            $x = rand(50, WORLD_SIZE - 50);
            $y = rand(50, WORLD_SIZE - 50);
            $attempts++;
        }

        $stmt = $db->prepare('INSERT INTO villages (user_id, name, x, y, wood, clay, iron, max_population) VALUES (?, ?, ?, ?, 500, 500, 500, 240)');
        $stmt->execute([$userId, 'Aldeia de ' . $username, $x, $y]);
        $villageId = $db->lastInsertId();

        $buildingTypes = ['headquarters', 'timber_camp', 'clay_pit', 'iron_mine', 'warehouse', 'farm', 'barracks', 'wall'];
        $stmtB = $db->prepare('INSERT INTO village_buildings (village_id, building_type, level) VALUES (?, ?, ?)');
        foreach ($buildingTypes as $type) {
            $level = ($type === 'headquarters') ? 1 : 0;
            $stmtB->execute([$villageId, $type, $level]);
        }

        $troopTypes = ['spear', 'sword', 'archer', 'light_cavalry', 'heavy_cavalry', 'ram', 'catapult'];
        $stmtT = $db->prepare('INSERT INTO village_troops (village_id, troop_type, quantity) VALUES (?, ?, 0)');
        foreach ($troopTypes as $type) {
            $stmtT->execute([$villageId, $type]);
        }

        $db->commit();

        $_SESSION['user_id'] = $userId;
        jsonResponse(['success' => true, 'message' => 'Registro realizado com sucesso!', 'user_id' => $userId]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonError('Erro ao criar conta: ' . ($e->getMessage()));
    }
}

elseif ($action === 'login' && $method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';

    if (empty($username) || empty($password)) {
        jsonError('Preencha todos os campos.');
    }

    $db = getDB();
    $stmt = $db->prepare('SELECT id, password_hash FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonError('Usuário ou senha incorretos.');
    }

    $db->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);

    $_SESSION['user_id'] = $user['id'];
    jsonResponse(['success' => true, 'message' => 'Login realizado!', 'user_id' => $user['id']]);
}

elseif ($action === 'logout') {
    session_destroy();
    jsonResponse(['success' => true, 'message' => 'Logout realizado.']);
}

elseif ($action === 'check') {
    if (isLoggedIn()) {
        $db = getDB();
        $stmt = $db->prepare('SELECT id, username FROM users WHERE id = ?');
        $stmt->execute([getUserId()]);
        $user = $stmt->fetch();
        jsonResponse(['logged_in' => true, 'user' => $user]);
    }
    jsonResponse(['logged_in' => false]);
}

else {
    jsonError('Ação inválida.', 404);
}
