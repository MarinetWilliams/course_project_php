<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class Permission {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($name, $slug, $module, $description = null) {
        $this->logger->info("Creating permission", ['slug' => $slug, 'module' => $module]);
        
        $sql = "INSERT INTO permissions (name, slug, module, description) VALUES (?, ?, ?, ?)";
        $this->db->execute($sql, [$name, $slug, $module, $description]);
        
        $permissionId = $this->db->lastInsertId();
        $this->logger->info("Permission created", ['permission_id' => $permissionId]);
        
        return $permissionId;
    }
    
    public function getById($id) {
        $sql = "SELECT * FROM permissions WHERE id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function getBySlug($slug) {
        $sql = "SELECT * FROM permissions WHERE slug = ?";
        return $this->db->fetchOne($sql, [$slug]);
    }
    
    public function getAll($filters = []) {
        $sql = "SELECT * FROM permissions WHERE 1=1";
        $params = [];
        
        if (isset($filters['module'])) {
            $sql .= " AND module = ?";
            $params[] = $filters['module'];
        }
        
        $sql .= " ORDER BY module, name";
        
        $this->logger->debug("Fetching permissions", ['filters' => $filters]);
        return $this->db->fetchAll($sql, $params);
    }
    
    public function getByModule($module) {
        $sql = "SELECT * FROM permissions WHERE module = ? ORDER BY name";
        return $this->db->fetchAll($sql, [$module]);
    }
    
    public function update($id, $data) {
        $this->logger->info("Updating permission", ['permission_id' => $id]);
        
        $allowedFields = ['name', 'slug', 'module', 'description'];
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
        $sql = "UPDATE permissions SET " . implode(', ', $updates) . " WHERE id = ?";
        $this->db->execute($sql, $params);
        
        $this->logger->info("Permission updated", ['permission_id' => $id]);
        return true;
    }
    
    public function delete($id) {
        $this->logger->warning("Deleting permission", ['permission_id' => $id]);
        
        $sql = "DELETE FROM permissions WHERE id = ?";
        $this->db->execute($sql, [$id]);
        
        $this->logger->info("Permission deleted", ['permission_id' => $id]);
        return true;
    }
}

