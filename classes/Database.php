<?php
require_once __DIR__ . '/Logger.php';

class Database {
    private $pdo;
    private $logger;
    
    public function __construct($config, $logger = null) {
        $this->logger = $logger ?? new Logger();
        
        try {
            $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
            $this->pdo = new PDO($dsn, $config['username'], $config['password'], $config['options']);
            $this->pdo->exec("SET time_zone = '+03:00'");
            $this->logger->info("Database connection established", ['host' => $config['host'], 'dbname' => $config['dbname']]);
        } catch (PDOException $e) {
            $this->logger->critical("Database connection failed", ['error' => $e->getMessage()]);
            throw new Exception("Database connection failed: " . $e->getMessage());
        }
    }
    
    public function getConnection() {
        return $this->pdo;
    }
    
    public function query($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $this->logger->debug("Query executed", ['sql' => $sql, 'params' => $params]);
            return $stmt;
        } catch (PDOException $e) {
            $this->logger->error("Query execution failed", [
                'sql' => $sql, 
                'params' => $params,
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            throw $e;
        }
    }
    
    public function fetchAll($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        $stmt->setFetchMode(PDO::FETCH_ASSOC);
        return $stmt->fetchAll();
    }
    
    public function fetchOne($sql, $params = []) {
        return $this->query($sql, $params)->fetch();
    }
    
    public function execute($sql, $params = []) {
        return $this->query($sql, $params);
    }
    
    public function lastInsertId() {
        return $this->pdo->lastInsertId();
    }
    
    public function beginTransaction() {
        $this->pdo->beginTransaction();
        $this->logger->debug("Transaction started");
    }
    
    public function commit() {
        $this->pdo->commit();
        $this->logger->debug("Transaction committed");
    }
    
    public function rollback() {
        $this->pdo->rollBack();
        $this->logger->warning("Transaction rolled back");
    }
}

