<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentUser = $auth->getCurrentUser();
$activity = new Activity($db, $logger);
$user = new User($db, $logger);
$workSchedule = new WorkSchedule($db, $logger);

$canViewAll = $auth->hasPermission('worktime.view_all');
if (!$canViewAll) {
    $auth->requirePermission('worktime.view');
}

$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : ($canViewAll ? null : $currentUser['id']);
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';

if (!$userId || !$startDate || !$endDate) {
    header('Location: worktime.php');
    exit;
}

$viewUser = $user->getById($userId);
if (!$viewUser) {
    header('Location: worktime.php');
    exit;
}

if (!$canViewAll && $userId != $currentUser['id']) {
    header('Location: worktime.php');
    exit;
}

try {
    $activitiesByDate = $activity->getGroupedByDate($userId, $startDate, $endDate);
    $totalTime = $activity->getTotalTimeByUser($userId, $startDate . ' 00:00:00', $endDate . ' 23:59:59');
    
    $detailedActivities = $activity->getByDateRange($startDate . ' 00:00:00', $endDate . ' 23:59:59', $userId);
    
    $defaultHoursPerDay = $viewUser['expected_hours_per_day'] ?? 8.00;
    
    function getWeekDays($startDate, $endDate) {
        $days = [];
        $current = strtotime($startDate);
        $end = strtotime($endDate);
        
        while ($current <= $end) {
            $days[] = [
                'date' => date('Y-m-d', $current),
                'day_name' => date('l', $current),
                'day_number' => date('d', $current),
                'month' => date('m', $current),
                'is_weekend' => in_array(date('w', $current), [0, 6])
            ];
            $current = strtotime('+1 day', $current);
        }
        
        return $days;
    }
    
    $weekDays = getWeekDays($startDate, $endDate);
    $activitiesMap = [];
    foreach ($activitiesByDate as $dayData) {
        $activitiesMap[$dayData['date']] = $dayData;
    }
    
    $workingDays = 0;
    $expectedHoursTotal = 0;
    foreach ($weekDays as $day) {
        $daySchedule = $workSchedule->getExpectedHoursForDay($userId, $day['date'], $defaultHoursPerDay);
        if ($daySchedule['is_working_day']) {
            $workingDays++;
            $expectedHoursTotal += $daySchedule['expected_hours'];
        }
    }
    $actualHours = round($totalTime / 3600, 2);
    
    $filename = 'timesheet_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $viewUser['full_name']) . '_' . $startDate . '_' . $endDate . '.xls';
    
    $logger->info("Timesheet exported to Excel", [
        'user_id' => $userId,
        'start_date' => $startDate,
        'end_date' => $endDate
    ]);
    
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";
    echo '<DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">' . "\n";
    echo '<Title>Табель учета рабочего времени</Title>' . "\n";
    echo '</DocumentProperties>' . "\n";
    echo '<Styles>' . "\n";
    echo '<Style ss:ID="Header">' . "\n";
    echo '<Font ss:Bold="1"/>' . "\n";
    echo '<Interior ss:Color="#CCCCCC" ss:Pattern="Solid"/>' . "\n";
    echo '</Style>' . "\n";
    echo '<Style ss:ID="Total">' . "\n";
    echo '<Font ss:Bold="1"/>' . "\n";
    echo '</Style>' . "\n";
    echo '</Styles>' . "\n";
    echo '<Worksheet ss:Name="Табель">' . "\n";
    echo '<Table>' . "\n";
    
    echo '<Row>' . "\n";
    echo '<Cell ss:StyleID="Header"><Data ss:Type="String">Табель учета рабочего времени</Data></Cell>' . "\n";
    echo '</Row>' . "\n";
    
    echo '<Row>' . "\n";
    echo '<Cell><Data ss:Type="String">Сотрудник:</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">' . htmlspecialchars($viewUser['full_name'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n";
    echo '</Row>' . "\n";
    
    echo '<Row>' . "\n";
    echo '<Cell><Data ss:Type="String">Период:</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">' . date('d.m.Y', strtotime($startDate)) . ' - ' . date('d.m.Y', strtotime($endDate)) . '</Data></Cell>' . "\n";
    echo '</Row>' . "\n";
    
    echo '<Row></Row>' . "\n";
    
    echo '<Row ss:StyleID="Header">' . "\n";
    echo '<Cell><Data ss:Type="String">Дата</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">День недели</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Ожидаемо (ч)</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Отработано (ч)</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Отклонение (ч)</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Количество списаний</Data></Cell>' . "\n";
    echo '</Row>' . "\n";
    
    foreach ($weekDays as $day) {
        $dayData = $activitiesMap[$day['date']] ?? null;
        $dayTotal = $dayData ? (int)$dayData['total_seconds'] : 0;
        $dayHours = round($dayTotal / 3600, 2);
        $daySchedule = $workSchedule->getExpectedHoursForDay($userId, $day['date'], $defaultHoursPerDay);
        $expectedDay = $daySchedule['expected_hours'];
        $differenceDay = $dayHours - $expectedDay;
        
        echo '<Row>' . "\n";
        echo '<Cell><Data ss:Type="String">' . date('d.m.Y', strtotime($day['date'])) . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="String">' . htmlspecialchars($day['day_name'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="Number">' . number_format($expectedDay, 2, '.', '') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="Number">' . number_format($dayHours, 2, '.', '') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="Number">' . number_format($differenceDay, 2, '.', '') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="Number">' . ($dayData ? $dayData['activities_count'] : 0) . '</Data></Cell>' . "\n";
        echo '</Row>' . "\n";
    }
    
    echo '<Row></Row>' . "\n";
    echo '<Row ss:StyleID="Total">' . "\n";
    echo '<Cell><Data ss:Type="String">Итого:</Data></Cell>' . "\n";
    echo '<Cell></Cell>' . "\n";
    echo '<Cell><Data ss:Type="Number">' . number_format($expectedHoursTotal, 2, '.', '') . '</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="Number">' . number_format($actualHours, 2, '.', '') . '</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="Number">' . number_format($actualHours - $expectedHoursTotal, 2, '.', '') . '</Data></Cell>' . "\n";
    echo '<Cell></Cell>' . "\n";
    echo '</Row>' . "\n";
    
    echo '</Table>' . "\n";
    echo '</Worksheet>' . "\n";
    
    echo '<Worksheet ss:Name="Детализация">' . "\n";
    echo '<Table>' . "\n";
    
    echo '<Row ss:StyleID="Header">' . "\n";
    echo '<Cell><Data ss:Type="String">Дата</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Задача</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Тип списания</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Часы</Data></Cell>' . "\n";
    echo '<Cell><Data ss:Type="String">Описание</Data></Cell>' . "\n";
    echo '</Row>' . "\n";
    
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
    
    foreach ($detailedActivities as $act) {
        $hours = round($act['time_spent'] / 3600, 2);
        $activityTypeName = $activityTypeNames[$act['activity_type']] ?? $act['activity_type'];
        
        echo '<Row>' . "\n";
        echo '<Cell><Data ss:Type="String">' . date('d.m.Y H:i', strtotime($act['created_at'])) . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="String">' . htmlspecialchars($act['task_title'] ?? 'Удалена', ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="String">' . htmlspecialchars($activityTypeName, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="Number">' . number_format($hours, 2, '.', '') . '</Data></Cell>' . "\n";
        echo '<Cell><Data ss:Type="String">' . htmlspecialchars($act['description'] ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n";
        echo '</Row>' . "\n";
    }
    
    echo '</Table>' . "\n";
    echo '</Worksheet>' . "\n";
    echo '</Workbook>' . "\n";
    
} catch (Exception $e) {
    $logger->error("Failed to export timesheet", [
        'user_id' => $userId,
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);
    
    if (!headers_sent()) {
        header('Location: worktime.php?error=' . urlencode('Ошибка при выгрузке: ' . $e->getMessage()));
    } else {
        echo 'Ошибка при выгрузке: ' . htmlspecialchars($e->getMessage());
    }
    exit;
}
