<?php
class Logger {
    private $logDir;
    private $db;
    
    public function __construct($db = null) {
        $this->logDir = __DIR__ . '/../logs/';
        $this->db = $db;
        
        if (!is_dir($this->logDir)) {
            mkdir($this->logDir, 0755, true);
        }
    }
    
    public function log($level, $message, $context = [], $userId = null) {
        $timestamp = date('Y-m-d H:i:s');
        $logFile = $this->logDir . date('Y-m-d') . '.log';
        $contextStr = !empty($context) ? json_encode($context, JSON_UNESCAPED_UNICODE) : '';
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        
        $logMessage = "[{$timestamp}] [{$level}] {$message}";
        if ($contextStr) {
            $logMessage .= " | Context: {$contextStr}";
        }
        $logMessage .= " | IP: {$ipAddress}";
        if ($userId) {
            $logMessage .= " | User ID: {$userId}";
        }
        $logMessage .= PHP_EOL;
        
        file_put_contents($logFile, $logMessage, FILE_APPEND);
        
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("
                    INSERT INTO system_logs (user_id, log_level, message, context, ip_address) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $userId,
                    $level,
                    $message,
                    $contextStr,
                    $ipAddress
                ]);
            } catch (Exception $e) {
                error_log("Failed to write log to database: " . $e->getMessage());
            }
        }
    }
    
    public function debug($message, $context = [], $userId = null) {
        $this->log('debug', $message, $context, $userId);
    }
    
    public function info($message, $context = [], $userId = null) {
        $this->log('info', $message, $context, $userId);
    }
    
    public function warning($message, $context = [], $userId = null) {
        $this->log('warning', $message, $context, $userId);
    }
    
    public function error($message, $context = [], $userId = null) {
        $this->log('error', $message, $context, $userId);
    }
    
    public function critical($message, $context = [], $userId = null) {
        $this->log('critical', $message, $context, $userId);
    }
}

