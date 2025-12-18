<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$auth->requirePermission('worktime.manage_schedule');

$currentUser = $auth->getCurrentUser();
$user = new User($db, $logger);
$workSchedule = new WorkSchedule($db, $logger);
$group = new Group($db, $logger);

$error = '';
$success = '';

$selectedUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
$selectedGroupId = isset($_GET['group_id']) ? (int)$_GET['group_id'] : null;
$selectedMonth = $_GET['month'] ?? date('Y-m');

$users = [];
$groups = [];
try {
    $users = $user->getAll();
    if ($auth->hasPermission('groups.view')) {
        $groups = $group->getAll($currentUser['id']);
    }
} catch (Exception $e) {
    $logger->error("Failed to load users/groups", ['error' => $e->getMessage()]);
}

$viewUser = null;
$viewGroup = null;
if ($selectedGroupId) {
    $viewGroup = $group->getById($selectedGroupId);
    if ($viewGroup && !empty($viewGroup['users'])) {
        $selectedUserId = $viewGroup['users'][0]['id'];
    }
}
if ($selectedUserId) {
    $viewUser = $user->getById($selectedUserId);
}

$startDate = date('Y-m-01', strtotime($selectedMonth));
$endDate = date('Y-m-t', strtotime($selectedMonth));

$scheduleData = [];
if ($selectedUserId) {
    try {
        $scheduleData = $workSchedule->getByDateRange($selectedUserId, $startDate, $endDate);
    } catch (Exception $e) {
        $logger->error("Failed to load schedule", ['error' => $e->getMessage()]);
    }
}

$defaultHours = 8.00;
if ($viewUser) {
    $defaultHours = $viewUser['expected_hours_per_day'] ?? 8.00;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_schedule' && ($selectedUserId || $selectedGroupId)) {
        $days = $_POST['days'] ?? [];
        $postGroupId = isset($_POST['group_id']) ? (int)$_POST['group_id'] : null;
        
        try {
            $scheduleToSave = [];
            foreach ($days as $date => $dayData) {
                if (isset($dayData['expected_hours']) && isset($dayData['is_working_day'])) {
                    $expectedHours = (float)$dayData['expected_hours'];
                    $isWorkingDay = isset($dayData['is_working_day']) && $dayData['is_working_day'] === '1';
                    
                    if ($expectedHours < 0 || $expectedHours > 24) {
                        continue;
                    }
                    
                    $scheduleToSave[] = [
                        'date' => $date,
                        'expected_hours' => $expectedHours,
                        'is_working_day' => $isWorkingDay
                    ];
                }
            }
            
            if (!empty($scheduleToSave)) {
                $targetGroupId = $postGroupId ?? $selectedGroupId;
                
                if ($targetGroupId) {
                    $groupUsers = $group->getGroupUsers($targetGroupId);
                    $appliedCount = 0;
                    foreach ($groupUsers as $groupUser) {
                        $workSchedule->bulkSet($groupUser['id'], $scheduleToSave);
                        $appliedCount++;
                    }
                    $success = "Расписание успешно применено к {$appliedCount} сотрудникам группы";
                    if ($selectedUserId) {
                        $scheduleData = $workSchedule->getByDateRange($selectedUserId, $startDate, $endDate);
                    }
                } else {
                    $workSchedule->bulkSet($selectedUserId, $scheduleToSave);
                    $success = 'Расписание успешно сохранено';
                    $scheduleData = $workSchedule->getByDateRange($selectedUserId, $startDate, $endDate);
                }
            } else {
                $error = 'Нет данных для сохранения';
            }
        } catch (Exception $e) {
            $logger->error("Failed to save schedule", ['error' => $e->getMessage()]);
            $error = 'Ошибка при сохранении расписания';
        }
    } elseif ($action === 'clear_day' && $selectedUserId) {
        $date = $_POST['date'] ?? '';
        if ($date) {
            try {
                $workSchedule->deleteDay($selectedUserId, $date);
                $success = 'День удален из расписания';
                $scheduleData = $workSchedule->getByDateRange($selectedUserId, $startDate, $endDate);
            } catch (Exception $e) {
                $logger->error("Failed to clear day", ['error' => $e->getMessage()]);
                $error = 'Ошибка при удалении дня';
            }
        }
    }
}

$daysInMonth = [];
$current = strtotime($startDate);
$end = strtotime($endDate);

while ($current <= $end) {
    $date = date('Y-m-d', $current);
    $dayOfWeek = date('w', $current);
    $isWeekend = in_array($dayOfWeek, [0, 6]);
    
    $scheduleDay = $scheduleData[$date] ?? null;
    
    $daysInMonth[] = [
        'date' => $date,
        'day_number' => date('d', $current),
        'day_name' => date('D', $current),
        'is_weekend' => $isWeekend,
        'schedule' => $scheduleDay,
        'expected_hours' => $scheduleDay ? (float)$scheduleDay['expected_hours'] : ($isWeekend ? 0 : $defaultHours),
        'is_working_day' => $scheduleDay ? (bool)$scheduleDay['is_working_day'] : !$isWeekend
    ];
    
    $current = strtotime('+1 day', $current);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление расписанием - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/schedule.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h2>Управление расписанием</h2>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="schedule-filters">
                <form method="GET" class="filters-form" id="scheduleFiltersForm">
                    <?php if ($auth->hasPermission('groups.view') && !empty($groups)): ?>
                        <div class="filter-group">
                            <label for="group_id">Группа</label>
                            <select name="group_id" id="group_id" onchange="updateUserSelect(); this.form.submit();">
                                <option value="">Выберите группу</option>
                                <?php foreach ($groups as $g): ?>
                                    <option value="<?php echo $g['id']; ?>" <?php echo ($selectedGroupId == $g['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($g['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    
                    <div class="filter-group">
                        <label for="user_id">Сотрудник<?php echo ($selectedGroupId) ? '' : ' *'; ?></label>
                        <select name="user_id" id="user_id" <?php echo ($selectedGroupId) ? '' : 'required'; ?> onchange="this.form.submit()">
                            <option value="">Выберите сотрудника</option>
                            <?php if ($selectedGroupId && $viewGroup && !empty($viewGroup['users'])): ?>
                                <?php foreach ($viewGroup['users'] as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo ($selectedUserId == $u['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo ($selectedUserId == $u['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="month">Месяц</label>
                        <input type="month" name="month" id="month" value="<?php echo htmlspecialchars($selectedMonth); ?>" onchange="this.form.submit()">
                    </div>
                    
                    <?php if ($selectedGroupId): ?>
                        <input type="hidden" name="group_id" value="<?php echo $selectedGroupId; ?>">
                    <?php endif; ?>
                </form>
            </div>

            <?php if (($selectedUserId && $viewUser) || ($selectedGroupId && $viewGroup)): ?>
                <div class="schedule-info">
                    <?php if ($selectedGroupId && $viewGroup): ?>
                        <h3>Расписание для группы: <?php echo htmlspecialchars($viewGroup['name']); ?></h3>
                        <p>Месяц: <?php echo date('F Y', strtotime($selectedMonth)); ?></p>
                        <p class="info-text">Расписание будет применено ко всем сотрудникам группы</p>
                        <?php if ($selectedUserId && $viewUser): ?>
                            <p class="info-text">Просмотр для: <?php echo htmlspecialchars($viewUser['full_name']); ?> (по умолчанию: <?php echo number_format($defaultHours, 2); ?> часов в рабочий день)</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <h3>Расписание для: <?php echo htmlspecialchars($viewUser['full_name']); ?></h3>
                        <p>Месяц: <?php echo date('F Y', strtotime($selectedMonth)); ?></p>
                        <p class="info-text">По умолчанию: <?php echo number_format($defaultHours, 2); ?> часов в рабочий день</p>
                    <?php endif; ?>
                </div>

                <form method="POST" id="scheduleForm">
                    <input type="hidden" name="action" value="save_schedule">
                    <?php if ($selectedGroupId): ?>
                        <input type="hidden" name="group_id" value="<?php echo $selectedGroupId; ?>">
                    <?php endif; ?>
                    
                    <div class="schedule-table-wrapper">
                        <table class="schedule-table">
                            <thead>
                                <tr>
                                    <th>Дата</th>
                                    <th>День недели</th>
                                    <th>Тип дня</th>
                                    <th>Ожидаемые часы</th>
                                    <th>Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($daysInMonth as $day): ?>
                                    <tr class="<?php echo $day['is_weekend'] && !$day['schedule'] ? 'weekend-row' : ''; ?>">
                                        <td><?php echo $day['day_number'] . '.' . date('m.Y', strtotime($day['date'])); ?></td>
                                        <td>
                                            <?php 
                                            $dayNames = ['Вс', 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб'];
                                            echo $dayNames[date('w', strtotime($day['date']))];
                                            ?>
                                        </td>
                                        <td>
                                            <select name="days[<?php echo $day['date']; ?>][is_working_day]" class="day-type-select">
                                                <option value="1" <?php echo $day['is_working_day'] ? 'selected' : ''; ?>>Рабочий</option>
                                                <option value="0" <?php echo !$day['is_working_day'] ? 'selected' : ''; ?>>Выходной</option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" 
                                                   name="days[<?php echo $day['date']; ?>][expected_hours]" 
                                                   value="<?php echo number_format($day['expected_hours'], 2, '.', ''); ?>" 
                                                   min="0" 
                                                   max="24" 
                                                   step="0.25" 
                                                   class="hours-input"
                                                   <?php echo !$day['is_working_day'] ? 'disabled' : ''; ?>>
                                        </td>
                                        <td>
                                            <?php if ($day['schedule']): ?>
                                                <button type="button" 
                                                        class="btn btn-sm btn-secondary" 
                                                        onclick="clearDay('<?php echo $day['date']; ?>')">
                                                    Сбросить
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Сохранить расписание</button>
                        <a href="schedule.php" class="btn btn-secondary">Отмена</a>
                    </div>
                </form>
            <?php else: ?>
                <div class="empty-state">
                    <p>Выберите сотрудника для управления расписанием</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <form method="POST" id="clearDayForm" style="display: none;">
        <input type="hidden" name="action" value="clear_day">
        <input type="hidden" name="date" id="clearDayDate">
    </form>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/schedule.js"></script>
</body>
</html>

