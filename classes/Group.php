<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class Group {
    private $db;
    private $logger;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
    }
    
    public function create($name, $description, $createdBy) {
        $this->logger->info("Creating group", [
            'name' => $name,
            'created_by' => $createdBy
        ]);
        
        $sql = "INSERT INTO groups (name, description, created_by) VALUES (?, ?, ?)";
        $this->db->execute($sql, [$name, $description, $createdBy]);
        
        $groupId = $this->db->lastInsertId();
        $this->logger->info("Group created successfully", ['group_id' => $groupId]);
        
        return $groupId;
    }
    
    public function getById($id) {
        $sql = "SELECT g.*, u.full_name as created_by_name 
                FROM groups g
                LEFT JOIN users u ON g.created_by = u.id
                WHERE g.id = ?";
        $group = $this->db->fetchOne($sql, [$id]);
        
        if ($group) {
            $this->logger->debug("Group retrieved by ID", ['group_id' => $id]);
            $group['users'] = $this->getGroupUsers($id);
        }
        
        return $group;
    }
    
    public function getAll($createdBy = null) {
        $sql = "SELECT g.*, u.full_name as created_by_name,
                (SELECT COUNT(*) FROM group_users gu WHERE gu.group_id = g.id) as users_count
                FROM groups g
                LEFT JOIN users u ON g.created_by = u.id
                WHERE 1=1";
        $params = [];
        
        if ($createdBy) {
            $sql .= " AND g.created_by = ?";
            $params[] = $createdBy;
        }
        
        $sql .= " ORDER BY g.created_at DESC";
        
        $this->logger->debug("Fetching all groups", ['created_by' => $createdBy]);
        return $this->db->fetchAll($sql, $params);
    }
    
    public function update($id, $name, $description) {
        $this->logger->info("Updating group", ['group_id' => $id]);
        
        $sql = "UPDATE groups SET name = ?, description = ? WHERE id = ?";
        $this->db->execute($sql, [$name, $description, $id]);
        
        $this->logger->info("Group updated successfully", ['group_id' => $id]);
        return true;
    }
    
    public function delete($id) {
        $this->logger->warning("Deleting group", ['group_id' => $id]);
        
        $sql = "DELETE FROM groups WHERE id = ?";
        $this->db->execute($sql, [$id]);
        
        $this->logger->info("Group deleted successfully", ['group_id' => $id]);
        return true;
    }
    
    private function addUserInternal($groupId, $userId, $addedBy = null) {
        $existingGroup = $this->db->fetchOne(
            "SELECT group_id FROM group_users WHERE user_id = ?",
            [$userId]
        );
        
        if ($existingGroup && $existingGroup['group_id'] != $groupId) {
            $this->logger->info("User is already in another group, removing from old group", [
                'user_id' => $userId,
                'old_group_id' => $existingGroup['group_id'],
                'new_group_id' => $groupId
            ]);
            $this->db->execute(
                "DELETE FROM group_users WHERE user_id = ?",
                [$userId]
            );
        }
        
        $sql = "INSERT INTO group_users (group_id, user_id, added_by) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE added_by = VALUES(added_by)";
        $this->db->execute($sql, [$groupId, $userId, $addedBy]);
    }
    
    public function addUser($groupId, $userId, $addedBy = null) {
        $this->logger->info("Adding user to group", [
            'group_id' => $groupId,
            'user_id' => $userId,
            'added_by' => $addedBy
        ]);
        
        $this->db->beginTransaction();
        
        try {
            $this->addUserInternal($groupId, $userId, $addedBy);
            
            $this->db->commit();
            
            $this->logger->info("User added to group successfully", [
                'group_id' => $groupId,
                'user_id' => $userId
            ]);
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            $this->logger->error("Failed to add user to group", [
                'group_id' => $groupId,
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    public function removeUser($groupId, $userId) {
        $this->logger->info("Removing user from group", [
            'group_id' => $groupId,
            'user_id' => $userId
        ]);
        
        $sql = "DELETE FROM group_users WHERE group_id = ? AND user_id = ?";
        $this->db->execute($sql, [$groupId, $userId]);
        
        $this->logger->info("User removed from group successfully", [
            'group_id' => $groupId,
            'user_id' => $userId
        ]);
        return true;
    }
    
    public function getGroupUsers($groupId) {
        $sql = "SELECT u.*, gu.added_at
                FROM group_users gu
                LEFT JOIN users u ON gu.user_id = u.id
                WHERE gu.group_id = ?
                ORDER BY u.full_name ASC";
        
        $this->logger->debug("Fetching group users", ['group_id' => $groupId]);
        return $this->db->fetchAll($sql, [$groupId]);
    }
    
    public function getUserGroups($userId) {
        $sql = "SELECT g.*
                FROM groups g
                INNER JOIN group_users gu ON g.id = gu.group_id
                WHERE gu.user_id = ?
                ORDER BY g.name ASC";
        
        $this->logger->debug("Fetching user groups", ['user_id' => $userId]);
        return $this->db->fetchAll($sql, [$userId]);
    }
    
    public function bulkAddUsers($groupId, $userIds, $addedBy = null) {
        $this->logger->info("Bulk adding users to group", [
            'group_id' => $groupId,
            'users_count' => count($userIds),
            'added_by' => $addedBy
        ]);
        
        $this->db->beginTransaction();
        
        try {
            foreach ($userIds as $userId) {
                $this->addUserInternal($groupId, $userId, $addedBy);
            }
            
            $this->db->commit();
            $this->logger->info("Users bulk added to group successfully", ['group_id' => $groupId]);
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            $this->logger->error("Failed to bulk add users to group", [
                'group_id' => $groupId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
}

