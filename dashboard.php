<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentUser = $auth->getCurrentUser();

if (!$currentUser) {
    $logger->warning("Dashboard access denied: no current user");
    header('Location: login.php');
    exit;
}

$logger->info("Dashboard page accessed", ['user_id' => $currentUser['id']]);

try {
    $user = new User($db, $logger);
    $activity = new Activity($db, $logger);
    $workSession = new WorkSession($db, $logger);
    $task = new Task($db, $logger);
    $logger->debug("Dashboard classes initialized");
} catch (Exception $e) {
    $logger->critical("Failed to initialize dashboard classes", [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);
    die('Ошибка инициализации классов. Проверьте логи.');
}

$userStats = [
    'total_users' => 0,
    'active_sessions' => 0,
    'today_activities' => 0,
    'my_tasks' => 0,
    'pending_tasks' => 0,
    'completed_tasks' => 0,
    'total_work_time' => 0,
    'active_work_session' => null
];

$recentActivities = [];
$myTasks = [];
$workSessions = [];
$userRoles = [];
$userPermissions = [];
$permissionSlugs = [];

try {
    $logger->info("Loading dashboard data", ['user_id' => $currentUser['id']]);
    
    try {
        $userRoles = $auth->getUserRoles();
        $userPermissions = $auth->getUserPermissions();
        $permissionSlugs = array_column($userPermissions, 'slug');
        $logger->debug("User roles and permissions loaded", ['roles_count' => count($userRoles), 'permissions_count' => count($userPermissions)]);
    } catch (Exception $e) {
        $logger->error("Failed to load user roles/permissions", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    if ($auth->hasPermission('users.view')) {
        try {
            $allUsers = $user->getAll();
            $userStats['total_users'] = is_array($allUsers) ? count($allUsers) : 0;
            $logger->debug("Users count loaded", ['count' => $userStats['total_users']]);
        } catch (Exception $e) {
            $logger->error("Failed to load users count", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        }
    }
    
    $userStats['active_sessions'] = 1;
    
    try {
        $todayActivities = $activity->getByDateRange(date('Y-m-d 00:00:00'), date('Y-m-d 23:59:59'), $currentUser['id']);
        $userStats['today_activities'] = is_array($todayActivities) ? count($todayActivities) : 0;
        $logger->debug("Today activities loaded", ['count' => $userStats['today_activities']]);
    } catch (Exception $e) {
        $logger->error("Failed to load today activities", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    try {
        $userTasks = $task->getByUserId($currentUser['id']);
        $userStats['my_tasks'] = is_array($userTasks) ? count($userTasks) : 0;
        
        if (is_array($userTasks)) {
            $userStats['pending_tasks'] = count(array_filter($userTasks, function($t) { return $t['status'] === 'pending'; }));
            $userStats['completed_tasks'] = count(array_filter($userTasks, function($t) { return $t['status'] === 'completed'; }));
            $myTasks = array_slice($userTasks, 0, 5);
        }
        $logger->debug("User tasks loaded", ['total' => $userStats['my_tasks'], 'pending' => $userStats['pending_tasks'], 'completed' => $userStats['completed_tasks']]);
    } catch (Exception $e) {
        $logger->error("Failed to load user tasks", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    try {
        $userStats['active_work_session'] = $workSession->getActiveByUserId($currentUser['id']);
        $logger->debug("Active work session loaded", ['has_active' => !empty($userStats['active_work_session'])]);
    } catch (Exception $e) {
        $logger->error("Failed to load active work session", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    try {
        $totalWorkTime = $workSession->getTotalTimeByUserId($currentUser['id'], date('Y-m-01'), date('Y-m-t 23:59:59'));
        $userStats['total_work_time'] = $totalWorkTime;
        $logger->debug("Total work time loaded", ['seconds' => $totalWorkTime]);
    } catch (Exception $e) {
        $logger->error("Failed to load total work time", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    try {
        $recentActivitiesList = $activity->getByUserId($currentUser['id'], 10);
        $recentActivities = is_array($recentActivitiesList) ? array_slice($recentActivitiesList, 0, 5) : [];
        $logger->debug("Recent activities loaded", ['count' => count($recentActivities)]);
    } catch (Exception $e) {
        $logger->error("Failed to load recent activities", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    try {
        $workSessions = $workSession->getByUserId($currentUser['id'], 5);
        $workSessions = is_array($workSessions) ? $workSessions : [];
        $logger->debug("Work sessions loaded", [
            'count' => count($workSessions),
            'sessions' => array_map(function($ws) {
                return [
                    'id' => $ws['id'],
                    'start_time' => $ws['start_time'],
                    'end_time' => $ws['end_time'] ?? 'NULL',
                    'total_time' => $ws['total_time'] ?? 'NULL',
                    'is_active' => $ws['is_active'] ?? 0
                ];
            }, $workSessions)
        ]);
    } catch (Exception $e) {
        $logger->error("Failed to load work sessions", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    }
    
    $logger->info("Dashboard data loaded successfully", ['user_id' => $currentUser['id']]);
} catch (Exception $e) {
    $logger->critical("Dashboard fatal error", [
        'error' => $e->getMessage(), 
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
        'user_id' => $currentUser['id'] ?? null
    ]);
    $error = 'Произошла ошибка при загрузке данных. Попробуйте обновить страницу.';
}

function formatTime($seconds) {
    $seconds = max(0, (int)$seconds);
    if ($seconds < 60) return $seconds . ' сек';
    if ($seconds < 3600) return floor($seconds / 60) . ' мин';
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    return $hours . ' ч ' . $minutes . ' мин';
}

function formatTimeHours($seconds) {
    $seconds = max(0, (int)$seconds);
    $hours = round($seconds / 3600, 1);
    return $hours . ' ч';
}

function formatTimeHoursMinutes($seconds) {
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
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель управления - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="dashboard-main">
        <div class="container">
            <?php if (isset($error) && $error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <div class="dashboard-header">
                <h2>Панель управления</h2>
                <p class="welcome-text">Добро пожаловать, <?php echo htmlspecialchars($currentUser['full_name']); ?>!</p>
            </div>

            <div class="stats-grid">
                <?php if ($auth->hasPermission('users.view')): ?>
                <div class="stat-card">
                    <div class="stat-icon">👥</div>
                    <div class="stat-content">
                        <h3><?php echo $userStats['total_users']; ?></h3>
                        <p>Всего пользователей</p>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="stat-card">
                    <div class="stat-icon">🔐</div>
                    <div class="stat-content">
                        <h3><?php echo $userStats['active_sessions']; ?></h3>
                        <p>Активных сессий</p>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">📊</div>
                    <div class="stat-content">
                        <h3><?php echo $userStats['today_activities']; ?></h3>
                        <p>Активность сегодня</p>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">✅</div>
                    <div class="stat-content">
                        <h3><?php echo $userStats['my_tasks']; ?></h3>
                        <p>Всего задач</p>
                        <small><?php echo $userStats['pending_tasks']; ?> ожидают, <?php echo $userStats['completed_tasks']; ?> выполнено</small>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">⏱️</div>
                    <div class="stat-content">
                        <h3><?php echo formatTimeHours(max(0, $userStats['total_work_time'])); ?></h3>
                        <p>Рабочее время (месяц)</p>
                    </div>
                </div>

                <?php if ($userStats['active_work_session']): 
                    $activeSession = $userStats['active_work_session'];
                    $startTimeStr = $activeSession['start_time'];
                    if (is_string($startTimeStr)) {
                        $startTime = strtotime($startTimeStr);
                    } else {
                        $startTime = (int)$startTimeStr;
                    }
                    if ($startTime === false || $startTime < 0) {
                        $startTime = time();
                        $logger->warning("Invalid start_time in active session, using current time", ['start_time_str' => $startTimeStr]);
                    }
                    $currentTime = time();
                    $activeDuration = max(0, $currentTime - $startTime);
                    $logger->debug("Active session time calculation", [
                        'start_time_str' => $startTimeStr,
                        'start_time_timestamp' => $startTime,
                        'current_time' => $currentTime,
                        'duration_seconds' => $activeDuration,
                        'formatted' => formatTimeHoursMinutes($activeDuration)
                    ]);
                ?>
                <div class="stat-card stat-card-active" id="activeSessionCard">
                    <div class="stat-icon">🟢</div>
                    <div class="stat-content">
                        <h3 id="activeSessionDuration"><?php echo formatTimeHoursMinutes($activeDuration); ?></h3>
                        <p>Рабочая сессия</p>
                        <small>Начата: <span id="activeSessionStartTime"><?php echo date('H:i', $startTime); ?></span></small>
                    </div>
                </div>
                <script>
                    const activeSessionStartTime = <?php echo $startTime; ?>;
                </script>
                <?php endif; ?>
            </div>

            <div class="dashboard-grid">
                <div class="dashboard-card">
                    <h3>Последняя активность</h3>
                    <div class="activity-list">
                        <?php if (empty($recentActivities)): ?>
                            <p class="empty-state">Нет активности</p>
                        <?php else: ?>
                            <?php foreach ($recentActivities as $act): 
                                $activityTypes = [
                                    'development' => ['name' => 'Разработка', 'icon' => '💻'],
                                    'testing' => ['name' => 'Тестирование', 'icon' => '🧪'],
                                    'meeting' => ['name' => 'Встреча', 'icon' => '👥'],
                                    'documentation' => ['name' => 'Документация', 'icon' => '📄'],
                                    'code_review' => ['name' => 'Code Review', 'icon' => '👀'],
                                    'debugging' => ['name' => 'Отладка', 'icon' => '🐛'],
                                    'research' => ['name' => 'Исследование', 'icon' => '🔍'],
                                    'other' => ['name' => 'Другое', 'icon' => '📝']
                                ];
                                $typeInfo = $activityTypes[$act['activity_type']] ?? ['name' => $act['activity_type'], 'icon' => '📝'];
                                $timeSpent = formatTimeHoursMinutes($act['time_spent'] ?? 0);
                            ?>
                                <div class="activity-item">
                                    <div class="activity-info">
                                        <span class="activity-type-badge activity-<?php echo $act['activity_type']; ?>">
                                            <?php echo $typeInfo['icon']; ?>
                                        </span>
                                        <div class="activity-details">
                                            <span class="activity-type"><?php echo htmlspecialchars($typeInfo['name']); ?></span>
                                            <?php if (isset($act['task_title']) && $act['task_title']): ?>
                                                <small class="activity-task"><?php echo htmlspecialchars($act['task_title']); ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="activity-meta">
                                        <span class="activity-time"><?php echo $timeSpent; ?></span>
                                        <span class="activity-date"><?php echo date('d.m.Y H:i', strtotime($act['created_at'])); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <a href="activities.php" class="card-link">Все списания времени →</a>
                </div>

                <div class="dashboard-card">
                    <h3>Мои задачи</h3>
                    <div class="task-list">
                        <?php if (empty($myTasks)): ?>
                            <p class="empty-state">Нет задач</p>
                        <?php else: ?>
                            <?php foreach ($myTasks as $t): ?>
                                <div class="task-item">
                                    <div class="task-info">
                                        <span class="task-title"><?php echo htmlspecialchars($t['title']); ?></span>
                                        <?php if ($t['due_date']): ?>
                                            <small class="task-due">До: <?php echo date('d.m.Y', strtotime($t['due_date'])); ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <span class="task-status status-<?php echo $t['status']; ?>"><?php 
                                        $statusNames = [
                                            'pending' => 'Ожидает',
                                            'in_progress' => 'В работе',
                                            'completed' => 'Выполнено',
                                            'cancelled' => 'Отменено'
                                        ];
                                        echo $statusNames[$t['status']] ?? $t['status'];
                                    ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <a href="tasks.php" class="card-link">Все задачи →</a>
                </div>

                <div class="dashboard-card">
                    <h3>Рабочие сессии</h3>
                    <div class="session-list">
                        <?php if (empty($workSessions)): ?>
                            <p class="empty-state">Нет сессий</p>
                        <?php else: ?>
                            <?php 
                            $activeSessionId = $userStats['active_work_session'] ? $userStats['active_work_session']['id'] : null;
                            foreach ($workSessions as $ws): 
                                $isActive = ($ws['is_active'] == 1 || $ws['is_active'] === true) && $ws['id'] == $activeSessionId;
                                
                                $endTimeValue = $ws['end_time'] ?? null;
                                if ($endTimeValue === 'NULL' || $endTimeValue === null || $endTimeValue === '' || (is_string($endTimeValue) && strtoupper(trim($endTimeValue)) === 'NULL')) {
                                    $endTimeValue = null;
                                }
                                
                                $startTime = strtotime($ws['start_time']);
                                $totalTime = (int)($ws['total_time'] ?? 0);
                                
                                if ($isActive) {
                                    $endTimeDisplay = 'сейчас';
                                } else {
                                    if ($totalTime <= 0) {
                                        if ($endTimeValue && $endTimeValue != $ws['start_time']) {
                                            $endTime = strtotime($endTimeValue);
                                            if ($endTime !== false && $endTime > $startTime) {
                                                $calculatedTime = max(0, $endTime - $startTime);
                                                if ($calculatedTime > 0) {
                                                    $totalTime = $calculatedTime;
                                                }
                                            }
                                        }
                                    }
                                    
                                    if ($totalTime > 0) {
                                        $endTime = $startTime + $totalTime;
                                        $endTimeDisplay = date('H:i', $endTime);
                                    } elseif ($endTimeValue && $endTimeValue != $ws['start_time']) {
                                        $endTime = strtotime($endTimeValue);
                                        if ($endTime !== false) {
                                            $endTimeDisplay = date('H:i', $endTime);
                                        } else {
                                            $endTimeDisplay = date('H:i', $startTime);
                                        }
                                    } else {
                                        $endTimeDisplay = date('H:i', $startTime);
                                    }
                                    
                                    $logger->debug("End time calculation", [
                                        'session_id' => $ws['id'],
                                        'is_active' => $isActive,
                                        'start_time' => $ws['start_time'],
                                        'total_time_db' => $ws['total_time'] ?? 0,
                                        'calculated_total_time' => $totalTime,
                                        'end_time_display' => $endTimeDisplay
                                    ]);
                                }
                            ?>
                                <div class="session-item">
                                    <div class="session-info">
                                        <span class="session-date"><?php echo date('d.m.Y', strtotime($ws['start_time'])); ?></span>
                                        <span class="session-time">
                                            <?php echo date('H:i', strtotime($ws['start_time'])); ?> - <?php echo $endTimeDisplay; ?>
                                        </span>
                                    </div>
                                    <span class="session-duration" <?php if ($isActive): ?>data-session-start="<?php echo strtotime($ws['start_time']); ?>" data-session-active="true"<?php endif; ?>>
                                        <?php 
                                        if ($isActive) {
                                            $startTime = strtotime($ws['start_time']);
                                            $currentTime = time();
                                            $diff = max(0, $currentTime - $startTime);
                                            echo formatTimeHoursMinutes($diff);
                                        } else {
                                            $startTime = strtotime($ws['start_time']);
                                            $totalTime = (int)($ws['total_time'] ?? 0);
                                            
                                            $endTimeValue = isset($ws['end_time']) && $ws['end_time'] !== null && $ws['end_time'] !== '' && $ws['end_time'] !== 'NULL' && (is_string($ws['end_time']) ? strtoupper(trim($ws['end_time'])) !== 'NULL' : true) ? $ws['end_time'] : null;
                                            
                                            if ($totalTime <= 0) {
                                                if ($endTimeValue && $endTimeValue != $ws['start_time']) {
                                                    $endTime = strtotime($endTimeValue);
                                                    if ($endTime !== false && $endTime > $startTime) {
                                                        $calculatedTime = max(0, $endTime - $startTime);
                                                        if ($calculatedTime > 0) {
                                                            $totalTime = $calculatedTime;
                                                        }
                                                    }
                                                }
                                                
                                            }
                                            
                                            $logger->debug("Session duration calculation", [
                                                'session_id' => $ws['id'],
                                                'start_time' => $ws['start_time'],
                                                'end_time_raw' => $ws['end_time'] ?? 'NULL',
                                                'end_time_raw_type' => gettype($ws['end_time'] ?? null),
                                                'end_time_processed' => $endTimeValue === null ? 'NULL' : $endTimeValue,
                                                'end_time_processed_type' => gettype($endTimeValue),
                                                'total_time_db' => $ws['total_time'] ?? 'NULL',
                                                'calculated_total_time' => $totalTime,
                                                'is_active' => $ws['is_active'] ?? 0,
                                                'is_active_check' => $isActive,
                                                'start_timestamp' => $startTime,
                                                'current_timestamp' => time()
                                            ]);
                                            
                                            echo formatTimeHoursMinutes($totalTime);
                                        }
                                        ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <a href="worktime.php" class="card-link">Подробнее →</a>
                </div>
            </div>

            <div class="quick-actions">
                <h3>Быстрые действия</h3>
                <div class="actions-grid">
                    <a href="tasks.php?action=create" class="action-btn">
                        <span class="action-icon">➕</span>
                        <span>Создать задачу</span>
                    </a>
                    <a href="activities.php" class="action-btn">
                        <span class="action-icon">📈</span>
                        <span>Просмотр активности</span>
                    </a>
                    <a href="worktime.php" class="action-btn">
                        <span class="action-icon">⏱️</span>
                        <span>Рабочее время</span>
                    </a>
                    <a href="profile.php" class="action-btn">
                        <span class="action-icon">⚙️</span>
                        <span>Настройки</span>
                    </a>
                </div>
            </div>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/dashboard.js"></script>
</body>
</html>

