<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentUser = $auth->getCurrentUser();
$task = new Task($db, $logger);
$user = new User($db, $logger);

$canViewAll = $auth->hasPermission('tasks.view_all');
if (!$canViewAll) {
    $auth->requirePermission('tasks.view');
}

$tasks = [];
$users = [];
$totalCount = 0;
$error = '';
$success = '';

$filters = [
    'status' => $_GET['status'] ?? '',
    'assigned_to' => isset($_GET['assigned_to']) ? (int)$_GET['assigned_to'] : ($canViewAll ? null : $currentUser['id']),
    'assigned_by' => isset($_GET['assigned_by']) ? (int)$_GET['assigned_by'] : null,
    'priority' => $_GET['priority'] ?? '',
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'due_date_from' => $_GET['due_date_from'] ?? '',
    'due_date_to' => $_GET['due_date_to'] ?? '',
    'search' => $_GET['search'] ?? ''
];

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

try {
    if ($canViewAll) {
        $users = $user->getAll();
    }
    
    $tasks = $task->getAll($filters, $limit, $offset);
    $totalCount = $task->getCount($filters);
    
    $logger->debug("Tasks page loaded", [
        'user_id' => $currentUser['id'],
        'can_view_all' => $canViewAll,
        'filters' => $filters,
        'count' => count($tasks),
        'total' => $totalCount
    ]);
} catch (Exception $e) {
    $error = 'Ошибка при загрузке данных: ' . $e->getMessage();
    $logger->error("Failed to load tasks", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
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

$totalPages = ceil($totalCount / $limit);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Задачи - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/tasks.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h2>Задачи</h2>
                <?php if ($auth->hasPermission('tasks.create')): ?>
                    <button class="btn btn-primary" onclick="openCreateModal()">+ Создать задачу</button>
                <?php endif; ?>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="filters-section">
                <form method="GET" class="filters-form">
                    <?php if ($canViewAll): ?>
                        <div class="filter-group">
                            <label for="assigned_to">Исполнитель:</label>
                            <select name="assigned_to" id="assigned_to">
                                <option value="">Все исполнители</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo ($filters['assigned_to'] == $u['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="assigned_by">Создатель:</label>
                            <select name="assigned_by" id="assigned_by">
                                <option value="">Все создатели</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo ($filters['assigned_by'] == $u['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    
                    <div class="filter-group">
                        <label for="status">Статус:</label>
                        <select name="status" id="status">
                            <option value="">Все статусы</option>
                            <?php foreach ($statusNames as $status => $name): ?>
                                <option value="<?php echo $status; ?>" <?php echo ($filters['status'] == $status) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="priority">Приоритет:</label>
                        <select name="priority" id="priority">
                            <option value="">Все приоритеты</option>
                            <?php foreach ($priorityNames as $priority => $name): ?>
                                <option value="<?php echo $priority; ?>" <?php echo ($filters['priority'] == $priority) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="start_date">Создана с:</label>
                        <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($filters['start_date']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="end_date">Создана по:</label>
                        <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($filters['end_date']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="due_date_from">Срок с:</label>
                        <input type="date" name="due_date_from" id="due_date_from" value="<?php echo htmlspecialchars($filters['due_date_from']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="due_date_to">Срок по:</label>
                        <input type="date" name="due_date_to" id="due_date_to" value="<?php echo htmlspecialchars($filters['due_date_to']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">Поиск:</label>
                        <input type="text" name="search" id="search" placeholder="Поиск..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <a href="tasks.php" class="btn btn-secondary">Сбросить</a>
                    </div>
                </form>
            </div>

            <div class="tasks-section">
                <div class="tasks-header">
                    <p class="tasks-count">Найдено: <?php echo $totalCount; ?> задач</p>
                </div>

                <div class="tasks-grid">
                    <?php if (empty($tasks)): ?>
                        <div class="empty-state">Нет задач</div>
                    <?php else: ?>
                        <?php foreach ($tasks as $t): ?>
                            <div class="task-card" data-task-id="<?php echo $t['id']; ?>">
                                <div class="task-header">
                                    <h3 class="task-title">
                                        <a href="task_view.php?id=<?php echo $t['id']; ?>" class="task-title-link">
                                            <?php echo htmlspecialchars($t['title']); ?>
                                        </a>
                                    </h3>
                                    <div class="task-actions">
                                        <button class="btn-icon btn-view" onclick="window.location.href='task_view.php?id=<?php echo $t['id']; ?>'" title="Просмотр">👁️</button>
                                        <?php if ($auth->hasPermission('tasks.edit')): ?>
                                            <button class="btn-icon btn-edit" onclick="openEditModal(<?php echo $t['id']; ?>)" title="Редактировать">✏️</button>
                                        <?php endif; ?>
                                        <?php if ($auth->hasPermission('tasks.delete')): ?>
                                            <button class="btn-icon btn-delete" onclick="deleteTask(<?php echo $t['id']; ?>)" title="Удалить">🗑️</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($t['description']): ?>
                                    <p class="task-description"><?php echo htmlspecialchars(substr($t['description'], 0, 150)); ?><?php echo strlen($t['description']) > 150 ? '...' : ''; ?></p>
                                <?php endif; ?>
                                
                                <div class="task-meta">
                                    <div class="task-meta-item">
                                        <span class="task-label">Статус:</span>
                                        <span class="task-status" style="background: <?php echo $statusColors[$t['status']]; ?>">
                                            <?php echo htmlspecialchars($statusNames[$t['status']]); ?>
                                        </span>
                                    </div>
                                    <div class="task-meta-item">
                                        <span class="task-label">Приоритет:</span>
                                        <span class="task-priority" style="color: <?php echo $priorityColors[$t['priority']]; ?>">
                                            <?php echo htmlspecialchars($priorityNames[$t['priority']]); ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="task-info">
                                    <div class="task-info-item">
                                        <span class="task-label">Исполнитель:</span>
                                        <span><?php echo $t['assigned_to_name'] ? htmlspecialchars($t['assigned_to_name']) : 'Не назначен'; ?></span>
                                    </div>
                                    <?php if ($t['due_date']): ?>
                                        <div class="task-info-item">
                                            <span class="task-label">Срок:</span>
                                            <span class="<?php echo strtotime($t['due_date']) < time() && $t['status'] !== 'completed' ? 'task-overdue' : ''; ?>">
                                                <?php echo date('d.m.Y', strtotime($t['due_date'])); ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="task-info-item">
                                        <span class="task-label">Создана:</span>
                                        <span><?php echo date('d.m.Y H:i', strtotime($t['created_at'])); ?></span>
                                    </div>
                                    <?php if ($canViewAll && $t['assigned_by_name']): ?>
                                        <div class="task-info-item">
                                            <span class="task-label">Создатель:</span>
                                            <span><?php echo htmlspecialchars($t['assigned_by_name']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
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

    <?php if ($auth->hasPermission('tasks.create')): ?>
    <div id="createModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('createModal')">&times;</span>
            <h3>Создать задачу</h3>
            <form id="createTaskForm" onsubmit="createTask(event)">
                <div class="form-group">
                    <label for="create_title">Название *</label>
                    <input type="text" id="create_title" name="title" required>
                </div>
                <div class="form-group">
                    <label for="create_description">Описание</label>
                    <textarea id="create_description" name="description" rows="4"></textarea>
                </div>
                <?php if ($canViewAll): ?>
                    <div class="form-group">
                        <label for="create_assigned_to">Исполнитель</label>
                        <select id="create_assigned_to" name="assigned_to">
                            <option value="">Не назначен</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['full_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="create_priority">Приоритет</label>
                    <select id="create_priority" name="priority">
                        <?php foreach ($priorityNames as $priority => $name): ?>
                            <option value="<?php echo $priority; ?>" <?php echo $priority === 'medium' ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="create_due_date">Срок выполнения</label>
                    <input type="datetime-local" id="create_due_date" name="due_date">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Создать</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('createModal')">Отмена</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($auth->hasPermission('tasks.edit')): ?>
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal('editModal')">&times;</span>
            <h3>Редактировать задачу</h3>
            <form id="editTaskForm" onsubmit="updateTask(event)">
                <input type="hidden" id="edit_task_id" name="id">
                <div class="form-group">
                    <label for="edit_title">Название *</label>
                    <input type="text" id="edit_title" name="title" required>
                </div>
                <div class="form-group">
                    <label for="edit_description">Описание</label>
                    <textarea id="edit_description" name="description" rows="4"></textarea>
                </div>
                <?php if ($canViewAll): ?>
                    <div class="form-group">
                        <label for="edit_assigned_to">Исполнитель</label>
                        <select id="edit_assigned_to" name="assigned_to">
                            <option value="">Не назначен</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['full_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="edit_status">Статус</label>
                    <select id="edit_status" name="status">
                        <?php foreach ($statusNames as $status => $name): ?>
                            <option value="<?php echo $status; ?>"><?php echo htmlspecialchars($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_priority">Приоритет</label>
                    <select id="edit_priority" name="priority">
                        <?php foreach ($priorityNames as $priority => $name): ?>
                            <option value="<?php echo $priority; ?>"><?php echo htmlspecialchars($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_due_date">Срок выполнения</label>
                    <input type="datetime-local" id="edit_due_date" name="due_date">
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
    <script src="assets/js/tasks.js"></script>
</body>
</html>

