<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class User {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($username, $email, $password, $fullName) {
        $this->logger->info("Creating new user", ['username' => $username, 'email' => $email]);
        
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        
        $sql = "INSERT INTO users (username, email, password_hash, full_name) VALUES (?, ?, ?, ?)";
        $this->db->execute($sql, [$username, $email, $passwordHash, $fullName]);
        
        $userId = $this->db->lastInsertId();
        $this->logger->info("User created successfully", ['user_id' => $userId]);
        
        return $userId;
    }
    
    public function getById($id) {
        try {
            $sql = "SELECT id, username, email, full_name, status, expected_hours_per_day, created_at, updated_at FROM users WHERE id = ?";
            $user = $this->db->fetchOne($sql, [$id]);
            
            if ($user) {
                $this->logger->debug("User retrieved by ID", ['user_id' => $id]);
            } else {
                $this->logger->warning("User not found by ID", ['user_id' => $id]);
            }
            
            return $user;
        } catch (Exception $e) {
            $this->logger->error("Failed to get user by ID", [
                'user_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
    
    public function getByUsername($username) {
        $sql = "SELECT * FROM users WHERE username = ?";
        $user = $this->db->fetchOne($sql, [$username]);
        
        if ($user) {
            $this->logger->debug("User retrieved by username", ['username' => $username]);
        }
        
        return $user;
    }
    
    public function getByEmail($email) {
        $sql = "SELECT * FROM users WHERE email = ?";
        $user = $this->db->fetchOne($sql, [$email]);
        
        if ($user) {
            $this->logger->debug("User retrieved by email", ['email' => $email]);
        }
        
        return $user;
    }
    
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    public function update($id, $data) {
        $this->logger->info("Updating user", ['user_id' => $id, 'fields' => array_keys($data)]);
        
        $allowedFields = ['email', 'full_name', 'status', 'expected_hours_per_day'];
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
        $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
        $this->db->execute($sql, $params);
        
        $this->logger->info("User updated successfully", ['user_id' => $id]);
        return true;
    }
    
    public function updatePassword($id, $newPassword) {
        $this->logger->info("Updating user password", ['user_id' => $id]);
        
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $sql = "UPDATE users SET password_hash = ? WHERE id = ?";
        $this->db->execute($sql, [$passwordHash, $id]);
        
        $this->logger->info("User password updated successfully", ['user_id' => $id]);
        return true;
    }
    
    public function getAll($filters = []) {
        $sql = "SELECT id, username, email, full_name, status, expected_hours_per_day, created_at, updated_at FROM users WHERE 1=1";
        $params = [];
        
        if (isset($filters['status'])) {
            $sql .= " AND status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY created_at DESC";
        
        $this->logger->debug("Fetching users list", ['filters' => $filters]);
        return $this->db->fetchAll($sql, $params);
    }
    
    public function delete($id) {
        $this->logger->warning("Deleting user", ['user_id' => $id]);
        
        $sql = "DELETE FROM users WHERE id = ?";
        $this->db->execute($sql, [$id]);
        
        $this->logger->info("User deleted successfully", ['user_id' => $id]);
        return true;
    }
}

