<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class WorkSchedule {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function setDay($userId, $date, $expectedHours, $isWorkingDay = true) {
        $this->logger->info("Setting work schedule day", [
            'user_id' => $userId,
            'date' => $date,
            'expected_hours' => $expectedHours,
            'is_working_day' => $isWorkingDay
        ]);
        
        $sql = "INSERT INTO work_schedule (user_id, date, expected_hours, is_working_day)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                expected_hours = VALUES(expected_hours),
                is_working_day = VALUES(is_working_day),
                updated_at = CURRENT_TIMESTAMP";
        
        $this->db->execute($sql, [$userId, $date, $expectedHours, $isWorkingDay ? 1 : 0]);
        
        $this->logger->info("Work schedule day set successfully", [
            'user_id' => $userId,
            'date' => $date
        ]);
        
        return true;
    }
    
    public function getDay($userId, $date) {
        $sql = "SELECT * FROM work_schedule WHERE user_id = ? AND date = ?";
        $result = $this->db->fetchOne($sql, [$userId, $date]);
        
        if ($result) {
            $this->logger->debug("Work schedule day retrieved", [
                'user_id' => $userId,
                'date' => $date
            ]);
        }
        
        return $result;
    }
    
    public function getByDateRange($userId, $startDate, $endDate) {
        $sql = "SELECT * FROM work_schedule 
                WHERE user_id = ? AND date >= ? AND date <= ?
                ORDER BY date ASC";
        
        $this->logger->debug("Fetching work schedule", [
            'user_id' => $userId,
            'start_date' => $startDate,
            'end_date' => $endDate
        ]);
        
        $result = $this->db->fetchAll($sql, [$userId, $startDate, $endDate]);
        
        $scheduleMap = [];
        foreach ($result as $row) {
            $scheduleMap[$row['date']] = $row;
        }
        
        return $scheduleMap;
    }
    
    public function getExpectedHoursForDay($userId, $date, $defaultHours = 8.00) {
        $schedule = $this->getDay($userId, $date);
        
        if ($schedule) {
            return [
                'expected_hours' => (float)$schedule['expected_hours'],
                'is_working_day' => (bool)$schedule['is_working_day']
            ];
        }
        
        $dayOfWeek = date('w', strtotime($date));
        $isWeekend = in_array($dayOfWeek, [0, 6]);
        
        return [
            'expected_hours' => $isWeekend ? 0 : $defaultHours,
            'is_working_day' => !$isWeekend
        ];
    }
    
    public function deleteDay($userId, $date) {
        $this->logger->info("Deleting work schedule day", [
            'user_id' => $userId,
            'date' => $date
        ]);
        
        $sql = "DELETE FROM work_schedule WHERE user_id = ? AND date = ?";
        $this->db->execute($sql, [$userId, $date]);
        
        $this->logger->info("Work schedule day deleted", [
            'user_id' => $userId,
            'date' => $date
        ]);
        
        return true;
    }
    
    public function bulkSet($userId, $scheduleData) {
        $this->logger->info("Bulk setting work schedule", [
            'user_id' => $userId,
            'days_count' => count($scheduleData)
        ]);
        
        $this->db->beginTransaction();
        
        try {
            foreach ($scheduleData as $day) {
                $this->setDay(
                    $userId,
                    $day['date'],
                    $day['expected_hours'],
                    $day['is_working_day'] ?? true
                );
            }
            
            $this->db->commit();
            $this->logger->info("Bulk work schedule set successfully", [
                'user_id' => $userId
            ]);
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            $this->logger->error("Failed to bulk set work schedule", [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
}

