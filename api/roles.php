<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json; charset=utf-8');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$role = new Role($db, $logger);
$permission = new Permission($db, $logger);

switch ($method) {
    case 'GET':
        $roleId = $_GET['id'] ?? null;
        
        if ($roleId) {
            $roleData = $role->getById($roleId);
            if ($roleData) {
                $roleData['permissions'] = $role->getPermissions($roleId);
                echo json_encode(['success' => true, 'role' => $roleData]);
            } else {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Роль не найдена']);
            }
        } else {
            $roles = $role->getAll();
            echo json_encode(['success' => true, 'roles' => $roles]);
        }
        break;
        
    case 'POST':
        if (!$auth->hasPermission('roles.create')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $slug = trim($data['slug'] ?? '');
        $description = trim($data['description'] ?? '');
        
        if (empty($name) || empty($slug)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Название и slug обязательны']);
            exit;
        }
        
        if (!preg_match('/^[a-z0-9_]+$/', $slug)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Slug может содержать только строчные буквы, цифры и подчеркивания']);
            exit;
        }
        
        $existingRole = $role->getBySlug($slug);
        if ($existingRole) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Роль с таким slug уже существует']);
            exit;
        }
        
        try {
            $roleId = $role->create($name, $slug, $description);
            echo json_encode(['success' => true, 'message' => 'Роль создана', 'role_id' => $roleId]);
        } catch (Exception $e) {
            $logger->error("Failed to create role", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при создании роли']);
        }
        break;
        
    case 'PUT':
        if (!$auth->hasPermission('roles.edit')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $roleId = $data['role_id'] ?? 0;
        
        if (!$roleId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Не указан ID роли']);
            exit;
        }
        
        $roleData = $role->getById($roleId);
        if (!$roleData) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Роль не найдена']);
            exit;
        }
        
        if ($roleData['is_system']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Нельзя редактировать системную роль']);
            exit;
        }
        
        $updateData = [];
        if (isset($data['name'])) $updateData['name'] = trim($data['name']);
        if (isset($data['slug'])) {
            $slug = trim($data['slug']);
            if (!preg_match('/^[a-z0-9_]+$/', $slug)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Slug может содержать только строчные буквы, цифры и подчеркивания']);
                exit;
            }
            $existingRole = $role->getBySlug($slug);
            if ($existingRole && $existingRole['id'] != $roleId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Роль с таким slug уже существует']);
                exit;
            }
            $updateData['slug'] = $slug;
        }
        if (isset($data['description'])) $updateData['description'] = trim($data['description']);
        
        if (empty($updateData)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Нет данных для обновления']);
            exit;
        }
        
        try {
            $role->update($roleId, $updateData);
            echo json_encode(['success' => true, 'message' => 'Роль обновлена']);
        } catch (Exception $e) {
            $logger->error("Failed to update role", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении роли']);
        }
        break;
        
    case 'DELETE':
        if (!$auth->hasPermission('roles.delete')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $roleId = $_GET['id'] ?? 0;
        
        if (!$roleId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Не указан ID роли']);
            exit;
        }
        
        $roleData = $role->getById($roleId);
        if (!$roleData) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Роль не найдена']);
            exit;
        }
        
        if ($roleData['is_system']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Нельзя удалить системную роль']);
            exit;
        }
        
        try {
            $role->delete($roleId);
            echo json_encode(['success' => true, 'message' => 'Роль удалена']);
        } catch (Exception $e) {
            $logger->error("Failed to delete role", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при удалении роли']);
        }
        break;
        
    case 'PATCH':
        if (!$auth->hasPermission('roles.manage_permissions')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Недостаточно прав']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $roleId = $data['role_id'] ?? 0;
        $permissionIds = $data['permissions'] ?? [];
        
        if (!$roleId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Не указан ID роли']);
            exit;
        }
        
        $roleData = $role->getById($roleId);
        if (!$roleData) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Роль не найдена']);
            exit;
        }
        
        try {
            $role->syncPermissions($roleId, $permissionIds);
            echo json_encode(['success' => true, 'message' => 'Права обновлены']);
        } catch (Exception $e) {
            $logger->error("Failed to update role permissions", ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении прав']);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Метод не поддерживается']);
        break;
}
