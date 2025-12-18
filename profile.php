<?php
require_once 'init.php';

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentUser = $auth->getCurrentUser();
$user = new User($db, $logger);

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $email = trim($_POST['email'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        
        if (empty($email)) {
            $error = 'Email обязателен';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Некорректный email';
        } elseif (empty($fullName)) {
            $error = 'ФИО обязательно';
        } else {
            $existingUser = $user->getByEmail($email);
            if ($existingUser && $existingUser['id'] != $currentUser['id']) {
                $error = 'Email уже используется';
            } else {
                try {
                    $updateData = [
                        'email' => $email,
                        'full_name' => $fullName
                    ];
                    
                    $user->update($currentUser['id'], $updateData);
                    $success = 'Профиль успешно обновлен';
                    $currentUser = $user->getById($currentUser['id']);
                    $auth->getCurrentUser();
                } catch (Exception $e) {
                    $logger->error("Failed to update profile", ['error' => $e->getMessage()]);
                    $error = 'Ошибка при обновлении профиля';
                }
            }
        }
    } elseif ($action === 'update_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword)) {
            $error = 'Введите текущий пароль';
        } elseif (empty($newPassword)) {
            $error = 'Введите новый пароль';
        } elseif (strlen($newPassword) < 6) {
            $error = 'Пароль должен содержать минимум 6 символов';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Пароли не совпадают';
        } else {
            $userData = $user->getByUsername($currentUser['username']);
            if (!$user->verifyPassword($currentPassword, $userData['password_hash'])) {
                $error = 'Неверный текущий пароль';
            } else {
                try {
                    $user->updatePassword($currentUser['id'], $newPassword);
                    $success = 'Пароль успешно изменен';
                } catch (Exception $e) {
                    $logger->error("Failed to update password", ['error' => $e->getMessage()]);
                    $error = 'Ошибка при изменении пароля';
                }
            }
        }
    }
}

$currentUser = $user->getById($currentUser['id']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Профиль - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/profile.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h2>Настройки профиля</h2>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="profile-sections">
                <div class="profile-section">
                    <h3>Основная информация</h3>
                    <form method="POST" class="profile-form">
                        <input type="hidden" name="action" value="update_profile">
                        
                        <div class="form-group">
                            <label for="username">Логин</label>
                            <input type="text" id="username" value="<?php echo htmlspecialchars($currentUser['username']); ?>" disabled>
                            <small>Логин нельзя изменить</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="email">Email *</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($currentUser['email']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="full_name">ФИО *</label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($currentUser['full_name']); ?>" required>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Сохранить изменения</button>
                        </div>
                    </form>
                </div>

                <div class="profile-section">
                    <h3>Смена пароля</h3>
                    <form method="POST" class="profile-form" id="passwordForm">
                        <input type="hidden" name="action" value="update_password">
                        
                        <div class="form-group">
                            <label for="current_password">Текущий пароль *</label>
                            <input type="password" id="current_password" name="current_password" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="new_password">Новый пароль *</label>
                            <input type="password" id="new_password" name="new_password" required minlength="6">
                            <small>Минимум 6 символов</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Подтвердите новый пароль *</label>
                            <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Изменить пароль</button>
                        </div>
                    </form>
                </div>

                <div class="profile-section">
                    <h3>Информация об аккаунте</h3>
                    <div class="info-list">
                        <div class="info-item">
                            <span class="info-label">Статус:</span>
                            <span class="info-value status-<?php echo $currentUser['status']; ?>">
                                <?php 
                                $statuses = ['active' => 'Активен', 'inactive' => 'Неактивен', 'suspended' => 'Заблокирован'];
                                echo $statuses[$currentUser['status']] ?? $currentUser['status'];
                                ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Дата регистрации:</span>
                            <span class="info-value"><?php echo date('d.m.Y H:i', strtotime($currentUser['created_at'])); ?></span>
                        </div>
                        <?php if ($currentUser['updated_at']): ?>
                        <div class="info-item">
                            <span class="info-label">Последнее обновление:</span>
                            <span class="info-value"><?php echo date('d.m.Y H:i', strtotime($currentUser['updated_at'])); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/profile.js"></script>
</body>
</html>

