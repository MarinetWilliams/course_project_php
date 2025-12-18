<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$auth->requirePermission('reports.view');

$currentUser = $auth->getCurrentUser();
$user = new User($db, $logger);
$activity = new Activity($db, $logger);
$task = new Task($db, $logger);
$workSession = new WorkSession($db, $logger);

$canViewAll = $auth->hasPermission('reports.view');
$selectedUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : ($canViewAll ? null : $currentUser['id']);
$periodType = $_GET['period'] ?? 'month';
$customStartDate = $_GET['start_date'] ?? '';
$customEndDate = $_GET['end_date'] ?? '';

$startDate = '';
$endDate = '';

if ($periodType === 'custom' && $customStartDate && $customEndDate) {
    $startDate = $customStartDate;
    $endDate = $customEndDate;
} elseif ($periodType === 'week') {
    $monday = strtotime('monday this week');
    $sunday = strtotime('sunday this week');
    $startDate = date('Y-m-d', $monday);
    $endDate = date('Y-m-d', $sunday);
} elseif ($periodType === 'month') {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-t');
} elseif ($periodType === 'last_week') {
    $monday = strtotime('monday last week');
    $sunday = strtotime('sunday last week');
    $startDate = date('Y-m-d', $monday);
    $endDate = date('Y-m-d', $sunday);
} elseif ($periodType === 'last_month') {
    $startDate = date('Y-m-01', strtotime('first day of last month'));
    $endDate = date('Y-m-t', strtotime('last day of last month'));
}

$users = [];
$viewUser = null;
$statistics = [];
$userStatistics = [];

try {
    if ($canViewAll) {
        $users = $user->getAll();
    }
    
    if ($selectedUserId) {
        $viewUser = $user->getById($selectedUserId);
        if (!$viewUser) {
            $selectedUserId = null;
        }
    }
    
    if ($startDate && $endDate) {
        if ($canViewAll && !$selectedUserId) {
            $statistics = getOverallStatistics($db, $logger, $startDate, $endDate);
        } elseif ($selectedUserId) {
            $userStatistics = getUserStatistics($db, $logger, $selectedUserId, $startDate, $endDate);
        }
    }
} catch (Exception $e) {
    $logger->error("Failed to load reports", ['error' => $e->getMessage()]);
}

function getOverallStatistics($db, $logger, $startDate, $endDate) {
    $activity = new Activity($db, $logger);
    $task = new Task($db, $logger);
    $workSession = new WorkSession($db, $logger);
    $user = new User($db, $logger);
    
    $stats = [
        'total_users' => 0,
        'active_users' => 0,
        'total_activities' => 0,
        'total_time' => 0,
        'total_tasks' => 0,
        'completed_tasks' => 0,
        'total_work_sessions' => 0,
        'users_stats' => []
    ];
    
    try {
        $allUsers = $user->getAll();
        $stats['total_users'] = count($allUsers);
        
        foreach ($allUsers as $u) {
            $userStats = getUserStatistics($db, $logger, $u['id'], $startDate, $endDate);
            if ($userStats['total_activities'] > 0 || $userStats['total_work_sessions'] > 0) {
                $stats['active_users']++;
            }
            $stats['total_activities'] += $userStats['total_activities'];
            $stats['total_time'] += $userStats['total_time'];
            $stats['total_tasks'] += $userStats['total_tasks'];
            $stats['completed_tasks'] += $userStats['completed_tasks'];
            $stats['total_work_sessions'] += $userStats['total_work_sessions'];
            
            $userStats['user'] = $u;
            $stats['users_stats'][] = $userStats;
        }
    } catch (Exception $e) {
        $logger->error("Failed to calculate overall statistics", ['error' => $e->getMessage()]);
    }
    
    return $stats;
}

function getUserStatistics($db, $logger, $userId, $startDate, $endDate) {
    $activity = new Activity($db, $logger);
    $task = new Task($db, $logger);
    $workSession = new WorkSession($db, $logger);
    
    $stats = [
        'total_activities' => 0,
        'total_time' => 0,
        'total_tasks' => 0,
        'completed_tasks' => 0,
        'in_progress_tasks' => 0,
        'pending_tasks' => 0,
        'total_work_sessions' => 0,
        'total_work_time' => 0,
        'activities_by_type' => [],
        'tasks_by_status' => [],
        'daily_stats' => []
    ];
    
    try {
        $activities = $activity->getByDateRange($startDate . ' 00:00:00', $endDate . ' 23:59:59', $userId);
        $stats['total_activities'] = count($activities);
        
        $totalTime = 0;
        foreach ($activities as $act) {
            $totalTime += (int)$act['time_spent'];
            $type = $act['activity_type'];
            if (!isset($stats['activities_by_type'][$type])) {
                $stats['activities_by_type'][$type] = ['count' => 0, 'time' => 0];
            }
            $stats['activities_by_type'][$type]['count']++;
            $stats['activities_by_type'][$type]['time'] += (int)$act['time_spent'];
        }
        $stats['total_time'] = $totalTime;
        
        $taskFilters = ['assigned_to' => $userId];
        if ($startDate) {
            $taskFilters['start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate) {
            $taskFilters['end_date'] = $endDate . ' 23:59:59';
        }
        $tasks = $task->getAll($taskFilters, 1000, 0);
        $stats['total_tasks'] = count($tasks);
        
        foreach ($tasks as $t) {
            $status = $t['status'];
            if (!isset($stats['tasks_by_status'][$status])) {
                $stats['tasks_by_status'][$status] = 0;
            }
            $stats['tasks_by_status'][$status]++;
            
            if ($status === 'completed') {
                $stats['completed_tasks']++;
            } elseif ($status === 'in_progress') {
                $stats['in_progress_tasks']++;
            } elseif ($status === 'pending') {
                $stats['pending_tasks']++;
            }
        }
        
        $sessions = $workSession->getAll(['user_id' => $userId, 'start_date' => $startDate . ' 00:00:00', 'end_date' => $endDate . ' 23:59:59'], 1000, 0);
        $stats['total_work_sessions'] = count($sessions);
        
        $totalWorkTime = 0;
        foreach ($sessions as $session) {
            $totalWorkTime += (int)($session['total_time'] ?? 0);
        }
        $stats['total_work_time'] = $totalWorkTime;
        
        $dailyStats = $workSession->getDailyStats($userId, $startDate, $endDate);
        $stats['daily_stats'] = $dailyStats;
    } catch (Exception $e) {
        $logger->error("Failed to calculate user statistics", ['user_id' => $userId, 'error' => $e->getMessage()]);
    }
    
    return $stats;
}

function formatTime($seconds) {
    $hours = round($seconds / 3600, 2);
    return number_format($hours, 2, '.', '') . ' ч';
}

$activityTypeNames = [
    'development' => 'Разработка',
    'testing' => 'Тестирование',
    'meeting' => 'Встреча',
    'documentation' => 'Документация',
    'code_review' => 'Code Review',
    'debugging' => 'Отладка',
    'research' => 'Исследование',
    'other' => 'Другое'
];

$taskStatusNames = [
    'pending' => 'Ожидает',
    'in_progress' => 'В работе',
    'completed' => 'Завершена',
    'cancelled' => 'Отменена'
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Отчеты - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/reports.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="reports-main">
        <div class="container">
            <div class="page-header">
                <h2>Отчеты и статистика</h2>
            </div>

            <div class="reports-filters">
                <form method="GET" class="filters-form">
                    <?php if ($canViewAll): ?>
                        <div class="filter-group">
                            <label for="user_id">Сотрудник:</label>
                            <select name="user_id" id="user_id" onchange="this.form.submit()">
                                <option value="">Все сотрудники</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo ($selectedUserId == $u['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    
                    <div class="filter-group">
                        <label for="period">Период:</label>
                        <select name="period" id="period" onchange="updatePeriodFields()">
                            <option value="week" <?php echo ($periodType === 'week') ? 'selected' : ''; ?>>Текущая неделя</option>
                            <option value="last_week" <?php echo ($periodType === 'last_week') ? 'selected' : ''; ?>>Прошлая неделя</option>
                            <option value="month" <?php echo ($periodType === 'month') ? 'selected' : ''; ?>>Текущий месяц</option>
                            <option value="last_month" <?php echo ($periodType === 'last_month') ? 'selected' : ''; ?>>Прошлый месяц</option>
                            <option value="custom" <?php echo ($periodType === 'custom') ? 'selected' : ''; ?>>Произвольный период</option>
                        </select>
                    </div>
                    
                    <div class="filter-group" id="customPeriodGroup" style="display: <?php echo ($periodType === 'custom') ? 'block' : 'none'; ?>;">
                        <label for="start_date">С:</label>
                        <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($customStartDate); ?>">
                    </div>
                    
                    <div class="filter-group" id="customPeriodGroup2" style="display: <?php echo ($periodType === 'custom') ? 'block' : 'none'; ?>;">
                        <label for="end_date">По:</label>
                        <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($customEndDate); ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <a href="reports.php" class="btn btn-secondary">Сбросить</a>
                    </div>
                </form>
            </div>

            <?php if ($startDate && $endDate): ?>
                <?php if ($canViewAll && !$selectedUserId): ?>
                    <div class="reports-section">
                        <h3>Общая статистика</h3>
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon">👥</div>
                                <div class="stat-content">
                                    <h3><?php echo $statistics['total_users']; ?></h3>
                                    <p>Всего сотрудников</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">✅</div>
                                <div class="stat-content">
                                    <h3><?php echo $statistics['active_users']; ?></h3>
                                    <p>Активных сотрудников</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">📝</div>
                                <div class="stat-content">
                                    <h3><?php echo $statistics['total_activities']; ?></h3>
                                    <p>Всего списаний</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">⏱️</div>
                                <div class="stat-content">
                                    <h3><?php echo formatTime($statistics['total_time']); ?></h3>
                                    <p>Отработано времени</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">📋</div>
                                <div class="stat-content">
                                    <h3><?php echo $statistics['total_tasks']; ?></h3>
                                    <p>Всего задач</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">✓</div>
                                <div class="stat-content">
                                    <h3><?php echo $statistics['completed_tasks']; ?></h3>
                                    <p>Завершено задач</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="reports-section">
                        <h3>Статистика по сотрудникам</h3>
                        <div class="users-stats-table">
                            <table class="stats-table">
                                <thead>
                                    <tr>
                                        <th>Сотрудник</th>
                                        <th>Списания</th>
                                        <th>Отработано</th>
                                        <th>Задачи</th>
                                        <th>Завершено</th>
                                        <th>Сессии</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($statistics['users_stats'] as $userStat): ?>
                                        <tr>
                                            <td>
                                                <a href="reports.php?user_id=<?php echo $userStat['user']['id']; ?>&period=<?php echo $periodType; ?><?php echo ($periodType === 'custom') ? '&start_date=' . $startDate . '&end_date=' . $endDate : ''; ?>">
                                                    <?php echo htmlspecialchars($userStat['user']['full_name']); ?>
                                                </a>
                                            </td>
                                            <td><?php echo $userStat['total_activities']; ?></td>
                                            <td><?php echo formatTime($userStat['total_time']); ?></td>
                                            <td><?php echo $userStat['total_tasks']; ?></td>
                                            <td><?php echo $userStat['completed_tasks']; ?></td>
                                            <td><?php echo $userStat['total_work_sessions']; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php elseif ($selectedUserId && $viewUser): ?>
                    <div class="reports-section">
                        <h3>Статистика: <?php echo htmlspecialchars($viewUser['full_name']); ?></h3>
                        <p class="period-info">Период: <?php echo date('d.m.Y', strtotime($startDate)); ?> - <?php echo date('d.m.Y', strtotime($endDate)); ?></p>
                        
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon">📝</div>
                                <div class="stat-content">
                                    <h3><?php echo $userStatistics['total_activities']; ?></h3>
                                    <p>Всего списаний</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">⏱️</div>
                                <div class="stat-content">
                                    <h3><?php echo formatTime($userStatistics['total_time']); ?></h3>
                                    <p>Отработано времени</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">📋</div>
                                <div class="stat-content">
                                    <h3><?php echo $userStatistics['total_tasks']; ?></h3>
                                    <p>Всего задач</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">✓</div>
                                <div class="stat-content">
                                    <h3><?php echo $userStatistics['completed_tasks']; ?></h3>
                                    <p>Завершено задач</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">🔄</div>
                                <div class="stat-content">
                                    <h3><?php echo $userStatistics['in_progress_tasks']; ?></h3>
                                    <p>В работе</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">⏸️</div>
                                <div class="stat-content">
                                    <h3><?php echo $userStatistics['pending_tasks']; ?></h3>
                                    <p>Ожидает</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">🖥️</div>
                                <div class="stat-content">
                                    <h3><?php echo $userStatistics['total_work_sessions']; ?></h3>
                                    <p>Рабочих сессий</p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">⏰</div>
                                <div class="stat-content">
                                    <h3><?php echo formatTime($userStatistics['total_work_time']); ?></h3>
                                    <p>Время в системе</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="reports-section">
                        <h3>Списания по типам</h3>
                        <?php if (!empty($userStatistics['activities_by_type'])): ?>
                            <div class="charts-grid">
                                <div class="chart-wrapper">
                                    <canvas id="activitiesByTypeChart"></canvas>
                                </div>
                                <div class="chart-wrapper">
                                    <canvas id="activitiesByTypeBarChart"></canvas>
                                </div>
                            </div>
                            <div class="chart-container">
                                <table class="stats-table">
                                    <thead>
                                        <tr>
                                            <th>Тип списания</th>
                                            <th>Количество</th>
                                            <th>Время (ч)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($userStatistics['activities_by_type'] as $type => $data): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($activityTypeNames[$type] ?? $type); ?></td>
                                                <td><?php echo $data['count']; ?></td>
                                                <td><?php echo formatTime($data['time']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <p>Нет данных о списаниях за выбранный период</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="reports-section">
                        <h3>Задачи по статусам</h3>
                        <?php if (!empty($userStatistics['tasks_by_status'])): ?>
                            <div class="charts-grid">
                                <div class="chart-wrapper">
                                    <canvas id="tasksByStatusChart"></canvas>
                                </div>
                            </div>
                            <div class="chart-container">
                                <table class="stats-table">
                                    <thead>
                                        <tr>
                                            <th>Статус</th>
                                            <th>Количество</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($userStatistics['tasks_by_status'] as $status => $count): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($taskStatusNames[$status] ?? $status); ?></td>
                                                <td><?php echo $count; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <p>Нет данных о задачах за выбранный период</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="reports-section">
                        <h3>Активность по дням</h3>
                        <?php if (!empty($userStatistics['daily_stats'])): ?>
                            <div class="chart-wrapper">
                                <canvas id="dailyActivityChart"></canvas>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <p>Нет данных об активности по дням за выбранный период</p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <p>Выберите период для отображения статистики</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        window.activityTypeNames = <?php echo json_encode($activityTypeNames); ?>;
        window.taskStatusNames = <?php echo json_encode($taskStatusNames); ?>;
        window.userStatistics = <?php echo json_encode($userStatistics ?? []); ?>;
        console.log('Data loaded:', {
            activityTypeNames: window.activityTypeNames,
            taskStatusNames: window.taskStatusNames,
            userStatistics: window.userStatistics
        });
    </script>
    <script src="assets/js/reports.js"></script>
</body>
</html>

