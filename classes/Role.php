<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/Permission.php';

class Role {
    private $db;
    private $logger;
    private $permission;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
        $this->permission = new Permission($db, $this->logger);
    }
    
    public function create($name, $slug, $description = null) {
        $this->logger->info("Creating role", ['slug' => $slug]);
        
        $sql = "INSERT INTO roles (name, slug, description) VALUES (?, ?, ?)";
        $this->db->execute($sql, [$name, $slug, $description]);
        
        $roleId = $this->db->lastInsertId();
        $this->logger->info("Role created", ['role_id' => $roleId]);
        
        return $roleId;
    }
    
    public function getById($id) {
        $sql = "SELECT * FROM roles WHERE id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function getBySlug($slug) {
        $sql = "SELECT * FROM roles WHERE slug = ?";
        return $this->db->fetchOne($sql, [$slug]);
    }
    
    public function getAll($includeSystem = true) {
        $sql = "SELECT * FROM roles WHERE 1=1";
        if (!$includeSystem) {
            $sql .= " AND is_system = 0";
        }
        $sql .= " ORDER BY is_system DESC, name";
        
        $this->logger->debug("Fetching roles");
        return $this->db->fetchAll($sql);
    }
    
    public function getPermissions($roleId) {
        $sql = "SELECT p.* FROM permissions p
                INNER JOIN role_permissions rp ON p.id = rp.permission_id
                WHERE rp.role_id = ?
                ORDER BY p.module, p.name";
        
        $this->logger->debug("Fetching role permissions", ['role_id' => $roleId]);
        return $this->db->fetchAll($sql, [$roleId]);
    }
    
    public function addPermission($roleId, $permissionId) {
        $this->logger->info("Adding permission to role", ['role_id' => $roleId, 'permission_id' => $permissionId]);
        
        try {
            $sql = "INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)";
            $this->db->execute($sql, [$roleId, $permissionId]);
            $this->logger->info("Permission added to role");
            return true;
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $this->logger->debug("Permission already exists in role");
                return false;
            }
            throw $e;
        }
    }
    
    public function removePermission($roleId, $permissionId) {
        $this->logger->info("Removing permission from role", ['role_id' => $roleId, 'permission_id' => $permissionId]);
        
        $sql = "DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?";
        $this->db->execute($sql, [$roleId, $permissionId]);
        
        $this->logger->info("Permission removed from role");
        return true;
    }
    
    public function syncPermissions($roleId, $permissionIds) {
        $this->logger->info("Syncing role permissions", ['role_id' => $roleId, 'permission_count' => count($permissionIds)]);
        
        $this->db->beginTransaction();
        
        try {
            $sql = "DELETE FROM role_permissions WHERE role_id = ?";
            $this->db->execute($sql, [$roleId]);
            
            if (!empty($permissionIds)) {
                $sql = "INSERT INTO role_permissions (role_id, permission_id) VALUES ";
                $values = [];
                $params = [];
                
                foreach ($permissionIds as $permId) {
                    $values[] = "(?, ?)";
                    $params[] = $roleId;
                    $params[] = $permId;
                }
                
                $sql .= implode(', ', $values);
                $this->db->execute($sql, $params);
            }
            
            $this->db->commit();
            $this->logger->info("Role permissions synced");
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            $this->logger->error("Failed to sync role permissions", ['error' => $e->getMessage()]);
            throw $e;
        }
    }
    
    public function update($id, $data) {
        $this->logger->info("Updating role", ['role_id' => $id]);
        
        $allowedFields = ['name', 'slug', 'description'];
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
        $sql = "UPDATE roles SET " . implode(', ', $updates) . " WHERE id = ? AND is_system = 0";
        $this->db->execute($sql, $params);
        
        $this->logger->info("Role updated", ['role_id' => $id]);
        return true;
    }
    
    public function delete($id) {
        $role = $this->getById($id);
        if ($role && $role['is_system']) {
            $this->logger->warning("Cannot delete system role", ['role_id' => $id]);
            return false;
        }
        
        $this->logger->warning("Deleting role", ['role_id' => $id]);
        
        $sql = "DELETE FROM roles WHERE id = ? AND is_system = 0";
        $this->db->execute($sql, [$id]);
        
        $this->logger->info("Role deleted", ['role_id' => $id]);
        return true;
    }
    
    public function assignToUser($userId, $roleId, $assignedBy = null) {
        $this->logger->info("Assigning role to user", ['user_id' => $userId, 'role_id' => $roleId]);
        
        try {
            $sql = "INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)";
            $this->db->execute($sql, [$userId, $roleId, $assignedBy]);
            $this->logger->info("Role assigned to user");
            return true;
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $this->logger->debug("User already has this role");
                return false;
            }
            throw $e;
        }
    }
    
    public function removeFromUser($userId, $roleId) {
        $this->logger->info("Removing role from user", ['user_id' => $userId, 'role_id' => $roleId]);
        
        $sql = "DELETE FROM user_roles WHERE user_id = ? AND role_id = ?";
        $this->db->execute($sql, [$userId, $roleId]);
        
        $this->logger->info("Role removed from user");
        return true;
    }
    
    public function getUserRoles($userId) {
        try {
            $sql = "SELECT r.* FROM roles r
                    INNER JOIN user_roles ur ON r.id = ur.role_id
                    WHERE ur.user_id = ?
                    ORDER BY r.name";
            
            $this->logger->debug("Fetching user roles", ['user_id' => $userId]);
            $result = $this->db->fetchAll($sql, [$userId]);
            $this->logger->debug("User roles fetched", ['user_id' => $userId, 'count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch user roles", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return [];
        }
    }
    
    public function getUserPermissions($userId) {
        try {
            $sql = "SELECT DISTINCT p.* FROM permissions p
                    INNER JOIN role_permissions rp ON p.id = rp.permission_id
                    INNER JOIN user_roles ur ON rp.role_id = ur.role_id
                    WHERE ur.user_id = ?
                    ORDER BY p.module, p.name";
            
            $this->logger->debug("Fetching user permissions", ['user_id' => $userId]);
            $result = $this->db->fetchAll($sql, [$userId]);
            $this->logger->debug("User permissions fetched", ['user_id' => $userId, 'count' => count($result)]);
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Failed to fetch user permissions", [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return [];
        }
    }
    
    public function hasPermission($userId, $permissionSlug) {
        try {
            $sql = "SELECT COUNT(*) as count FROM permissions p
                    INNER JOIN role_permissions rp ON p.id = rp.permission_id
                    INNER JOIN user_roles ur ON rp.role_id = ur.role_id
                    WHERE ur.user_id = ? AND p.slug = ?";
            
            $result = $this->db->fetchOne($sql, [$userId, $permissionSlug]);
            $hasPermission = $result && $result['count'] > 0;
            $this->logger->debug("Permission check", ['user_id' => $userId, 'permission' => $permissionSlug, 'has' => $hasPermission]);
            return $hasPermission;
        } catch (Exception $e) {
            $this->logger->error("Failed to check permission", [
                'user_id' => $userId,
                'permission' => $permissionSlug,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }
}

