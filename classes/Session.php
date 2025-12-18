<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class Session {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($userId, $ipAddress = null, $userAgent = null) {
        $this->logger->info("Creating new session", ['user_id' => $userId]);
        
        $sessionToken = bin2hex(random_bytes(32));
        $ipAddress = $ipAddress ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $userAgent = $userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
        
        $sql = "INSERT INTO sessions (user_id, session_token, ip_address, user_agent) VALUES (?, ?, ?, ?)";
        $this->db->execute($sql, [$userId, $sessionToken, $ipAddress, $userAgent]);
        
        $sessionId = $this->db->lastInsertId();
        $this->logger->info("Session created successfully", ['session_id' => $sessionId, 'user_id' => $userId]);
        
        return [
            'id' => $sessionId,
            'token' => $sessionToken
        ];
    }
    
    public function getByToken($token) {
        $sql = "SELECT * FROM sessions WHERE session_token = ? AND is_active = 1";
        $session = $this->db->fetchOne($sql, [$token]);
        
        if ($session) {
            $this->logger->debug("Session retrieved by token", ['session_id' => $session['id']]);
        }
        
        return $session;
    }
    
    public function getByUserId($userId, $activeOnly = true) {
        $sql = "SELECT * FROM sessions WHERE user_id = ?";
        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        $sql .= " ORDER BY login_time DESC";
        
        $this->logger->debug("Fetching sessions for user", ['user_id' => $userId, 'active_only' => $activeOnly]);
        return $this->db->fetchAll($sql, [$userId]);
    }
    
    public function deactivate($sessionId) {
        $this->logger->info("Deactivating session", ['session_id' => $sessionId]);
        
        $sql = "UPDATE sessions SET is_active = 0, logout_time = NOW() WHERE id = ?";
        $this->db->execute($sql, [$sessionId]);
        
        $this->logger->info("Session deactivated successfully", ['session_id' => $sessionId]);
        return true;
    }
    
    public function deactivateByToken($token) {
        $session = $this->getByToken($token);
        if ($session) {
            return $this->deactivate($session['id']);
        }
        return false;
    }
    
    public function deactivateAllUserSessions($userId) {
        $this->logger->warning("Deactivating all user sessions", ['user_id' => $userId]);
        
        $sql = "UPDATE sessions SET is_active = 0, logout_time = NOW() WHERE user_id = ? AND is_active = 1";
        $this->db->execute($sql, [$userId]);
        
        $this->logger->info("All user sessions deactivated", ['user_id' => $userId]);
        return true;
    }
    
    public function isValid($token) {
        $session = $this->getByToken($token);
        return $session !== false;
    }
}

