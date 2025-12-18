<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class WorkSession {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function start($userId, $tokenId = null) {
        $this->logger->info("Starting work session", ['user_id' => $userId, 'token_id' => $tokenId]);
        
        $sql = "INSERT INTO work_sessions (user_id, token_id) VALUES (?, ?)";
        $this->db->execute($sql, [$userId, $tokenId]);
        
        $workSessionId = $this->db->lastInsertId();
        $this->logger->info("Work session started", ['work_session_id' => $workSessionId]);
        
        return $workSessionId;
    }
    
    public function end($workSessionId) {
        $this->logger->info("Ending work session", ['work_session_id' => $workSessionId]);
        
        $sql = "UPDATE work_sessions 
                SET end_time = NOW(), 
                    total_time = TIMESTAMPDIFF(SECOND, start_time, NOW()),
                    is_active = 0 
                WHERE id = ?";
        $this->db->execute($sql, [$workSessionId]);
        
        $this->logger->info("Work session ended", ['work_session_id' => $workSessionId]);
        return true;
    }
    
    public function getActiveByUserId($userId) {
        try {
            $sql = "SELECT * FROM work_sessions WHERE user_id = ? AND is_active = 1 ORDER BY start_time DESC LIMIT 1";
            $workSession = $this->db->fetchOne($sql, [$userId]);
            
            if ($workSession) {
                $this->logger->debug("Active work session found", ['user_id' => $userId, 'session_id' => $workSession['id']]);
            }
            
            return $workSession;
        } catch (Exception $e) {
            $this->logger->error("Failed to get active work session", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByUserId($userId, $limit = 50) {
        try {
            $sql = "SELECT * FROM work_sessions WHERE user_id = ? ORDER BY start_time DESC LIMIT ?";
            $this->logger->debug("Fetching work sessions for user", ['user_id' => $userId, 'limit' => $limit]);
            $result = $this->db->fetchAll($sql, [$userId, $limit]);
            $this->logger->debug("Work sessions fetched", ['user_id' => $userId, 'count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch work sessions", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getTotalTimeByUserId($userId, $startDate = null, $endDate = null) {
        try {
            $sql = "SELECT SUM(total_time) as total_seconds FROM work_sessions WHERE user_id = ? AND is_active = 0";
            $params = [$userId];
            
            if ($startDate) {
                $sql .= " AND start_time >= ?";
                $params[] = $startDate;
            }
            
            if ($endDate) {
                $sql .= " AND start_time <= ?";
                $params[] = $endDate;
            }
            
            $this->logger->debug("Calculating total work time", ['user_id' => $userId, 'start_date' => $startDate, 'end_date' => $endDate]);
            $result = $this->db->fetchOne($sql, $params);
            $totalSeconds = $result['total_seconds'] ?? 0;
            $this->logger->debug("Total work time calculated", ['user_id' => $userId, 'seconds' => $totalSeconds]);
            
            return $totalSeconds;
        } catch (Exception $e) {
            $this->logger->error("Failed to calculate total work time", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getAll($filters = [], $limit = 100, $offset = 0) {
        try {
            $sql = "SELECT ws.*, 
                    u.full_name as user_name,
                    u.email as user_email
                    FROM work_sessions ws
                    LEFT JOIN users u ON ws.user_id = u.id
                    WHERE 1=1";
            $params = [];
            
            if (isset($filters['user_id']) && $filters['user_id'] !== '') {
                $sql .= " AND ws.user_id = ?";
                $params[] = $filters['user_id'];
            }
            
            if (isset($filters['is_active']) && $filters['is_active'] !== '') {
                $sql .= " AND ws.is_active = ?";
                $params[] = (int)$filters['is_active'];
            }
            
            if (isset($filters['start_date']) && $filters['start_date'] !== '') {
                $sql .= " AND ws.start_time >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (isset($filters['end_date']) && $filters['end_date'] !== '') {
                $sql .= " AND ws.start_time <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (isset($filters['search']) && $filters['search'] !== '') {
                $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $sql .= " ORDER BY ws.start_time DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            
            $this->logger->debug("Fetching all work sessions", ['filters' => $filters, 'limit' => $limit, 'offset' => $offset]);
            $result = $this->db->fetchAll($sql, $params);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch work sessions", [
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
                    FROM work_sessions ws
                    LEFT JOIN users u ON ws.user_id = u.id
                    WHERE 1=1";
            $params = [];
            
            if (isset($filters['user_id']) && $filters['user_id'] !== '') {
                $sql .= " AND ws.user_id = ?";
                $params[] = $filters['user_id'];
            }
            
            if (isset($filters['is_active']) && $filters['is_active'] !== '') {
                $sql .= " AND ws.is_active = ?";
                $params[] = (int)$filters['is_active'];
            }
            
            if (isset($filters['start_date']) && $filters['start_date'] !== '') {
                $sql .= " AND ws.start_time >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (isset($filters['end_date']) && $filters['end_date'] !== '') {
                $sql .= " AND ws.start_time <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (isset($filters['search']) && $filters['search'] !== '') {
                $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $this->logger->debug("Counting work sessions", ['filters' => $filters]);
            $result = $this->db->fetchOne($sql, $params);
            return (int)($result['total'] ?? 0);
        } catch (Exception $e) {
            $this->logger->error("Failed to count work sessions", [
                'filters' => $filters,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getStatisticsByUserId($userId, $startDate = null, $endDate = null) {
        try {
            $sql = "SELECT 
                    COUNT(*) as total_sessions,
                    SUM(total_time) as total_seconds,
                    AVG(total_time) as avg_seconds,
                    MIN(total_time) as min_seconds,
                    MAX(total_time) as max_seconds
                    FROM work_sessions 
                    WHERE user_id = ? AND is_active = 0";
            $params = [$userId];
            
            if ($startDate) {
                $sql .= " AND start_time >= ?";
                $params[] = $startDate;
            }
            
            if ($endDate) {
                $sql .= " AND start_time <= ?";
                $params[] = $endDate;
            }
            
            $this->logger->debug("Calculating work time statistics", ['user_id' => $userId, 'start_date' => $startDate, 'end_date' => $endDate]);
            $result = $this->db->fetchOne($sql, $params);
            
            return [
                'total_sessions' => (int)($result['total_sessions'] ?? 0),
                'total_seconds' => (int)($result['total_seconds'] ?? 0),
                'avg_seconds' => (int)($result['avg_seconds'] ?? 0),
                'min_seconds' => (int)($result['min_seconds'] ?? 0),
                'max_seconds' => (int)($result['max_seconds'] ?? 0)
            ];
        } catch (Exception $e) {
            $this->logger->error("Failed to calculate work time statistics", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getDailyStats($userId, $startDate = null, $endDate = null) {
        try {
            $sql = "SELECT 
                    DATE(start_time) as date,
                    COUNT(*) as sessions_count,
                    SUM(total_time) as total_seconds
                    FROM work_sessions 
                    WHERE user_id = ? AND is_active = 0";
            $params = [$userId];
            
            if ($startDate) {
                $sql .= " AND start_time >= ?";
                $params[] = $startDate;
            }
            
            if ($endDate) {
                $sql .= " AND start_time <= ?";
                $params[] = $endDate;
            }
            
            $sql .= " GROUP BY DATE(start_time) ORDER BY date DESC";
            
            $this->logger->debug("Fetching daily work time stats", ['user_id' => $userId]);
            return $this->db->fetchAll($sql, $params);
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch daily work time stats", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
}

