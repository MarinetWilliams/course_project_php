<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json; charset=utf-8');

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Не авторизован']);
    exit;
}

$date = $_GET['date'] ?? '';
$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

if (!$date || !$userId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Не указаны дата или пользователь']);
    exit;
}

$canViewAll = $auth->hasPermission('worktime.view_all');
$currentUser = $auth->getCurrentUser();

if (!$canViewAll && $userId != $currentUser['id']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
    exit;
}

try {
    $activity = new Activity($db, $logger);
    $activities = $activity->getDetailedByDate($userId, $date);
    
    $totalSeconds = 0;
    $activityTypes = [
        'development' => 'Разработка',
        'testing' => 'Тестирование',
        'meeting' => 'Встреча',
        'documentation' => 'Документация',
        'code_review' => 'Code Review',
        'debugging' => 'Отладка',
        'research' => 'Исследование',
        'other' => 'Другое'
    ];
    
    $formattedActivities = [];
    foreach ($activities as $act) {
        $totalSeconds += $act['time_spent'];
        $hours = floor($act['time_spent'] / 3600);
        $minutes = floor(($act['time_spent'] % 3600) / 60);
        $timeFormatted = ($hours > 0 ? $hours . ' ч ' : '') . ($minutes > 0 ? $minutes . ' мин' : '');
        
        $formattedActivities[] = [
            'task_title' => $act['task_title'] ?? 'Удалена',
            'activity_type' => $act['activity_type'],
            'activity_type_name' => $activityTypes[$act['activity_type']] ?? $act['activity_type'],
            'time_spent' => $act['time_spent'],
            'time_formatted' => $timeFormatted,
            'description' => $act['description']
        ];
    }
    
    $totalHours = round($totalSeconds / 3600, 2);
    
    echo json_encode([
        'success' => true,
        'date' => date('d.m.Y', strtotime($date)),
        'total_seconds' => $totalSeconds,
        'total_hours' => $totalHours,
        'activities' => $formattedActivities
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    $logger->error("Failed to fetch timesheet day details", [
        'date' => $date,
        'user_id' => $userId,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Внутренняя ошибка сервера']);
}

