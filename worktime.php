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
$workSession = new WorkSession($db, $logger);
$workSchedule = new WorkSchedule($db, $logger);

$canViewAll = $auth->hasPermission('worktime.view_all');
if (!$canViewAll) {
    $auth->requirePermission('worktime.view');
}

$error = '';
$success = '';

$tab = $_GET['tab'] ?? 'timesheet';
$viewMode = $_GET['mode'] ?? 'table';
$selectedUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : ($canViewAll ? null : $currentUser['id']);

$periodType = $_GET['period'] ?? 'week';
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

$viewUserId = $selectedUserId ?? $currentUser['id'];
$viewUser = $user->getById($viewUserId);
$defaultHoursPerDay = $viewUser['expected_hours_per_day'] ?? 8.00;

$activitiesByDate = [];
$activitiesByTaskAndDate = [];
$totalTime = 0;
$users = [];

function formatTimeHours($seconds) {
    $seconds = max(0, (int)$seconds);
    $hours = round($seconds / 3600, 2);
    return number_format($hours, 2, '.', '');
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

function getWeekDays($startDate, $endDate) {
    $days = [];
    $current = strtotime($startDate);
    $end = strtotime($endDate);
    
    while ($current <= $end) {
        $days[] = [
            'date' => date('Y-m-d', $current),
            'day_name' => date('D', $current),
            'day_number' => date('d', $current),
            'month' => date('m', $current),
            'is_weekend' => in_array(date('w', $current), [0, 6])
        ];
        $current = strtotime('+1 day', $current);
    }
    
    return $days;
}

try {
    if ($canViewAll) {
        $users = $user->getAll();
    }
    
    $allTasks = [];
    if ($auth->hasPermission('activities.create')) {
        // Получаем задачи для пользователя с активными статусами
        $allTasks = $task->getAll([
            'assigned_to' => $viewUserId,
            'status' => ['pending', 'in_progress']
        ], 1000, 0);
    }
    
    if ($startDate && $endDate) {
        $activitiesByDate = $activity->getGroupedByDate($viewUserId, $startDate, $endDate);
        $activitiesByTaskAndDate = $activity->getGroupedByTaskAndDate($viewUserId, $startDate, $endDate);
        $totalTime = $activity->getTotalTimeByUser($viewUserId, $startDate . ' 00:00:00', $endDate . ' 23:59:59');
    }
    
    $weekDays = getWeekDays($startDate, $endDate);
    
    $activitiesMap = [];
    foreach ($activitiesByDate as $dayData) {
        $activitiesMap[$dayData['date']] = $dayData;
    }
    
    $activitiesByTaskMap = [];
    foreach ($activitiesByTaskAndDate as $taskData) {
        if (!isset($activitiesByTaskMap[$taskData['date']])) {
            $activitiesByTaskMap[$taskData['date']] = [];
        }
        $activitiesByTaskMap[$taskData['date']][] = $taskData;
    }
    
    $logger->debug("Worktime timesheet loaded", [
        'user_id' => $currentUser['id'],
        'view_user_id' => $viewUserId,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'period_type' => $periodType,
        'view_mode' => $viewMode
    ]);
} catch (Exception $e) {
    $error = 'Ошибка при загрузке данных: ' . $e->getMessage();
    $logger->error("Failed to load worktime timesheet", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    if (!isset($allTasks)) {
        $allTasks = [];
    }
    if (!isset($activitiesByDate)) {
        $activitiesByDate = [];
    }
    if (!isset($activitiesByTaskAndDate)) {
        $activitiesByTaskAndDate = [];
    }
    if (!isset($totalTime)) {
        $totalTime = 0;
    }
    if (!isset($weekDays)) {
        $weekDays = [];
    }
    if (!isset($activitiesMap)) {
        $activitiesMap = [];
    }
    if (!isset($activitiesByTaskMap)) {
        $activitiesByTaskMap = [];
    }
}

$workingDays = 0;
$expectedHoursTotal = 0;
foreach ($weekDays as $day) {
    $daySchedule = $workSchedule->getExpectedHoursForDay($viewUserId, $day['date'], $defaultHoursPerDay);
    if ($daySchedule['is_working_day']) {
        $workingDays++;
        $expectedHoursTotal += $daySchedule['expected_hours'];
    }
}
$actualHours = round($totalTime / 3600, 2);
$difference = $actualHours - $expectedHoursTotal;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Табель учета рабочего времени - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/worktime.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h2>Рабочее время</h2>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="tabs">
                <a href="?tab=timesheet<?php echo $canViewAll && $selectedUserId ? '&user_id=' . $selectedUserId : ''; ?>" class="tab <?php echo ($tab === 'timesheet') ? 'active' : ''; ?>">Списания</a>
                <a href="?tab=sessions<?php echo $canViewAll && $selectedUserId ? '&user_id=' . $selectedUserId : ''; ?>" class="tab <?php echo ($tab === 'sessions') ? 'active' : ''; ?>">Рабочие сессии</a>
            </div>

            <?php if ($tab === 'sessions'): ?>
                <?php
                $sessionsUserId = $selectedUserId ?? $currentUser['id'];
                $sessionsUser = $user->getById($sessionsUserId);
                $workSessionsList = [];
                try {
                    $workSessionsList = $workSession->getByUserId($sessionsUserId, 100);
                    $workSessionsList = is_array($workSessionsList) ? $workSessionsList : [];
                } catch (Exception $e) {
                    $logger->error("Failed to load work sessions", ['error' => $e->getMessage()]);
                }
                ?>
                <div class="sessions-section">
                    <?php if ($canViewAll): ?>
                        <div class="filters-section">
                            <form method="GET" class="filters-form">
                                <input type="hidden" name="tab" value="sessions">
                                <div class="filter-group">
                                    <label for="sessions_user_id">Сотрудник:</label>
                                    <select name="user_id" id="sessions_user_id" onchange="this.form.submit()">
                                        <?php foreach ($users as $u): ?>
                                            <option value="<?php echo $u['id']; ?>" <?php echo ($selectedUserId == $u['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($u['full_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>
                    
                    <div class="sessions-list">
                        <?php if (empty($workSessionsList)): ?>
                            <p class="empty-state">Нет рабочих сессий</p>
                        <?php else: ?>
                            <?php
                            $activeSessionId = null;
                            try {
                                $activeSession = $workSession->getActiveByUserId($sessionsUserId);
                                $activeSessionId = $activeSession ? $activeSession['id'] : null;
                            } catch (Exception $e) {
                                $logger->error("Failed to get active session", ['error' => $e->getMessage()]);
                            }
                            foreach ($workSessionsList as $ws):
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
                                            
                                            echo formatTimeHoursMinutes($totalTime);
                                        }
                                        ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
            <div class="filters-section">
                <form method="GET" class="filters-form" id="timesheetForm" data-user-id="<?php echo $viewUserId; ?>">
                    <input type="hidden" name="tab" value="timesheet">
                    <?php if ($canViewAll): ?>
                        <div class="filter-group">
                            <label for="user_id">Сотрудник:</label>
                            <select name="user_id" id="user_id">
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
                        <label for="period">Отчетный период:</label>
                        <select name="period" id="period" onchange="updatePeriodFields()">
                            <option value="week" <?php echo ($periodType === 'week') ? 'selected' : ''; ?>>Текущая неделя</option>
                            <option value="last_week" <?php echo ($periodType === 'last_week') ? 'selected' : ''; ?>>Прошлая неделя</option>
                            <option value="month" <?php echo ($periodType === 'month') ? 'selected' : ''; ?>>Текущий месяц</option>
                            <option value="last_month" <?php echo ($periodType === 'last_month') ? 'selected' : ''; ?>>Прошлый месяц</option>
                            <option value="custom" <?php echo ($periodType === 'custom') ? 'selected' : ''; ?>>Произвольный период</option>
                        </select>
                    </div>
                    
                    <div class="filter-group" id="customPeriodGroup" style="display: <?php echo ($periodType === 'custom') ? 'block' : 'none'; ?>;">
                        <label for="start_date">С даты:</label>
                        <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($customStartDate); ?>">
                    </div>
                    
                    <div class="filter-group" id="customPeriodGroup2" style="display: <?php echo ($periodType === 'custom') ? 'block' : 'none'; ?>;">
                        <label for="end_date">По дату:</label>
                        <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($customEndDate); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="mode">Формат:</label>
                        <select name="mode" id="mode">
                            <option value="table" <?php echo ($viewMode === 'table') ? 'selected' : ''; ?>>Табель</option>
                            <option value="calendar" <?php echo ($viewMode === 'calendar') ? 'selected' : ''; ?>>Календарь</option>
                        </select>
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Применить</button>
                        <a href="worktime.php" class="btn btn-secondary">Сбросить</a>
                        <?php if ($startDate && $endDate): ?>
                            <a href="export_timesheet.php?user_id=<?php echo $viewUserId; ?>&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>" class="btn btn-primary" style="padding: 10px 10px; font-size: 16px; min-width: 38px;" title="Выгрузить в Excel">📊</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if ($viewUser): ?>
                <div class="timesheet-summary">
                    <div class="summary-card">
                        <h3>Сводка</h3>
                        <div class="summary-grid">
                            <div class="summary-item">
                                <span class="summary-label">Сотрудник:</span>
                                <span class="summary-value"><?php echo htmlspecialchars($viewUser['full_name']); ?></span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Период:</span>
                                <span class="summary-value"><?php echo date('d.m.Y', strtotime($startDate)); ?> - <?php echo date('d.m.Y', strtotime($endDate)); ?></span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Ожидаемые часы в день:</span>
                                <span class="summary-value"><?php echo number_format($expectedHoursPerDay, 2); ?> ч</span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Рабочих дней:</span>
                                <span class="summary-value"><?php echo $workingDays; ?></span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Ожидаемые часы за период:</span>
                                <span class="summary-value"><?php echo number_format($expectedHoursTotal, 2); ?> ч</span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Фактически отработано:</span>
                                <span class="summary-value"><?php echo number_format($actualHours, 2); ?> ч</span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Отклонение:</span>
                                <span class="summary-value <?php echo ($difference >= 0) ? 'positive' : 'negative'; ?>">
                                    <?php echo ($difference >= 0) ? '+' : ''; ?><?php echo number_format($difference, 2); ?> ч
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($viewMode === 'calendar'): ?>
                <div class="tempo-calendar-view">
                    <div class="tempo-calendar-header">
                        <div class="tempo-week-info">
                            <span class="tempo-week-total"><?php echo number_format($actualHours, 1); ?> ч / <?php echo number_format($expectedHoursTotal, 1); ?> ч</span>
                        </div>
                    </div>
                    <div class="tempo-calendar-grid">
                        <?php foreach ($weekDays as $day): ?>
                            <?php 
                            $dayData = $activitiesMap[$day['date']] ?? null;
                            $dayTotal = $dayData ? (int)$dayData['total_seconds'] : 0;
                            $dayHours = formatTimeHours($dayTotal);
                            $dayHoursFormatted = formatTimeHoursMinutes($dayTotal);
                            $daySchedule = $workSchedule->getExpectedHoursForDay($viewUserId, $day['date'], $defaultHoursPerDay);
                            $isWeekend = !$daySchedule['is_working_day'];
                            $dayTasks = $activitiesByTaskMap[$day['date']] ?? [];
                            $expectedDay = $daySchedule['expected_hours'];
                            $dayHoursShort = floor($dayTotal / 3600) . 'h';
                            $expectedDayShort = floor($expectedDay * 3600 / 3600) . 'h';
                            ?>
                            <div class="tempo-day-column <?php echo !$daySchedule['is_working_day'] ? 'weekend' : ''; ?>">
                                <div class="tempo-day-header">
                                    <div class="tempo-day-title">
                                        <?php 
                                        $dayNames = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
                                        $dayName = $dayNames[date('N', strtotime($day['date'])) - 1];
                                        echo $dayName . ' ' . $day['day_number'] . '.' . $day['month'];
                                        ?>
                                    </div>
                                    <div class="tempo-day-hours"><?php echo $dayHoursShort; ?> of <?php echo $expectedDayShort; ?></div>
                                </div>
                                <div class="tempo-day-content">
                                    <?php if ($auth->hasPermission('activities.create') && !$isWeekend): ?>
                                        <button class="tempo-add-worklog-btn" onclick="openAddWorklogModal('<?php echo $day['date']; ?>')" title="Добавить списание">
                                            <span class="tempo-add-icon">+</span> Добавить списание
                                        </button>
                                    <?php endif; ?>
                                    <?php if (!empty($dayTasks)): ?>
                                        <div class="tempo-section">
                                            <div class="tempo-section-title">WORKLOGS</div>
                                            <?php foreach ($dayTasks as $task): ?>
                                                <?php 
                                                $taskHours = formatTimeHoursMinutes($task['total_seconds']);
                                                $taskHoursShort = floor($task['total_seconds'] / 3600) . 'h';
                                                $taskMinutes = floor(($task['total_seconds'] % 3600) / 60);
                                                if ($taskMinutes > 0) {
                                                    $taskHoursShort .= ' ' . $taskMinutes . 'm';
                                                }
                                                $taskStatus = $task['task_status'] ?? 'pending';
                                                $statusIcons = [
                                                    'pending' => '⏳',
                                                    'in_progress' => '🔄',
                                                    'completed' => '✅',
                                                    'cancelled' => '❌'
                                                ];
                                                $statusIcon = $statusIcons[$taskStatus] ?? '⏳';
                                                ?>
                                                <div class="tempo-worklog-item">
                                                    <div class="tempo-worklog-icon"><?php echo $statusIcon; ?></div>
                                                    <div class="tempo-worklog-content">
                                                        <div class="tempo-worklog-text"><?php echo htmlspecialchars($task['task_title'] ?? 'Удалена'); ?></div>
                                                        <div class="tempo-worklog-key"><?php echo 'TASK-' . $task['task_id']; ?></div>
                                                    </div>
                                                    <div class="tempo-worklog-time"><?php echo $taskHoursShort; ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="tempo-empty-day">Нет списаний</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="tempo-timesheet-view">
                    <div class="tempo-timesheet-header">
                        <div class="tempo-timesheet-total">Total Hours <?php echo number_format($actualHours, 1); ?>h / <?php echo number_format($expectedHoursTotal, 1); ?>h</div>
                        <?php if ($auth->hasPermission('activities.create')): ?>
                            <button type="button" class="btn btn-primary" onclick="openAddWorklogModal()">+ Добавить списание</button>
                        <?php endif; ?>
                    </div>
                    <div class="tempo-timesheet-table-wrapper">
                        <table class="tempo-timesheet-table">
                            <thead>
                                <tr>
                                    <th class="tempo-col-issue">Issue</th>
                                    <th class="tempo-col-key">Key</th>
                                    <th class="tempo-col-total">Σ</th>
                                    <?php foreach ($weekDays as $day): ?>
                                        <?php 
                                        $daySchedule = $workSchedule->getExpectedHoursForDay($viewUserId, $day['date'], $defaultHoursPerDay);
                                        $isWeekendDay = !$daySchedule['is_working_day'];
                                        ?>
                                        <th class="tempo-col-day <?php echo $isWeekendDay ? 'weekend' : ''; ?>">
                                            <?php echo $day['day_number']; ?> <?php 
                                            $dayNames = ['ПН', 'ВТ', 'СР', 'ЧТ', 'ПТ', 'СБ', 'ВС'];
                                            echo $dayNames[date('N', strtotime($day['date'])) - 1];
                                            ?>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $timesheetTasks = [];
                                foreach ($activitiesByTaskAndDate as $taskData) {
                                    $taskId = $taskData['task_id'];
                                    if (!isset($timesheetTasks[$taskId])) {
                                        $timesheetTasks[$taskId] = [
                                            'task_id' => $taskId,
                                            'task_title' => $taskData['task_title'],
                                            'task_status' => $taskData['task_status'],
                                            'total_seconds' => 0,
                                            'days' => []
                                        ];
                                    }
                                    $timesheetTasks[$taskId]['total_seconds'] += $taskData['total_seconds'];
                                    $timesheetTasks[$taskId]['days'][$taskData['date']] = $taskData['total_seconds'];
                                }
                                ?>
                                <?php foreach ($timesheetTasks as $taskItem): ?>
                                    <tr>
                                        <td class="tempo-col-issue">
                                            <div class="tempo-issue-name"><?php echo htmlspecialchars($taskItem['task_title'] ?? 'Удалена'); ?></div>
                                        </td>
                                        <td class="tempo-col-key">TASK-<?php echo $taskItem['task_id']; ?></td>
                                        <td class="tempo-col-total"><?php echo formatTimeHoursMinutes($taskItem['total_seconds']); ?></td>
                                        <?php foreach ($weekDays as $day): ?>
                                            <?php 
                                            $daySchedule = $workSchedule->getExpectedHoursForDay($viewUserId, $day['date'], $defaultHoursPerDay);
                                            $isWeekendDay = !$daySchedule['is_working_day'];
                                            ?>
                                            <td class="tempo-col-day <?php echo $isWeekendDay ? 'weekend' : ''; ?>">
                                                <?php 
                                                $daySeconds = $taskItem['days'][$day['date']] ?? 0;
                                                if ($daySeconds > 0) {
                                                    $hours = floor($daySeconds / 3600);
                                                    $minutes = floor(($daySeconds % 3600) / 60);
                                                    if ($hours > 0 && $minutes > 0) {
                                                        echo $hours . 'h ' . $minutes . 'm';
                                                    } elseif ($hours > 0) {
                                                        echo $hours . 'h';
                                                    } else {
                                                        echo $minutes . 'm';
                                                    }
                                                }
                                                ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($timesheetTasks)): ?>
                                    <tr>
                                        <td colspan="<?php echo 3 + count($weekDays); ?>" class="tempo-empty">Нет списаний за выбранный период</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr class="tempo-total-row">
                                    <td class="tempo-col-issue"><strong>Total</strong></td>
                                    <td class="tempo-col-key"></td>
                                    <td class="tempo-col-total"><strong><?php echo number_format($actualHours, 1); ?>h</strong></td>
                                    <?php foreach ($weekDays as $day): ?>
                                        <?php 
                                        $dayData = $activitiesMap[$day['date']] ?? null;
                                        $dayTotal = $dayData ? (int)$dayData['total_seconds'] : 0;
                                        $dayHours = floor($dayTotal / 3600);
                                        $dayMinutes = floor(($dayTotal % 3600) / 60);
                                        $daySchedule = $workSchedule->getExpectedHoursForDay($viewUserId, $day['date'], $defaultHoursPerDay);
                                        $isWeekendDay = !$daySchedule['is_working_day'];
                                        ?>
                                        <td class="tempo-col-day <?php echo $isWeekendDay ? 'weekend' : ''; ?>">
                                            <strong>
                                                <?php 
                                                if ($dayHours > 0 && $dayMinutes > 0) {
                                                    echo $dayHours . 'h ' . $dayMinutes . 'm';
                                                } elseif ($dayHours > 0) {
                                                    echo $dayHours . 'h';
                                                } elseif ($dayMinutes > 0) {
                                                    echo $dayMinutes . 'm';
                                                }
                                                ?>
                                            </strong>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <div id="dayDetailsModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeDayDetails()">&times;</span>
            <h3>Детали за день</h3>
            <div id="dayDetailsContent"></div>
        </div>
    </div>

    <?php if ($auth->hasPermission('activities.create')): ?>
    <div id="addWorklogModal" class="modal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeAddWorklogModal()">&times;</span>
            <h3>Добавить списание времени</h3>
            <form id="addWorklogForm" onsubmit="addWorklog(event)">
                <input type="hidden" id="worklog_date" name="date" value="">
                <input type="hidden" id="worklog_user_id" name="user_id" value="<?php echo $viewUserId; ?>">
                
                <div class="form-group">
                    <label for="worklog_task_id">Задача *</label>
                    <select id="worklog_task_id" name="task_id" required>
                        <option value="">Выберите задачу</option>
                        <?php foreach ($allTasks as $t): ?>
                            <option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="worklog_activity_type">Тип активности *</label>
                    <select id="worklog_activity_type" name="activity_type" required>
                        <option value="development">Разработка</option>
                        <option value="testing">Тестирование</option>
                        <option value="meeting">Встреча</option>
                        <option value="documentation">Документация</option>
                        <option value="code_review">Code Review</option>
                        <option value="debugging">Отладка</option>
                        <option value="research">Исследование</option>
                        <option value="other">Другое</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="worklog_time">Время *</label>
                    <div class="time-input-group">
                        <input type="number" id="worklog_hours" name="hours" min="0" max="24" value="0" required>
                        <span>ч</span>
                        <input type="number" id="worklog_minutes" name="minutes" min="0" max="59" value="0" required>
                        <span>мин</span>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="worklog_description">Описание</label>
                    <textarea id="worklog_description" name="description" rows="3"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Добавить</button>
                    <button type="button" class="btn btn-secondary" onclick="closeAddWorklogModal()">Отмена</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/worktime.js"></script>
</body>
</html>
