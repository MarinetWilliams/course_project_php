<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json; charset=utf-8');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Не авторизован']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$taskComment = new TaskComment($db, $logger);
$task = new Task($db, $logger);
$currentUser = $auth->getCurrentUser();

$canViewAll = $auth->hasPermission('tasks.view_all');

try {
    switch ($method) {
        case 'GET':
            $taskId = isset($_GET['task_id']) ? (int)$_GET['task_id'] : null;
            
            if (!$taskId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID задачи не указан']);
                exit;
            }
            
            $taskData = $task->getById($taskId);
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
            
            $comments = $taskComment->getByTaskId($taskId);
            echo json_encode(['success' => true, 'data' => $comments], JSON_UNESCAPED_UNICODE);
            break;
            
        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!isset($input['task_id']) || !isset($input['comment']) || empty(trim($input['comment']))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID задачи и комментарий обязательны']);
                exit;
            }
            
            $taskId = (int)$input['task_id'];
            $comment = trim($input['comment']);
            
            $taskData = $task->getById($taskId);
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
            
            $commentId = $taskComment->create($taskId, $currentUser['id'], $comment);
            $logger->info("Task comment created via API", ['comment_id' => $commentId, 'task_id' => $taskId, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'id' => $commentId, 'message' => 'Комментарий добавлен']);
            break;
            
        case 'PUT':
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : null;
            
            if (!$id || !isset($input['comment']) || empty(trim($input['comment']))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID и комментарий обязательны']);
                exit;
            }
            
            $commentData = $taskComment->getById($id);
            if (!$commentData) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Комментарий не найден']);
                exit;
            }
            
            if ($commentData['user_id'] != $currentUser['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Можно редактировать только свои комментарии']);
                exit;
            }
            
            $taskComment->update($id, trim($input['comment']));
            $logger->info("Task comment updated via API", ['id' => $id, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'message' => 'Комментарий обновлен']);
            break;
            
        case 'DELETE':
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : null);
            
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID не указан']);
                exit;
            }
            
            $commentData = $taskComment->getById($id);
            if (!$commentData) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Комментарий не найден']);
                exit;
            }
            
            if ($commentData['user_id'] != $currentUser['id'] && !$canViewAll) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
                exit;
            }
            
            $taskComment->delete($id);
            $logger->info("Task comment deleted via API", ['id' => $id, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'message' => 'Комментарий удален']);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Метод не поддерживается']);
    }
} catch (Exception $e) {
    $logger->error("Task comments API error", [
        'method' => $method,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Внутренняя ошибка сервера']);
}

