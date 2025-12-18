<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Требуется авторизация']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$user = new User($db, $logger);
$role = new Role($db, $logger);

if ($method === 'GET') {
    $userId = $_GET['id'] ?? 0;
    
    if (!$userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Не указан ID пользователя']);
        exit;
    }
    
    if (!$auth->hasPermission('users.view')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
        exit;
    }
    
    $userData = $user->getById($userId);
    if ($userData) {
        echo json_encode(['success' => true, 'user' => $userData]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Пользователь не найден']);
    }
    exit;
}

switch ($method) {
    case 'POST':
        if (!$auth->hasPermission('users.create')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $username = trim($data['username'] ?? '');
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        $fullName = trim($data['full_name'] ?? '');
        $status = $data['status'] ?? 'active';
        
        if (empty($username) || empty($email) || empty($password) || empty($fullName)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Заполните все обязательные поля']);
            exit;
        }
        
        if ($user->getByUsername($username)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Имя пользователя уже занято']);
            exit;
        }
        
        if ($user->getByEmail($email)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Email уже зарегистрирован']);
            exit;
        }
        
        try {
            $userId = $user->create($username, $email, $password, $fullName);
            $user->update($userId, ['status' => $status]);
            
            $employeeRole = $role->getBySlug('employee');
            if ($employeeRole) {
                $role->assignToUser($userId, $employeeRole['id'], $auth->getCurrentUser()['id']);
            }
            
            echo json_encode(['success' => true, 'message' => 'Пользователь создан', 'user_id' => $userId]);
        } catch (Exception $e) {
            $logger->error("Failed to create user", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при создании пользователя']);
        }
        break;
        
    case 'PUT':
        if (!$auth->hasPermission('users.edit')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $userId = $data['user_id'] ?? 0;
        
        if (!$userId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Не указан ID пользователя']);
            exit;
        }
        
        $updateData = [];
        if (isset($data['email'])) $updateData['email'] = trim($data['email']);
        if (isset($data['full_name'])) $updateData['full_name'] = trim($data['full_name']);
        if (isset($data['status'])) $updateData['status'] = $data['status'];
        
        if (empty($updateData)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Нет данных для обновления']);
            exit;
        }
        
        try {
            $user->update($userId, $updateData);
            echo json_encode(['success' => true, 'message' => 'Пользователь обновлен']);
        } catch (Exception $e) {
            $logger->error("Failed to update user", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении пользователя']);
        }
        break;
        
    case 'DELETE':
        if (!$auth->hasPermission('users.delete')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $userId = $_GET['id'] ?? 0;
        
        if (!$userId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Не указан ID пользователя']);
            exit;
        }
        
        if ($userId == $auth->getCurrentUser()['id']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Нельзя заблокировать самого себя']);
            exit;
        }
        
        try {
            $user->update($userId, ['status' => 'suspended']);
            $logger->info("User blocked", ['user_id' => $userId, 'blocked_by' => $auth->getCurrentUser()['id']]);
            echo json_encode(['success' => true, 'message' => 'Пользователь заблокирован']);
        } catch (Exception $e) {
            $logger->error("Failed to block user", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при блокировке пользователя']);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Метод не поддерживается']);
}
