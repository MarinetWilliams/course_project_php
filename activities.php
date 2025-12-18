<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentUser = $auth->getCurrentUser();
$activity = new Activity($db, $logger);
$user = new User($db, $logger);
$task = new Task($db, $logger);

$canViewAll = $auth->hasPermission('activities.view_all');
if (!$canViewAll) {
    $auth->requirePermission('activities.view');
}

$activities = [];
$users = [];
$tasks = [];
$totalCount = 0;
$error = '';
$success = '';

$filters = [
    'user_id' => isset($_GET['user_id']) ? (int)$_GET['user_id'] : ($canViewAll ? null : $currentUser['id']),
    'task_id' => isset($_GET['task_id']) ? (int)$_GET['task_id'] : null,
    'activity_type' => $_GET['activity_type'] ?? '',
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'search' => $_GET['search'] ?? ''
];

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

try {
    if ($canViewAll) {
        $users = $user->getAll();
    }
    
    $tasks = $task->getAll();
    
    $activities = $activity->getAll($filters, $limit, $offset);
    $totalCount = $activity->getCount($filters);
    
    $logger->debug("Activities page loaded", [
        'user_id' => $currentUser['id'],
        'can_view_all' => $canViewAll,
        'filters' => $filters,
        'count' => count($activities),
        'total' => $totalCount
    ]);
} catch (Exception $e) {
    $error = 'Ошибка при загрузке данных: ' . $e->getMessage();
    $logger->error("Failed to load activities", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
}

function formatTime($seconds) {
    $seconds = max(0, (int)$seconds);
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    if ($hours > 0 && $minutes > 0) {
        return $hours . ' ч ' . $minutes . ' мин';
    } elseif ($hours > 0) {
        return $hours . ' ч';
    } elseif ($minutes > 0) {
        return $minutes . ' мин';
    } else {
        return $seconds . ' сек';
    }
}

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

$totalPages = ceil($totalCount / $limit);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Списание времени - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/activities.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h2>Списание времени по задачам</h2>
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>
            </div>

            <div class="filters-section">
                <form method="GET" class="filters-form">
                    <?php if ($canViewAll): ?>
                        <div class="filter-group">
                            <label for="user_id">Пользователь:</label>
                            <select name="user_id" id="user_id">
                                <option value="">Все пользователи</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo ($filters['user_id'] == $u['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    
                    <div class="filter-group">
                        <label for="task_id">Задача:</label>
                        <select name="task_id" id="task_id">
                            <option value="">Все задачи</option>
                            <?php foreach ($tasks as $t): ?>
                                <option value="<?php echo $t['id']; ?>" <?php echo ($filters['task_id'] == $t['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($t['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="activity_type">Тип списания:</label>
                        <select name="activity_type" id="activity_type">
                            <option value="">Все типы</option>
                            <?php foreach ($activityTypes as $type => $name): ?>
                                <option value="<?php echo $type; ?>" <?php echo ($filters['activity_type'] == $type) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="start_date">С даты:</label>
                        <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($filters['start_date']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="end_date">По дату:</label>
                        <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($filters['end_date']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">Поиск:</label>
                        <input type="text" name="search" id="search" placeholder="Поиск..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <a href="activities.php" class="btn btn-secondary">Сбросить</a>
                    </div>
                </form>
            </div>

            <div class="activities-section">
                <div class="activities-header">
                    <p class="activities-count">Найдено: <?php echo $totalCount; ?> записей</p>
                </div>

                <div class="activities-table-wrapper">
                    <table class="activities-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Задача</th>
                                <th>Пользователь</th>
                                <th>Тип списания</th>
                                <th>Время</th>
                                <th>Описание</th>
                                <th>Дата/Время</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($activities)): ?>
                                <tr>
                                    <td colspan="8" class="empty-state">Нет записей о списании времени</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($activities as $act): ?>
                                    <tr>
                                        <td><?php echo $act['id']; ?></td>
                                        <td>
                                            <?php if ($act['task_title']): ?>
                                                <strong><?php echo htmlspecialchars($act['task_title']); ?></strong>
                                                <small>ID: <?php echo $act['task_id']; ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">Задача удалена</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($act['user_name']): ?>
                                                <?php echo htmlspecialchars($act['user_name']); ?>
                                                <small><?php echo htmlspecialchars($act['user_email']); ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">Удален</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="activity-type activity-type-<?php echo $act['activity_type']; ?>">
                                                <?php echo htmlspecialchars($activityTypes[$act['activity_type']] ?? $act['activity_type']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo formatTime($act['time_spent']); ?></strong>
                                        </td>
                                        <td>
                                            <?php if ($act['description']): ?>
                                                <span class="activity-description"><?php echo htmlspecialchars(substr($act['description'], 0, 100)); ?><?php echo strlen($act['description']) > 100 ? '...' : ''; ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('d.m.Y H:i', strtotime($act['created_at'])); ?></td>
                                        <td>
                                            <button class="btn-icon btn-view" onclick="viewActivity(<?php echo $act['id']; ?>)" title="Просмотр">
                                                👁️
                                            </button>
                                            <?php if ($auth->hasPermission('activities.delete')): ?>
                                                <button class="btn-icon btn-delete" onclick="deleteActivity(<?php echo $act['id']; ?>)" title="Удалить">
                                                    🗑️
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="pagination-link">← Назад</a>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                               class="pagination-link <?php echo ($i == $page) ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="pagination-link">Вперед →</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <div id="activityModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeActivityModal()">&times;</span>
            <h3>Детали списания времени</h3>
            <div id="activityDetails"></div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/activities.js"></script>
</body>
</html>
