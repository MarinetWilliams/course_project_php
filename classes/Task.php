<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class Task {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($title, $description, $assignedTo, $assignedBy, $priority = 'medium', $dueDate = null) {
        $this->logger->info("Creating new task", [
            'title' => $title,
            'assigned_to' => $assignedTo,
            'assigned_by' => $assignedBy
        ]);
        
        $sql = "INSERT INTO tasks (title, description, assigned_to, assigned_by, priority, due_date) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $this->db->execute($sql, [$title, $description, $assignedTo, $assignedBy, $priority, $dueDate]);
        
        $taskId = $this->db->lastInsertId();
        $this->logger->info("Task created successfully", ['task_id' => $taskId]);
        
        return $taskId;
    }
    
    public function getById($id) {
        $sql = "SELECT t.*, 
                u1.full_name as assigned_to_name, 
                u2.full_name as assigned_by_name 
                FROM tasks t
                LEFT JOIN users u1 ON t.assigned_to = u1.id
                LEFT JOIN users u2 ON t.assigned_by = u2.id
                WHERE t.id = ?";
        $task = $this->db->fetchOne($sql, [$id]);
        
        if ($task) {
            $this->logger->debug("Task retrieved by ID", ['task_id' => $id]);
        }
        
        return $task;
    }
    
    public function getByUserId($userId, $status = null) {
        try {
            $sql = "SELECT t.*, 
                    u1.full_name as assigned_to_name, 
                    u2.full_name as assigned_by_name 
                    FROM tasks t
                    LEFT JOIN users u1 ON t.assigned_to = u1.id
                    LEFT JOIN users u2 ON t.assigned_by = u2.id
                    WHERE t.assigned_to = ?";
            $params = [$userId];
            
            if ($status) {
                $sql .= " AND t.status = ?";
                $params[] = $status;
            }
            
            $sql .= " ORDER BY t.created_at DESC";
            
            $this->logger->debug("Fetching tasks for user", ['user_id' => $userId, 'status' => $status]);
            $result = $this->db->fetchAll($sql, $params);
            $this->logger->debug("Tasks fetched", ['user_id' => $userId, 'count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch tasks for user", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getAll($filters = [], $limit = 100, $offset = 0) {
        try {
            $sql = "SELECT t.*, 
                    u1.full_name as assigned_to_name, 
                    u1.email as assigned_to_email,
                    u2.full_name as assigned_by_name,
                    u2.email as assigned_by_email
                    FROM tasks t
                    LEFT JOIN users u1 ON t.assigned_to = u1.id
                    LEFT JOIN users u2 ON t.assigned_by = u2.id
                    WHERE 1=1";
            $params = [];
            
            if (isset($filters['status']) && $filters['status'] !== '') {
                if (is_array($filters['status']) && !empty($filters['status'])) {
                    $placeholders = implode(',', array_fill(0, count($filters['status']), '?'));
                    $sql .= " AND t.status IN ($placeholders)";
                    $params = array_merge($params, $filters['status']);
                } elseif (!is_array($filters['status'])) {
                    $sql .= " AND t.status = ?";
                    $params[] = $filters['status'];
                }
            }
            
            if (isset($filters['assigned_to']) && $filters['assigned_to'] !== '') {
                $sql .= " AND t.assigned_to = ?";
                $params[] = $filters['assigned_to'];
            }
            
            if (isset($filters['assigned_by']) && $filters['assigned_by'] !== '') {
                $sql .= " AND t.assigned_by = ?";
                $params[] = $filters['assigned_by'];
            }
            
            if (isset($filters['priority']) && $filters['priority'] !== '') {
                $sql .= " AND t.priority = ?";
                $params[] = $filters['priority'];
            }
            
            if (isset($filters['start_date']) && $filters['start_date'] !== '') {
                $sql .= " AND t.created_at >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (isset($filters['end_date']) && $filters['end_date'] !== '') {
                $sql .= " AND t.created_at <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (isset($filters['due_date_from']) && $filters['due_date_from'] !== '') {
                $sql .= " AND t.due_date >= ?";
                $params[] = $filters['due_date_from'];
            }
            
            if (isset($filters['due_date_to']) && $filters['due_date_to'] !== '') {
                $sql .= " AND t.due_date <= ?";
                $params[] = $filters['due_date_to'];
            }
            
            if (isset($filters['search']) && $filters['search'] !== '') {
                $sql .= " AND (t.title LIKE ? OR t.description LIKE ? OR u1.full_name LIKE ? OR u1.email LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $sql .= " ORDER BY t.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            
            $this->logger->debug("Fetching all tasks", ['filters' => $filters, 'limit' => $limit, 'offset' => $offset]);
            $result = $this->db->fetchAll($sql, $params);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch tasks", [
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
                    FROM tasks t
                    LEFT JOIN users u1 ON t.assigned_to = u1.id
                    LEFT JOIN users u2 ON t.assigned_by = u2.id
                    WHERE 1=1";
            $params = [];
            
            if (isset($filters['status']) && $filters['status'] !== '') {
                if (is_array($filters['status']) && !empty($filters['status'])) {
                    $placeholders = implode(',', array_fill(0, count($filters['status']), '?'));
                    $sql .= " AND t.status IN ($placeholders)";
                    $params = array_merge($params, $filters['status']);
                } elseif (!is_array($filters['status'])) {
                    $sql .= " AND t.status = ?";
                    $params[] = $filters['status'];
                }
            }
            
            if (isset($filters['assigned_to']) && $filters['assigned_to'] !== '') {
                $sql .= " AND t.assigned_to = ?";
                $params[] = $filters['assigned_to'];
            }
            
            if (isset($filters['assigned_by']) && $filters['assigned_by'] !== '') {
                $sql .= " AND t.assigned_by = ?";
                $params[] = $filters['assigned_by'];
            }
            
            if (isset($filters['priority']) && $filters['priority'] !== '') {
                $sql .= " AND t.priority = ?";
                $params[] = $filters['priority'];
            }
            
            if (isset($filters['start_date']) && $filters['start_date'] !== '') {
                $sql .= " AND t.created_at >= ?";
                $params[] = $filters['start_date'];
            }
            
            if (isset($filters['end_date']) && $filters['end_date'] !== '') {
                $sql .= " AND t.created_at <= ?";
                $params[] = $filters['end_date'];
            }
            
            if (isset($filters['due_date_from']) && $filters['due_date_from'] !== '') {
                $sql .= " AND t.due_date >= ?";
                $params[] = $filters['due_date_from'];
            }
            
            if (isset($filters['due_date_to']) && $filters['due_date_to'] !== '') {
                $sql .= " AND t.due_date <= ?";
                $params[] = $filters['due_date_to'];
            }
            
            if (isset($filters['search']) && $filters['search'] !== '') {
                $sql .= " AND (t.title LIKE ? OR t.description LIKE ? OR u1.full_name LIKE ? OR u1.email LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $this->logger->debug("Counting tasks", ['filters' => $filters]);
            $result = $this->db->fetchOne($sql, $params);
            return (int)($result['total'] ?? 0);
        } catch (Exception $e) {
            $this->logger->error("Failed to count tasks", [
                'filters' => $filters,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function update($id, $data) {
        $this->logger->info("Updating task", ['task_id' => $id, 'fields' => array_keys($data)]);
        
        $allowedFields = ['title', 'description', 'status', 'priority', 'due_date', 'assigned_to'];
        $updates = [];
        $params = [];
        
        foreach ($data as $key => $value) {
            if (in_array($key, $allowedFields)) {
                $updates[] = "{$key} = ?";
                $params[] = $value;
            }
        }
        
        if (empty($updates)) {
            return false;
        }
        
        $params[] = $id;
        $sql = "UPDATE tasks SET " . implode(', ', $updates) . " WHERE id = ?";
        $this->db->execute($sql, $params);
        
        $this->logger->info("Task updated successfully", ['task_id' => $id]);
        return true;
    }
    
    public function delete($id) {
        $this->logger->warning("Deleting task", ['task_id' => $id]);
        
        $sql = "DELETE FROM tasks WHERE id = ?";
        $this->db->execute($sql, [$id]);
        
        $this->logger->info("Task deleted successfully", ['task_id' => $id]);
        return true;
    }
}

