<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json; charset=utf-8');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Не авторизован']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$task = new Task($db, $logger);
$currentUser = $auth->getCurrentUser();

$canViewAll = $auth->hasPermission('tasks.view_all');
$canCreate = $auth->hasPermission('tasks.create');
$canEdit = $auth->hasPermission('tasks.edit');
$canDelete = $auth->hasPermission('tasks.delete');

try {
    switch ($method) {
        case 'GET':
            $id = isset($_GET['id']) ? (int)$_GET['id'] : null;
            
            if ($id) {
                $taskData = $task->getById($id);
                if (!$taskData) {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Задача не найдена']);
                    exit;
                }
                
                if (!$canViewAll && $taskData['assigned_to'] != $currentUser['id']) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
                    exit;
                }
                
                echo json_encode(['success' => true, 'data' => $taskData], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID не указан']);
            }
            break;
            
        case 'POST':
            if (!$canCreate) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Недостаточно прав']);
                exit;
            }
            
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!isset($input['title']) || empty($input['title'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Название задачи обязательно']);
                exit;
            }
            
            $title = $input['title'];
            $description = $input['description'] ?? null;
            $assignedTo = isset($input['assigned_to']) && $input['assigned_to'] !== '' ? (int)$input['assigned_to'] : null;
            $priority = $input['priority'] ?? 'medium';
            $dueDate = isset($input['due_date']) && $input['due_date'] !== '' ? $input['due_date'] : null;
            
            if (!$canViewAll && $assignedTo && $assignedTo != $currentUser['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Недостаточно прав для назначения задачи другому пользователю']);
                exit;
            }
            
            $taskId = $task->create($title, $description, $assignedTo, $currentUser['id'], $priority, $dueDate);
            $logger->info("Task created via API", ['task_id' => $taskId, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'id' => $taskId, 'message' => 'Задача создана']);
            break;
            
        case 'PUT':
            if (!$canEdit) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Недостаточно прав']);
                exit;
            }
            
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : null;
            
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID не указан']);
                exit;
            }
            
            $taskData = $task->getById($id);
            if (!$taskData) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Задача не найдена']);
                exit;
            }
            
            if (!$canViewAll && $taskData['assigned_to'] != $currentUser['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
                exit;
            }
            
            $updateData = [];
            if (isset($input['title'])) $updateData['title'] = $input['title'];
            if (isset($input['description'])) $updateData['description'] = $input['description'];
            if (isset($input['status'])) $updateData['status'] = $input['status'];
            if (isset($input['priority'])) $updateData['priority'] = $input['priority'];
            if (isset($input['due_date'])) $updateData['due_date'] = $input['due_date'] !== '' ? $input['due_date'] : null;
            if (isset($input['assigned_to']) && $canViewAll) {
                $updateData['assigned_to'] = $input['assigned_to'] !== '' ? (int)$input['assigned_to'] : null;
            }
            
            $task->update($id, $updateData);
            $logger->info("Task updated via API", ['id' => $id, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'message' => 'Задача обновлена']);
            break;
            
        case 'DELETE':
            if (!$canDelete) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Недостаточно прав']);
                exit;
            }
            
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : null);
            
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID не указан']);
                exit;
            }
            
            $taskData = $task->getById($id);
            if (!$taskData) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Задача не найдена']);
                exit;
            }
            
            if (!$canViewAll && $taskData['assigned_to'] != $currentUser['id'] && $taskData['assigned_by'] != $currentUser['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
                exit;
            }
            
            $task->delete($id);
            $logger->info("Task deleted via API", ['id' => $id, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'message' => 'Задача удалена']);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Метод не поддерживается']);
    }
} catch (Exception $e) {
    $logger->error("Tasks API error", [
        'method' => $method,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Внутренняя ошибка сервера']);
}

