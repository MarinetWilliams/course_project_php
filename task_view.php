<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentUser = $auth->getCurrentUser();
$task = new Task($db, $logger);
$taskComment = new TaskComment($db, $logger);
$activity = new Activity($db, $logger);
$user = new User($db, $logger);

$taskId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$taskId) {
    header('Location: tasks.php');
    exit;
}

$canViewAll = $auth->hasPermission('tasks.view_all');
$canEdit = $auth->hasPermission('tasks.edit');
$canDelete = $auth->hasPermission('tasks.delete');

$taskData = null;
$comments = [];
$activities = [];
$error = '';
$success = '';

try {
    $taskData = $task->getById($taskId);
    
    if (!$taskData) {
        $error = 'Задача не найдена';
    } else {
        if (!$canViewAll && $taskData['assigned_to'] != $currentUser['id'] && $taskData['assigned_by'] != $currentUser['id']) {
            $error = 'Доступ запрещен';
        } else {
            $comments = $taskComment->getByTaskId($taskId);
            $activities = $activity->getByTaskId($taskId);
            
            $logger->debug("Task view page loaded", [
                'task_id' => $taskId,
                'user_id' => $currentUser['id'],
                'comments_count' => count($comments),
                'activities_count' => count($activities)
            ]);
        }
    }
} catch (Exception $e) {
    $error = 'Ошибка при загрузке данных: ' . $e->getMessage();
    $logger->error("Failed to load task view", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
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

$statusNames = [
    'pending' => 'Ожидает',
    'in_progress' => 'В работе',
    'completed' => 'Выполнено',
    'cancelled' => 'Отменено'
];

$priorityNames = [
    'low' => 'Низкий',
    'medium' => 'Средний',
    'high' => 'Высокий',
    'urgent' => 'Срочный'
];

$priorityColors = [
    'low' => '#4caf50',
    'medium' => '#ff9800',
    'high' => '#f44336',
    'urgent' => '#9c27b0'
];

$statusColors = [
    'pending' => '#9e9e9e',
    'in_progress' => '#2196f3',
    'completed' => '#4caf50',
    'cancelled' => '#f44336'
];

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
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Задача - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/tasks.css">
    <link rel="stylesheet" href="assets/css/task_view.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <div>
                    <a href="tasks.php" class="back-link">← Назад к списку</a>
                    <h2>Задача #<?php echo $taskId; ?></h2>
                </div>
                <div class="task-actions-header">
                    <?php if ($canEdit && $taskData): ?>
                        <button class="btn btn-primary" onclick="openEditModal()">Редактировать</button>
                    <?php endif; ?>
                    <?php if ($canDelete && $taskData): ?>
                        <button class="btn btn-danger" onclick="deleteTask()">Удалить</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <?php if ($taskData): ?>
                <div class="task-view-container">
                    <div class="task-main">
                        <div class="task-details-card">
                            <h3><?php echo htmlspecialchars($taskData['title']); ?></h3>
                            
                            <div class="task-details-meta">
                                <div class="task-detail-item">
                                    <span class="task-detail-label">Статус:</span>
                                    <span class="task-status" style="background: <?php echo $statusColors[$taskData['status']]; ?>">
                                        <?php echo htmlspecialchars($statusNames[$taskData['status']]); ?>
                                    </span>
                                </div>
                                <div class="task-detail-item">
                                    <span class="task-detail-label">Приоритет:</span>
                                    <span class="task-priority" style="color: <?php echo $priorityColors[$taskData['priority']]; ?>">
                                        <?php echo htmlspecialchars($priorityNames[$taskData['priority']]); ?>
                                    </span>
                                </div>
                            </div>

                            <?php if ($taskData['description']): ?>
                                <div class="task-description-section">
                                    <h4>Описание</h4>
                                    <p><?php echo nl2br(htmlspecialchars($taskData['description'])); ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="task-info-grid">
                                <div class="task-info-item">
                                    <span class="task-info-label">Исполнитель:</span>
                                    <span><?php echo $taskData['assigned_to_name'] ? htmlspecialchars($taskData['assigned_to_name']) : 'Не назначен'; ?></span>
                                </div>
                                <div class="task-info-item">
                                    <span class="task-info-label">Создатель:</span>
                                    <span><?php echo $taskData['assigned_by_name'] ? htmlspecialchars($taskData['assigned_by_name']) : 'Неизвестно'; ?></span>
                                </div>
                                <?php if ($taskData['due_date']): ?>
                                    <div class="task-info-item">
                                        <span class="task-info-label">Срок выполнения:</span>
                                        <span class="<?php echo strtotime($taskData['due_date']) < time() && $taskData['status'] !== 'completed' ? 'task-overdue' : ''; ?>">
                                            <?php echo date('d.m.Y H:i', strtotime($taskData['due_date'])); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <div class="task-info-item">
                                    <span class="task-info-label">Создана:</span>
                                    <span><?php echo date('d.m.Y H:i', strtotime($taskData['created_at'])); ?></span>
                                </div>
                                <?php if ($taskData['updated_at'] != $taskData['created_at']): ?>
                                    <div class="task-info-item">
                                        <span class="task-info-label">Обновлена:</span>
                                        <span><?php echo date('d.m.Y H:i', strtotime($taskData['updated_at'])); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="task-activities-card">
                            <h4>Списания времени</h4>
                            <?php if (empty($activities)): ?>
                                <p class="empty-state">Нет списаний времени</p>
                            <?php else: ?>
                                <div class="activities-list">
                                    <?php 
                                    $totalTime = 0;
                                    foreach ($activities as $act): 
                                        $totalTime += $act['time_spent'];
                                    ?>
                                        <div class="activity-item">
                                            <div class="activity-header">
                                                <span class="activity-type activity-type-<?php echo $act['activity_type']; ?>">
                                                    <?php echo htmlspecialchars($activityTypes[$act['activity_type']] ?? $act['activity_type']); ?>
                                                </span>
                                                <span class="activity-time"><?php echo formatTime($act['time_spent']); ?></span>
                                            </div>
                                            <div class="activity-user">
                                                <?php echo htmlspecialchars($act['user_name'] ?? 'Удален'); ?>
                                                <small><?php echo date('d.m.Y H:i', strtotime($act['created_at'])); ?></small>
                                            </div>
                                            <?php if ($act['description']): ?>
                                                <div class="activity-description"><?php echo nl2br(htmlspecialchars($act['description'])); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="activities-total">
                                    <strong>Всего времени: <?php echo formatTime($totalTime); ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="task-comments-section">
                        <h4>Комментарии (<?php echo count($comments); ?>)</h4>
                        <div class="comments-list">
                            <?php if (empty($comments)): ?>
                                <p class="empty-state">Нет комментариев</p>
                            <?php else: ?>
                                <?php foreach ($comments as $comment): ?>
                                    <div class="comment-item">
                                        <div class="comment-header">
                                            <span class="comment-author"><?php echo htmlspecialchars($comment['user_name'] ?? 'Удален'); ?></span>
                                            <span class="comment-date"><?php echo date('d.m.Y H:i', strtotime($comment['created_at'])); ?></span>
                                        </div>
                                        <div class="comment-text"><?php echo nl2br(htmlspecialchars($comment['comment'])); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="comment-form">
                            <form id="addCommentForm" onsubmit="addComment(event)">
                                <textarea name="comment" placeholder="Добавить комментарий..." required rows="3"></textarea>
                                <button type="submit" class="btn btn-primary">Добавить комментарий</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <?php if ($canEdit && $taskData): ?>
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('editModal')">&times;</span>
            <h3>Редактировать задачу</h3>
            <form id="editTaskForm" onsubmit="updateTask(event)">
                <input type="hidden" id="edit_task_id" name="id" value="<?php echo $taskData['id']; ?>">
                <div class="form-group">
                    <label for="edit_title">Название *</label>
                    <input type="text" id="edit_title" name="title" value="<?php echo htmlspecialchars($taskData['title']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="edit_description">Описание</label>
                    <textarea id="edit_description" name="description" rows="4"><?php echo htmlspecialchars($taskData['description'] ?? ''); ?></textarea>
                </div>
                <?php if ($canViewAll): ?>
                    <div class="form-group">
                        <label for="edit_assigned_to">Исполнитель</label>
                        <select id="edit_assigned_to" name="assigned_to">
                            <option value="">Не назначен</option>
                            <?php 
                            $users = $user->getAll();
                            foreach ($users as $u): 
                            ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo ($taskData['assigned_to'] == $u['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="edit_status">Статус</label>
                    <select id="edit_status" name="status">
                        <?php foreach ($statusNames as $status => $name): ?>
                            <option value="<?php echo $status; ?>" <?php echo ($taskData['status'] == $status) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_priority">Приоритет</label>
                    <select id="edit_priority" name="priority">
                        <?php foreach ($priorityNames as $priority => $name): ?>
                            <option value="<?php echo $priority; ?>" <?php echo ($taskData['priority'] == $priority) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_due_date">Срок выполнения</label>
                    <input type="datetime-local" id="edit_due_date" name="due_date" value="<?php echo $taskData['due_date'] ? date('Y-m-d\TH:i', strtotime($taskData['due_date'])) : ''; ?>">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">Отмена</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/task_view.js"></script>
</body>
</html>

