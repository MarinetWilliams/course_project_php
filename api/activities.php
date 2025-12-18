<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json; charset=utf-8');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Не авторизован']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$activity = new Activity($db, $logger);
$currentUser = $auth->getCurrentUser();

$canViewAll = $auth->hasPermission('activities.view_all');
$canDelete = $auth->hasPermission('activities.delete');
$canEdit = $auth->hasPermission('activities.edit');

try {
    switch ($method) {
        case 'GET':
            $id = isset($_GET['id']) ? (int)$_GET['id'] : null;
            
            if ($id) {
                $act = $activity->getById($id);
                if (!$act) {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Запись не найдена']);
                    exit;
                }
                
                if (!$canViewAll && $act['user_id'] != $currentUser['id']) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
                    exit;
                }
                
                echo json_encode(['success' => true, 'data' => $act], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'ID не указан']);
            }
            break;
            
        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!isset($input['task_id']) || !isset($input['activity_type']) || !isset($input['time_spent'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Не указаны обязательные поля']);
                exit;
            }
            
            $taskId = (int)$input['task_id'];
            $activityType = $input['activity_type'];
            $timeSpent = (int)$input['time_spent'];
            $description = $input['description'] ?? null;
            $userId = $input['user_id'] ?? $currentUser['id'];
            $date = $input['date'] ?? null;
            
            if (!$canViewAll && $userId != $currentUser['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Недостаточно прав']);
                exit;
            }
            
            $activityId = $activity->create($taskId, $userId, $activityType, $timeSpent, $description, $date);
            $logger->info("Activity created via API", ['activity_id' => $activityId, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'id' => $activityId, 'message' => 'Списание времени добавлено']);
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
            
            $act = $activity->getById($id);
            if (!$act) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Запись не найдена']);
                exit;
            }
            
            $updateData = [];
            if (isset($input['activity_type'])) $updateData['activity_type'] = $input['activity_type'];
            if (isset($input['time_spent'])) $updateData['time_spent'] = (int)$input['time_spent'];
            if (isset($input['description'])) $updateData['description'] = $input['description'];
            
            $activity->update($id, $updateData);
            $logger->info("Activity updated via API", ['id' => $id, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'message' => 'Запись обновлена']);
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
            
            $act = $activity->getById($id);
            if (!$act) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Запись не найдена']);
                exit;
            }
            
            $activity->delete($id);
            $logger->info("Activity deleted via API", ['id' => $id, 'user_id' => $currentUser['id']]);
            
            echo json_encode(['success' => true, 'message' => 'Запись удалена']);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Метод не поддерживается']);
    }
} catch (Exception $e) {
    $logger->error("Activities API error", [
        'method' => $method,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Внутренняя ошибка сервера']);
}
