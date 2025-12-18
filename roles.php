<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$auth->requirePermission('roles.view');

$currentUser = $auth->getCurrentUser();
$role = new Role($db, $logger);
$permission = new Permission($db, $logger);

$roles = [];
$permissions = [];
$error = '';
$success = '';

try {
    $roles = $role->getAll();
    $permissions = $permission->getAll();
    
    foreach ($roles as &$r) {
        $r['permissions'] = $role->getPermissions($r['id']);
        $r['permission_ids'] = array_column($r['permissions'], 'id');
    }
} catch (Exception $e) {
    $error = 'Ошибка при загрузке данных: ' . $e->getMessage();
    $logger->error("Failed to load roles", ['error' => $e->getMessage()]);
}

$permissionsByModule = [];
foreach ($permissions as $perm) {
    $module = $perm['module'];
    if (!isset($permissionsByModule[$module])) {
        $permissionsByModule[$module] = [];
    }
    $permissionsByModule[$module][] = $perm;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление ролями - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/employees.css">
    <link rel="stylesheet" href="assets/css/roles.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="employees-main">
        <div class="container">
            <div class="page-header">
                <h2>Управление ролями</h2>
                <?php if ($auth->hasPermission('roles.create')): ?>
                    <button class="btn btn-primary" onclick="openCreateRoleModal()">+ Создать роль</button>
                <?php endif; ?>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="roles-grid">
                <?php foreach ($roles as $r): ?>
                    <div class="role-card <?php echo $r['is_system'] ? 'system-role' : ''; ?>">
                        <div class="role-card-header">
                            <div>
                                <h3><?php echo htmlspecialchars($r['name']); ?></h3>
                                <?php if ($r['is_system']): ?>
                                    <span class="system-badge">Системная роль</span>
                                <?php endif; ?>
                            </div>
                            <div class="role-actions">
                                <?php if ($auth->hasPermission('roles.edit') && !$r['is_system']): ?>
                                    <button class="btn-icon" onclick="openEditRoleModal(<?php echo $r['id']; ?>)" title="Редактировать">
                                        ✏️
                                    </button>
                                <?php endif; ?>
                                <?php if ($auth->hasPermission('roles.delete') && !$r['is_system']): ?>
                                    <button class="btn-icon btn-danger" onclick="deleteRole(<?php echo $r['id']; ?>)" title="Удалить">
                                        🗑️
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <p class="role-description"><?php echo htmlspecialchars($r['description'] ?? 'Нет описания'); ?></p>
                        <div class="role-slug">Slug: <code><?php echo htmlspecialchars($r['slug']); ?></code></div>
                        <div class="role-permissions">
                            <strong>Права (<?php echo count($r['permissions']); ?>):</strong>
                            <div class="permissions-list">
                                <?php if (empty($r['permissions'])): ?>
                                    <span class="no-permissions">Нет прав</span>
                                <?php else: ?>
                                    <?php foreach ($r['permissions'] as $perm): ?>
                                        <span class="permission-badge"><?php echo htmlspecialchars($perm['name']); ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($auth->hasPermission('roles.manage_permissions')): ?>
                            <button class="btn btn-secondary btn-sm" onclick="openPermissionsModal(<?php echo $r['id']; ?>)">
                                Управление правами
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>

    <?php if ($auth->hasPermission('roles.create')): ?>
    <div id="createRoleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Создать роль</h3>
                <button class="modal-close" onclick="closeModal('createRoleModal')">&times;</button>
            </div>
            <form id="createRoleForm" onsubmit="createRole(event)">
                <div class="form-group">
                    <label for="create_role_name">Название *</label>
                    <input type="text" id="create_role_name" name="name" required>
                </div>
                <div class="form-group">
                    <label for="create_role_slug">Slug *</label>
                    <input type="text" id="create_role_slug" name="slug" required pattern="[a-z0-9_]+" placeholder="например: custom_role">
                    <small>Только строчные буквы, цифры и подчеркивания</small>
                </div>
                <div class="form-group">
                    <label for="create_role_description">Описание</label>
                    <textarea id="create_role_description" name="description" rows="3"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('createRoleModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">Создать</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($auth->hasPermission('roles.edit')): ?>
    <div id="editRoleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Редактировать роль</h3>
                <button class="modal-close" onclick="closeModal('editRoleModal')">&times;</button>
            </div>
            <form id="editRoleForm" onsubmit="updateRole(event)">
                <input type="hidden" id="edit_role_id" name="role_id">
                <div class="form-group">
                    <label for="edit_role_name">Название *</label>
                    <input type="text" id="edit_role_name" name="name" required>
                </div>
                <div class="form-group">
                    <label for="edit_role_slug">Slug *</label>
                    <input type="text" id="edit_role_slug" name="slug" required pattern="[a-z0-9_]+">
                    <small>Только строчные буквы, цифры и подчеркивания</small>
                </div>
                <div class="form-group">
                    <label for="edit_role_description">Описание</label>
                    <textarea id="edit_role_description" name="description" rows="3"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editRoleModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($auth->hasPermission('roles.manage_permissions')): ?>
    <div id="permissionsModal" class="modal">
        <div class="modal-content modal-large">
            <div class="modal-header">
                <h3>Управление правами</h3>
                <button class="modal-close" onclick="closeModal('permissionsModal')">&times;</button>
            </div>
            <form id="permissionsForm" onsubmit="updateRolePermissions(event)">
                <input type="hidden" id="permissions_role_id" name="role_id">
                <div class="permissions-container">
                    <?php foreach ($permissionsByModule as $module => $modulePermissions): ?>
                        <div class="permission-module">
                            <h4><?php echo htmlspecialchars(ucfirst($module)); ?></h4>
                            <div class="permissions-checkboxes">
                                <?php foreach ($modulePermissions as $perm): ?>
                                    <div class="permission-checkbox-item">
                                        <input type="checkbox" 
                                               id="perm_<?php echo $perm['id']; ?>" 
                                               name="permissions[]" 
                                               value="<?php echo $perm['id']; ?>"
                                               class="permission-checkbox">
                                        <label for="perm_<?php echo $perm['id']; ?>">
                                            <strong><?php echo htmlspecialchars($perm['name']); ?></strong>
                                            <?php if ($perm['description']): ?>
                                                <small><?php echo htmlspecialchars($perm['description']); ?></small>
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('permissionsModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/roles.js"></script>
</body>
</html>

