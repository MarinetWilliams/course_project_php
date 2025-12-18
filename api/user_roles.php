<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Требуется авторизация']);
    exit;
}

if (!$auth->hasPermission('users.assign_roles')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$role = new Role($db, $logger);

if ($method === 'GET') {
    $userId = $_GET['user_id'] ?? 0;
    
    if (!$userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Не указан ID пользователя']);
        exit;
    }
    
    $userRoles = $role->getUserRoles($userId);
    echo json_encode(['success' => true, 'roles' => $userRoles]);
    exit;
}

if ($method === 'PUT') {
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = $data['user_id'] ?? 0;
    $roleIds = $data['role_ids'] ?? [];
    
    if (!$userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Не указан ID пользователя']);
        exit;
    }
    
    try {
        $currentRoles = $role->getUserRoles($userId);
        $currentRoleIds = array_column($currentRoles, 'id');
        
        $rolesToAdd = array_diff($roleIds, $currentRoleIds);
        $rolesToRemove = array_diff($currentRoleIds, $roleIds);
        
        $assignedBy = $auth->getCurrentUser()['id'];
        
        foreach ($rolesToAdd as $roleId) {
            $role->assignToUser($userId, $roleId, $assignedBy);
        }
        
        foreach ($rolesToRemove as $roleId) {
            $role->removeFromUser($userId, $roleId);
        }
        
        echo json_encode(['success' => true, 'message' => 'Роли обновлены']);
    } catch (Exception $e) {
        $logger->error("Failed to update user roles", ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении ролей']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Метод не поддерживается']);

