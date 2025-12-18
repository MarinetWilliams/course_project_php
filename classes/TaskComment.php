<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class TaskComment {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($taskId, $userId, $comment) {
        try {
            $this->logger->info("Creating task comment", [
                'task_id' => $taskId,
                'user_id' => $userId
            ]);
            
            $sql = "INSERT INTO task_comments (task_id, user_id, comment) VALUES (?, ?, ?)";
            $this->db->execute($sql, [$taskId, $userId, $comment]);
            
            $commentId = $this->db->lastInsertId();
            $this->logger->info("Task comment created", ['comment_id' => $commentId]);
            
            return $commentId;
        } catch (Exception $e) {
            $this->logger->error("Failed to create task comment", [
                'task_id' => $taskId,
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByTaskId($taskId) {
        try {
            $sql = "SELECT c.*, 
                    u.full_name as user_name,
                    u.email as user_email
                    FROM task_comments c
                    LEFT JOIN users u ON c.user_id = u.id
                    WHERE c.task_id = ?
                    ORDER BY c.created_at ASC";
            $this->logger->debug("Fetching comments for task", ['task_id' => $taskId]);
            $result = $this->db->fetchAll($sql, [$taskId]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch task comments", [
                'task_id' => $taskId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getById($id) {
        try {
            $sql = "SELECT c.*, 
                    u.full_name as user_name,
                    u.email as user_email
                    FROM task_comments c
                    LEFT JOIN users u ON c.user_id = u.id
                    WHERE c.id = ?";
            $this->logger->debug("Fetching comment by id", ['id' => $id]);
            return $this->db->fetchOne($sql, [$id]);
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch comment", [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function update($id, $comment) {
        try {
            $this->logger->info("Updating task comment", ['id' => $id]);
            
            $sql = "UPDATE task_comments SET comment = ? WHERE id = ?";
            $this->db->execute($sql, [$comment, $id]);
            
            $this->logger->info("Task comment updated", ['id' => $id]);
            return true;
        } catch (Exception $e) {
            $this->logger->error("Failed to update task comment", [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function delete($id) {
        try {
            $this->logger->info("Deleting task comment", ['id' => $id]);
            
            $sql = "DELETE FROM task_comments WHERE id = ?";
            $this->db->execute($sql, [$id]);
            
            $this->logger->info("Task comment deleted", ['id' => $id]);
            return true;
        } catch (Exception $e) {
            $this->logger->error("Failed to delete task comment", [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
}

