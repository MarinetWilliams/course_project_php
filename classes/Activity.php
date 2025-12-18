<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class Activity {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($taskId, $userId, $activityType, $timeSpent, $description = null, $date = null) {
        $this->logger->info("Creating activity (time log)", [
            'task_id' => $taskId,
            'user_id' => $userId,
            'activity_type' => $activityType,
            'time_spent' => $timeSpent,
            'date' => $date
        ]);
        
        if ($date) {
            $sql = "INSERT INTO activities (task_id, user_id, activity_type, time_spent, description, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $this->db->execute($sql, [$taskId, $userId, $activityType, $timeSpent, $description, $date . ' ' . date('H:i:s')]);
        } else {
            $sql = "INSERT INTO activities (task_id, user_id, activity_type, time_spent, description) 
                    VALUES (?, ?, ?, ?, ?)";
            $this->db->execute($sql, [$taskId, $userId, $activityType, $timeSpent, $description]);
        }
        
        $activityId = $this->db->lastInsertId();
        $this->logger->info("Activity created", ['activity_id' => $activityId]);
        
        return $activityId;
    }
    
    public function getById($id) {
        try {
            $sql = "SELECT a.*, 
                    t.title as task_title,
                    u.full_name as user_name,
                    u.email as user_email
                    FROM activities a 
                    LEFT JOIN tasks t ON a.task_id = t.id
                    LEFT JOIN users u ON a.user_id = u.id
                    WHERE a.id = ?";
            $this->logger->debug("Fetching activity by id", ['id' => $id]);
            $result = $this->db->fetchOne($sql, [$id]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activity by id", [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByTaskId($taskId) {
        try {
            $sql = "SELECT a.*, 
                    u.full_name as user_name,
                    u.email as user_email
                    FROM activities a 
                    LEFT JOIN users u ON a.user_id = u.id
                    WHERE a.task_id = ? 
                    ORDER BY a.created_at DESC";
            $this->logger->debug("Fetching activities for task", ['task_id' => $taskId]);
            $result = $this->db->fetchAll($sql, [$taskId]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities for task", [
                'task_id' => $taskId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByUserId($userId, $limit = 100, $offset = 0) {
        try {
            $sql = "SELECT a.*, 
                    t.title as task_title,
                    t.id as task_id
                    FROM activities a 
                    LEFT JOIN tasks t ON a.task_id = t.id
                    WHERE a.user_id = ? 
                    ORDER BY a.created_at DESC 
                    LIMIT ? OFFSET ?";
            $this->logger->debug("Fetching activities for user", ['user_id' => $userId, 'limit' => $limit, 'offset' => $offset]);
            $result = $this->db->fetchAll($sql, [$userId, $limit, $offset]);
            $this->logger->debug("Activities fetched", ['user_id' => $userId, 'count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities for user", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByType($activityType, $taskId = null, $limit = 100) {
        try {
            $sql = "SELECT a.*, 
                    t.title as task_title,
                    u.full_name as user_name
                    FROM activities a 
                    LEFT JOIN tasks t ON a.task_id = t.id
                    LEFT JOIN users u ON a.user_id = u.id
                    WHERE a.activity_type = ?";
            $params = [$activityType];
            
            if ($taskId) {
                $sql .= " AND a.task_id = ?";
                $params[] = $taskId;
            }
            
            $sql .= " ORDER BY a.created_at DESC LIMIT ?";
            $params[] = $limit;
            
            $this->logger->debug("Fetching activities by type", ['activity_type' => $activityType, 'task_id' => $taskId]);
            return $this->db->fetchAll($sql, $params);
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities by type", [
                'activity_type' => $activityType,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByDateRange($startDate, $endDate, $userId = null, $taskId = null) {
        try {
            $sql = "SELECT a.*, 
                    t.title as task_title,
                    u.full_name as user_name
                    FROM activities a 
                    LEFT JOIN tasks t ON a.task_id = t.id
                    LEFT JOIN users u ON a.user_id = u.id
                    WHERE a.created_at BETWEEN ? AND ?";
            $params = [$startDate, $endDate];
            
            if ($userId) {
                $sql .= " AND a.user_id = ?";
                $params[] = $userId;
            }
            
            if ($taskId) {
                $sql .= " AND a.task_id = ?";
                $params[] = $taskId;
            }
            
            $sql .= " ORDER BY a.created_at DESC";
            
            $this->logger->debug("Fetching activities by date range", [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $userId,
                'task_id' => $taskId
            ]);
            $result = $this->db->fetchAll($sql, $params);
            $this->logger->debug("Activities by date range fetched", ['count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities by date range", [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $userId,
                'task_id' => $taskId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getAll($filters = [], $limit = 100, $offset = 0) {
        try {
            $sql = "SELECT a.*, 
                    t.title as task_title,
                    t.id as task_id,
                    u.full_name as user_name,
                    u.email as user_email
                    FROM activities a 
                    LEFT JOIN tasks t ON a.task_id = t.id
                    LEFT JOIN users u ON a.user_id = u.id
                    WHERE 1=1";
            $params = [];
            
            if (isset($filters['user_id'])) {
                $sql .= " AND a.user_id = ?";
                $params[] = $filters['user_id'];
            }
            
            if (isset($filters['task_id'])) {
                $sql .= " AND a.task_id = ?";
                $params[] = $filters['task_id'];
            }
            
            if (isset($filters['activity_type']) && $filters['activity_type'] !== '') {
                $sql .= " AND a.activity_type = ?";
                $params[] = $filters['activity_type'];
            }
            
            if (isset($filters['start_date']) && $filters['start_date'] !== '') {
                $sql .= " AND a.created_at >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (isset($filters['end_date']) && $filters['end_date'] !== '') {
                $sql .= " AND a.created_at <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (isset($filters['search']) && $filters['search'] !== '') {
                $sql .= " AND (t.title LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR a.description LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $sql .= " ORDER BY a.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            
            $this->logger->debug("Fetching all activities", ['filters' => $filters, 'limit' => $limit, 'offset' => $offset]);
            $result = $this->db->fetchAll($sql, $params);
            $this->logger->debug("Activities fetched", ['count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities", [
                'filters' => $filters,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getCount($filters = []) {
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM activities a 
                    LEFT JOIN tasks t ON a.task_id = t.id
                    LEFT JOIN users u ON a.user_id = u.id
                    WHERE 1=1";
            $params = [];
            
            if (isset($filters['user_id'])) {
                $sql .= " AND a.user_id = ?";
                $params[] = $filters['user_id'];
            }
            
            if (isset($filters['task_id'])) {
                $sql .= " AND a.task_id = ?";
                $params[] = $filters['task_id'];
            }
            
            if (isset($filters['activity_type']) && $filters['activity_type'] !== '') {
                $sql .= " AND a.activity_type = ?";
                $params[] = $filters['activity_type'];
            }
            
            if (isset($filters['start_date']) && $filters['start_date'] !== '') {
                $sql .= " AND a.created_at >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (isset($filters['end_date']) && $filters['end_date'] !== '') {
                $sql .= " AND a.created_at <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (isset($filters['search']) && $filters['search'] !== '') {
                $sql .= " AND (t.title LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR a.description LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $this->logger->debug("Counting activities", ['filters' => $filters]);
            $result = $this->db->fetchOne($sql, $params);
            return (int)($result['total'] ?? 0);
        } catch (Exception $e) {
            $this->logger->error("Failed to count activities", [
                'filters' => $filters,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getTotalTimeByTask($taskId) {
        try {
            $sql = "SELECT SUM(time_spent) as total_seconds FROM activities WHERE task_id = ?";
            $result = $this->db->fetchOne($sql, [$taskId]);
            return (int)($result['total_seconds'] ?? 0);
        } catch (Exception $e) {
            $this->logger->error("Failed to get total time by task", [
                'task_id' => $taskId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getTotalTimeByUser($userId, $startDate = null, $endDate = null) {
        try {
            $sql = "SELECT SUM(time_spent) as total_seconds FROM activities WHERE user_id = ?";
            $params = [$userId];
            
            if ($startDate) {
                $sql .= " AND created_at >= ?";
                $params[] = $startDate;
            }
            
            if ($endDate) {
                $sql .= " AND created_at <= ?";
                $params[] = $endDate;
            }
            
            $result = $this->db->fetchOne($sql, $params);
            return (int)($result['total_seconds'] ?? 0);
        } catch (Exception $e) {
            $this->logger->error("Failed to get total time by user", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function update($id, $data) {
        try {
            $allowedFields = ['activity_type', 'time_spent', 'description'];
            $updates = [];
            $params = [];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updates[] = "$field = ?";
                    $params[] = $data[$field];
                }
            }
            
            if (empty($updates)) {
                return false;
            }
            
            $params[] = $id;
            $sql = "UPDATE activities SET " . implode(', ', $updates) . " WHERE id = ?";
            
            $this->logger->info("Updating activity", ['id' => $id, 'fields' => array_keys($data)]);
            $this->db->execute($sql, $params);
            $this->logger->info("Activity updated", ['id' => $id]);
            return true;
        } catch (Exception $e) {
            $this->logger->error("Failed to update activity", [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function delete($id) {
        try {
            $sql = "DELETE FROM activities WHERE id = ?";
            $this->logger->info("Deleting activity", ['id' => $id]);
            $this->db->execute($sql, [$id]);
            $this->logger->info("Activity deleted", ['id' => $id]);
            return true;
        } catch (Exception $e) {
            $this->logger->error("Failed to delete activity", [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getGroupedByDate($userId, $startDate, $endDate) {
        try {
            $sql = "SELECT 
                    DATE(a.created_at) as date,
                    SUM(a.time_spent) as total_seconds,
                    COUNT(*) as activities_count,
                    GROUP_CONCAT(
                        CONCAT(
                            t.title, ' (', 
                            CASE a.activity_type
                                WHEN 'development' THEN 'Разработка'
                                WHEN 'testing' THEN 'Тестирование'
                                WHEN 'meeting' THEN 'Встреча'
                                WHEN 'documentation' THEN 'Документация'
                                WHEN 'code_review' THEN 'Code Review'
                                WHEN 'debugging' THEN 'Отладка'
                                WHEN 'research' THEN 'Исследование'
                                ELSE 'Другое'
                            END, 
                            ' - ', 
                            SEC_TO_TIME(a.time_spent),
                            IF(a.description IS NOT NULL, CONCAT(' - ', a.description), '')
                        ) SEPARATOR '; '
                    ) as activities_list
                    FROM activities a
                    LEFT JOIN tasks t ON a.task_id = t.id
                    WHERE a.user_id = ? 
                    AND DATE(a.created_at) BETWEEN ? AND ?
                    GROUP BY DATE(a.created_at)
                    ORDER BY date ASC";
            
            $this->logger->debug("Fetching activities grouped by date", [
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate
            ]);
            
            $result = $this->db->fetchAll($sql, [$userId, $startDate, $endDate]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities grouped by date", [
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getDetailedByDate($userId, $date) {
        try {
            $sql = "SELECT a.*, 
                    t.title as task_title,
                    t.id as task_id
                    FROM activities a
                    LEFT JOIN tasks t ON a.task_id = t.id
                    WHERE a.user_id = ? 
                    AND DATE(a.created_at) = ?
                    ORDER BY a.created_at ASC";
            
            $this->logger->debug("Fetching detailed activities for date", [
                'user_id' => $userId,
                'date' => $date
            ]);
            
            $result = $this->db->fetchAll($sql, [$userId, $date]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch detailed activities for date", [
                'user_id' => $userId,
                'date' => $date,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getGroupedByTaskAndDate($userId, $startDate, $endDate) {
        try {
            $sql = "SELECT 
                    DATE(a.created_at) as date,
                    a.task_id,
                    t.title as task_title,
                    t.status as task_status,
                    SUM(a.time_spent) as total_seconds,
                    COUNT(*) as activities_count,
                    GROUP_CONCAT(
                        DISTINCT CASE a.activity_type
                            WHEN 'development' THEN 'Разработка'
                            WHEN 'testing' THEN 'Тестирование'
                            WHEN 'meeting' THEN 'Встреча'
                            WHEN 'documentation' THEN 'Документация'
                            WHEN 'code_review' THEN 'Code Review'
                            WHEN 'debugging' THEN 'Отладка'
                            WHEN 'research' THEN 'Исследование'
                            ELSE 'Другое'
                        END SEPARATOR ', '
                    ) as activity_types
                    FROM activities a
                    LEFT JOIN tasks t ON a.task_id = t.id
                    WHERE a.user_id = ? 
                    AND DATE(a.created_at) BETWEEN ? AND ?
                    GROUP BY DATE(a.created_at), a.task_id
                    ORDER BY date ASC, total_seconds DESC";
            
            $this->logger->debug("Fetching activities grouped by task and date", [
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate
            ]);
            
            $result = $this->db->fetchAll($sql, [$userId, $startDate, $endDate]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch activities grouped by task and date", [
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
}
