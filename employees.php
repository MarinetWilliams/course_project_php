<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$auth->requirePermission('users.view');

$currentUser = $auth->getCurrentUser();
$user = new User($db, $logger);
$role = new Role($db, $logger);

$users = [];
$roles = [];
$error = '';
$success = '';

try {
    $allUsers = $user->getAll();
    $roles = $role->getAll();
    
    $users = [];
    foreach ($allUsers as $u) {
        $userRoles = $role->getUserRoles($u['id']);
        $u['roles'] = $userRoles;
        
        $isAdmin = false;
        foreach ($userRoles as $r) {
            if ($r['slug'] === 'admin') {
                $isAdmin = true;
                break;
            }
        }
        
        if (!$isAdmin) {
            $users[] = $u;
        }
    }
} catch (Exception $e) {
    $error = 'Ошибка при загрузке данных: ' . $e->getMessage();
    $logger->error("Failed to load employees", ['error' => $e->getMessage()]);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление сотрудниками - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/employees.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="employees-main">
        <div class="container">
            <div class="page-header">
                <h2>Управление сотрудниками</h2>
                <?php if ($auth->hasPermission('users.create')): ?>
                    <button class="btn btn-primary" onclick="openCreateModal()">+ Добавить сотрудника</button>
                <?php endif; ?>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="employees-table-container">
                <table class="employees-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Имя пользователя</th>
                            <th>Полное имя</th>
                            <th>Email</th>
                            <th>Роли</th>
                            <th>Статус</th>
                            <th>Дата создания</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="8" class="empty-state">Нет пользователей</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $u): ?>
                                <tr data-user-id="<?php echo $u['id']; ?>">
                                    <td><?php echo $u['id']; ?></td>
                                    <td><?php echo htmlspecialchars($u['username']); ?></td>
                                    <td><?php echo htmlspecialchars($u['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($u['email']); ?></td>
                                    <td>
                                        <div class="roles-list">
                                            <?php if (empty($u['roles'])): ?>
                                                <span class="no-roles">Нет ролей</span>
                                            <?php else: ?>
                                                <?php foreach ($u['roles'] as $r): ?>
                                                    <span class="role-badge"><?php echo htmlspecialchars($r['name']); ?></span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $u['status']; ?>">
                                            <?php 
                                            $statusNames = [
                                                'active' => 'Активен',
                                                'inactive' => 'Неактивен',
                                                'suspended' => 'Заблокирован'
                                            ];
                                            echo $statusNames[$u['status']] ?? $u['status'];
                                            ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('d.m.Y', strtotime($u['created_at'])); ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php if ($auth->hasPermission('users.edit')): ?>
                                                <button class="btn-icon" onclick="openEditModal(<?php echo $u['id']; ?>)" title="Редактировать">
                                                    ✏️
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($auth->hasPermission('users.assign_roles')): ?>
                                                <button class="btn-icon" onclick="openRolesModal(<?php echo $u['id']; ?>)" title="Управление ролями">
                                                    👤
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($auth->hasPermission('users.delete') && $u['id'] != $currentUser['id']): ?>
                                                <button class="btn-icon btn-danger" onclick="deleteUser(<?php echo $u['id']; ?>)" title="Удалить">
                                                    🗑️
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <?php if ($auth->hasPermission('users.create')): ?>
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Добавить сотрудника</h3>
                <button class="modal-close" onclick="closeModal('createModal')">&times;</button>
            </div>
            <form id="createUserForm" onsubmit="createUser(event)">
                <div class="form-group">
                    <label for="create_username">Имя пользователя *</label>
                    <input type="text" id="create_username" name="username" required>
                </div>
                <div class="form-group">
                    <label for="create_email">Email *</label>
                    <input type="email" id="create_email" name="email" required>
                </div>
                <div class="form-group">
                    <label for="create_full_name">Полное имя *</label>
                    <input type="text" id="create_full_name" name="full_name" required>
                </div>
                <div class="form-group">
                    <label for="create_password">Пароль *</label>
                    <input type="password" id="create_password" name="password" required minlength="6">
                    <small>Минимум 6 символов</small>
                </div>
                <div class="form-group">
                    <label for="create_status">Статус</label>
                    <select id="create_status" name="status">
                        <option value="active">Активен</option>
                        <option value="inactive">Неактивен</option>
                        <option value="suspended">Заблокирован</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('createModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">Создать</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($auth->hasPermission('users.edit')): ?>
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Редактировать сотрудника</h3>
                <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
            </div>
            <form id="editUserForm" onsubmit="updateUser(event)">
                <input type="hidden" id="edit_user_id" name="user_id">
                <div class="form-group">
                    <label for="edit_username">Имя пользователя</label>
                    <input type="text" id="edit_username" name="username" readonly>
                </div>
                <div class="form-group">
                    <label for="edit_email">Email *</label>
                    <input type="email" id="edit_email" name="email" required>
                </div>
                <div class="form-group">
                    <label for="edit_full_name">Полное имя *</label>
                    <input type="text" id="edit_full_name" name="full_name" required>
                </div>
                <div class="form-group">
                    <label for="edit_status">Статус</label>
                    <select id="edit_status" name="status">
                        <option value="active">Активен</option>
                        <option value="inactive">Неактивен</option>
                        <option value="suspended">Заблокирован</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($auth->hasPermission('users.assign_roles')): ?>
    <div id="rolesModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Управление ролями</h3>
                <button class="modal-close" onclick="closeModal('rolesModal')">&times;</button>
            </div>
            <form id="rolesForm" onsubmit="updateUserRoles(event)">
                <input type="hidden" id="roles_user_id" name="user_id">
                <div class="form-group">
                    <label>Выберите роли:</label>
                    <div id="rolesList" class="roles-checkboxes">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('rolesModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/employees.js"></script>
</body>
</html>

