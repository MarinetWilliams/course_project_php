<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$auth->requirePermission('groups.view');

$currentUser = $auth->getCurrentUser();
$group = new Group($db, $logger);
$user = new User($db, $logger);
$role = new Role($db, $logger);

$error = '';
$success = '';

$groups = [];
$users = [];
$managers = [];

// Опциональный фильтр по создателю группы
$filterCreatedBy = isset($_GET['created_by']) ? (int)$_GET['created_by'] : null;
if ($filterCreatedBy === 0) {
    $filterCreatedBy = null;
}

try {
    $groups = $group->getAll($filterCreatedBy);
    $allUsers = $user->getAll();
    
    // Получаем список менеджеров для фильтра
    $managerRole = $role->getBySlug('manager');
    if ($managerRole) {
        foreach ($allUsers as $u) {
            $userRoles = $role->getUserRoles($u['id']);
            foreach ($userRoles as $r) {
                if ($r['slug'] === 'manager') {
                    $managers[] = $u;
                    break;
                }
            }
        }
    }
    
    $users = $allUsers;
} catch (Exception $e) {
    $logger->error("Failed to load groups", ['error' => $e->getMessage()]);
    $error = 'Ошибка при загрузке данных';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create' && $auth->hasPermission('groups.create')) {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $userIds = $_POST['user_ids'] ?? [];
        
        if (empty($name)) {
            $error = 'Название группы обязательно';
        } else {
            try {
                $groupId = $group->create($name, $description, $currentUser['id']);
                
                if (!empty($userIds) && is_array($userIds)) {
                    $group->bulkAddUsers($groupId, $userIds, $currentUser['id']);
                }
                
                $success = 'Группа успешно создана';
                $groups = $group->getAll($filterCreatedBy);
            } catch (Exception $e) {
                $logger->error("Failed to create group", ['error' => $e->getMessage()]);
                $error = 'Ошибка при создании группы';
            }
        }
    } elseif ($action === 'update' && $auth->hasPermission('groups.edit')) {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name)) {
            $error = 'Название группы обязательно';
        } elseif ($groupId > 0) {
            try {
                $group->update($groupId, $name, $description);
                $success = 'Группа успешно обновлена';
                $groups = $group->getAll($filterCreatedBy);
            } catch (Exception $e) {
                $logger->error("Failed to update group", ['error' => $e->getMessage()]);
                $error = 'Ошибка при обновлении группы';
            }
        }
    } elseif ($action === 'delete' && $auth->hasPermission('groups.delete')) {
        $groupId = (int)($_POST['group_id'] ?? 0);
        
        if ($groupId > 0) {
            try {
                $group->delete($groupId);
                $success = 'Группа успешно удалена';
                $groups = $group->getAll($filterCreatedBy);
            } catch (Exception $e) {
                $logger->error("Failed to delete group", ['error' => $e->getMessage()]);
                $error = 'Ошибка при удалении группы';
            }
        }
    } elseif ($action === 'add_users' && $auth->hasPermission('groups.edit')) {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $userIds = $_POST['user_ids'] ?? [];
        
        if ($groupId > 0 && !empty($userIds) && is_array($userIds)) {
            try {
                $group->bulkAddUsers($groupId, $userIds, $currentUser['id']);
                $success = 'Сотрудники успешно добавлены в группу';
                $groups = $group->getAll($filterCreatedBy);
            } catch (Exception $e) {
                $logger->error("Failed to add users to group", ['error' => $e->getMessage()]);
                $error = 'Ошибка при добавлении сотрудников';
            }
        }
    } elseif ($action === 'remove_user' && $auth->hasPermission('groups.edit')) {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        
        if ($groupId > 0 && $userId > 0) {
            try {
                $group->removeUser($groupId, $userId);
                $success = 'Сотрудник успешно удален из группы';
                $groups = $group->getAll($filterCreatedBy);
            } catch (Exception $e) {
                $logger->error("Failed to remove user from group", ['error' => $e->getMessage()]);
                $error = 'Ошибка при удалении сотрудника';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Группы сотрудников - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/groups.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h2>Группы сотрудников</h2>
                <?php if ($auth->hasPermission('groups.create')): ?>
                    <button class="btn btn-primary" onclick="openCreateModal()">+ Создать группу</button>
                <?php endif; ?>
            </div>

            <div class="filters-section">
                <form method="GET" class="filters-form">
                    <div class="filter-group">
                        <label for="created_by">Создатель группы:</label>
                        <select name="created_by" id="created_by" onchange="this.form.submit()">
                            <option value="">Все создатели</option>
                            <?php foreach ($managers as $m): ?>
                                <option value="<?php echo $m['id']; ?>" <?php echo ($filterCreatedBy == $m['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($m['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="groups-grid">
                <?php foreach ($groups as $g): ?>
                    <div class="group-card">
                        <div class="group-header">
                            <h3><?php echo htmlspecialchars($g['name']); ?></h3>
                            <div class="group-actions">
                                <?php if ($auth->hasPermission('groups.edit')): ?>
                                    <button class="btn-icon" onclick="openEditModal(<?php echo $g['id']; ?>, '<?php echo htmlspecialchars($g['name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($g['description'] ?? '', ENT_QUOTES); ?>')" title="Редактировать">
                                        ✏️
                                    </button>
                                <?php endif; ?>
                                <?php if ($auth->hasPermission('groups.delete')): ?>
                                    <button class="btn-icon" onclick="deleteGroup(<?php echo $g['id']; ?>)" title="Удалить">
                                        🗑️
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (!empty($g['description'])): ?>
                            <p class="group-description"><?php echo htmlspecialchars($g['description']); ?></p>
                        <?php endif; ?>
                        <div class="group-info">
                            <span class="info-item">👥 <?php echo $g['users_count'] ?? 0; ?> сотрудников</span>
                            <span class="info-item">👤 <?php echo htmlspecialchars($g['created_by_name'] ?? 'Неизвестно'); ?></span>
                        </div>
                        <?php if ($auth->hasPermission('groups.edit')): ?>
                            <div class="group-actions-footer">
                                <button class="btn btn-sm btn-secondary" onclick="openManageUsersModal(<?php echo $g['id']; ?>)">
                                    Управление сотрудниками
                                </button>
                                <a href="schedule.php?group_id=<?php echo $g['id']; ?>" class="btn btn-sm btn-primary">
                                    Управление расписанием
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                
                <?php if (empty($groups)): ?>
                    <div class="empty-state">
                        <p>Группы не созданы</p>
                        <?php if ($auth->hasPermission('groups.create')): ?>
                            <button class="btn btn-primary" onclick="openCreateModal()">Создать первую группу</button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php if ($auth->hasPermission('groups.create')): ?>
        <div id="createGroupModal" class="modal">
            <div class="modal-content">
                <span class="modal-close" onclick="closeModal('createGroupModal')">&times;</span>
                <h3>Создать группу</h3>
                <form method="POST" id="createGroupForm">
                    <input type="hidden" name="action" value="create">
                    <div class="form-group">
                        <label for="create_name">Название группы *</label>
                        <input type="text" id="create_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="create_description">Описание</label>
                        <textarea id="create_description" name="description" rows="3"></textarea>
                    </div>
                    <div class="form-group">
                        <label>Сотрудники</label>
                        <div class="users-checkbox-list">
                            <?php foreach ($users as $u): ?>
                                <label class="checkbox-label">
                                    <input type="checkbox" name="user_ids[]" value="<?php echo $u['id']; ?>">
                                    <?php echo htmlspecialchars($u['full_name']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Создать</button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal('createGroupModal')">Отмена</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($auth->hasPermission('groups.edit')): ?>
        <div id="editGroupModal" class="modal">
            <div class="modal-content">
                <span class="modal-close" onclick="closeModal('editGroupModal')">&times;</span>
                <h3>Редактировать группу</h3>
                <form method="POST" id="editGroupForm">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="group_id" id="edit_group_id">
                    <div class="form-group">
                        <label for="edit_name">Название группы *</label>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_description">Описание</label>
                        <textarea id="edit_description" name="description" rows="3"></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Сохранить</button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal('editGroupModal')">Отмена</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="manageUsersModal" class="modal">
            <div class="modal-content">
                <span class="modal-close" onclick="closeModal('manageUsersModal')">&times;</span>
                <h3>Управление сотрудниками в группе</h3>
                <form method="POST" id="manageUsersForm">
                    <input type="hidden" name="action" value="add_users">
                    <input type="hidden" name="group_id" id="manage_group_id">
                    <div class="form-group">
                        <label>Добавить сотрудников</label>
                        <div class="users-checkbox-list">
                            <?php foreach ($users as $u): ?>
                                <label class="checkbox-label">
                                    <input type="checkbox" name="user_ids[]" value="<?php echo $u['id']; ?>">
                                    <?php echo htmlspecialchars($u['full_name']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Добавить</button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal('manageUsersModal')">Отмена</button>
                    </div>
                </form>
                <div id="groupUsersList" class="group-users-list"></div>
            </div>
        </div>
    <?php endif; ?>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/groups.js"></script>
</body>
</html>

