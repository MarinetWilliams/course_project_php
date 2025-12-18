<?php
require_once '../init.php';

header('Content-Type: application/json; charset=utf-8');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$group = new Group($db, $logger);
$currentUser = $auth->getCurrentUser();

try {
    switch ($method) {
        case 'GET':
            $groupId = isset($_GET['id']) ? (int)$_GET['id'] : null;
            
            if ($groupId) {
                if (!$auth->hasPermission('groups.view')) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Нет доступа']);
                    exit;
                }
                
                $groupData = $group->getById($groupId);
                
                if ($groupData) {
                    echo json_encode(['success' => true, 'data' => $groupData]);
                } else {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'message' => 'Группа не найдена']);
                }
            } else {
                if (!$auth->hasPermission('groups.view')) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Нет доступа']);
                    exit;
                }
                
                // Опциональный фильтр по создателю группы
                $filterCreatedBy = isset($_GET['created_by']) ? (int)$_GET['created_by'] : null;
                if ($filterCreatedBy === 0) {
                    $filterCreatedBy = null;
                }
                
                $groups = $group->getAll($filterCreatedBy);
                echo json_encode(['success' => true, 'data' => $groups]);
            }
            break;
            
        case 'POST':
            $action = $_POST['action'] ?? '';
            $input = json_decode(file_get_contents('php://input'), true);
            
            if ($action === 'create' || ($input && $input['action'] === 'create')) {
                if (!$auth->hasPermission('groups.create')) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Нет доступа']);
                    exit;
                }
                
                $name = trim($input['name'] ?? $_POST['name'] ?? '');
                $description = trim($input['description'] ?? $_POST['description'] ?? '');
                $userIds = $input['user_ids'] ?? $_POST['user_ids'] ?? [];
                
                if (empty($name)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Название группы обязательно']);
                    exit;
                }
                
                $groupId = $group->create($name, $description, $currentUser['id']);
                
                if (!empty($userIds) && is_array($userIds)) {
                    $group->bulkAddUsers($groupId, $userIds, $currentUser['id']);
                }
                
                echo json_encode(['success' => true, 'data' => ['id' => $groupId]]);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Неверный запрос']);
            }
            break;
            
        case 'PUT':
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!$auth->hasPermission('groups.edit')) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Нет доступа']);
                exit;
            }
            
            $groupId = (int)($input['id'] ?? 0);
            $name = trim($input['name'] ?? '');
            $description = trim($input['description'] ?? '');
            
            if (empty($name) || $groupId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Неверные данные']);
                exit;
            }
            
            $group->update($groupId, $name, $description);
            echo json_encode(['success' => true]);
            break;
            
        case 'DELETE':
            $groupId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            
            if (!$auth->hasPermission('groups.delete')) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Нет доступа']);
                exit;
            }
            
            if ($groupId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Неверный ID группы']);
                exit;
            }
            
            $group->delete($groupId);
            echo json_encode(['success' => true]);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Метод не поддерживается']);
    }
} catch (Exception $e) {
    $logger->error("Groups API error", [
        'method' => $method,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Внутренняя ошибка сервера']);
}

