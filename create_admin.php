<?php
require_once 'init.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? 'admin');
    $email = trim($_POST['email'] ?? 'admin@system.local');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';
    $fullName = trim($_POST['full_name'] ?? 'Системный администратор');
    
    if (empty($username) || empty($email) || empty($password) || empty($fullName)) {
        $error = 'Заполните все поля';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Пароли не совпадают';
    } elseif (strlen($password) < 6) {
        $error = 'Пароль должен содержать минимум 6 символов';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Некорректный email адрес';
    } else {
        try {
            $user = new User($db, $logger);
            $role = new Role($db, $logger);
            
            if ($user->getByUsername($username)) {
                $error = 'Пользователь с таким именем уже существует';
            } elseif ($user->getByEmail($email)) {
                $error = 'Пользователь с таким email уже существует';
            } else {
                $userId = $user->create($username, $email, $password, $fullName);
                
                $adminRole = $role->getBySlug('admin');
                if ($adminRole) {
                    $role->assignToUser($userId, $adminRole['id'], $userId);
                    $success = 'Техническая учетная запись администратора успешно создана!';
                    $logger->info("Admin account created", ['user_id' => $userId, 'username' => $username]);
                } else {
                    $error = 'Роль администратора не найдена в системе';
                }
            }
        } catch (Exception $e) {
            $error = 'Ошибка при создании администратора: ' . $e->getMessage();
            $logger->error("Failed to create admin", ['error' => $e->getMessage()]);
        }
    }
}

$adminExists = false;
try {
    $user = new User($db, $logger);
    $adminUser = $user->getByUsername('admin');
    if ($adminUser) {
        $role = new Role($db, $logger);
        $userRoles = $role->getUserRoles($adminUser['id']);
        foreach ($userRoles as $ur) {
            if ($ur['slug'] === 'admin') {
                $adminExists = true;
                break;
            }
        }
    }
} catch (Exception $e) {
    $logger->error("Failed to check admin existence", ['error' => $e->getMessage()]);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Создание администратора</title>
    <link rel="stylesheet" href="assets/css/auth.css">
    <style>
        .info-box {
            background: #e3f2fd;
            border: 1px solid #2196f3;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .info-box h3 {
            margin-top: 0;
            color: #1976d2;
        }
        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .warning-box h3 {
            margin-top: 0;
            color: #f57c00;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-box">
            <div class="auth-header">
                <h1>Создание технической учетной записи администратора</h1>
            </div>
            
            <?php if ($adminExists): ?>
                <div class="warning-box">
                    <h3>⚠️ Внимание!</h3>
                    <p>Администратор с именем "admin" уже существует в системе.</p>
                    <p>Если вы хотите создать нового администратора, используйте другое имя пользователя.</p>
                </div>
            <?php else: ?>
                <div class="info-box">
                    <h3>ℹ️ Информация</h3>
                    <p>Эта страница предназначена для создания технической учетной записи администратора при первой установке системы.</p>
                    <p><strong>Администратор имеет полный доступ ко всем функциям системы:</strong></p>
                    <ul>
                        <li>Создание и управление пользователями (менеджерами и сотрудниками)</li>
                        <li>Назначение ролей</li>
                        <li>Просмотр и редактирование всех данных</li>
                        <li>Управление расписанием</li>
                        <li>Доступ ко всем модулям системы</li>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($success); ?>
                    <p style="margin-top: 10px;">
                        <a href="login.php" class="btn btn-primary">Перейти к входу</a>
                    </p>
                </div>
            <?php endif; ?>
            
            <?php if (!$success): ?>
                <form method="POST" action="create_admin.php" class="auth-form">
                    <div class="form-group">
                        <label for="username">Имя пользователя *</label>
                        <input type="text" id="username" name="username" required 
                               value="<?php echo htmlspecialchars($_POST['username'] ?? 'admin'); ?>"
                               <?php echo $adminExists ? 'readonly' : ''; ?>>
                        <?php if ($adminExists): ?>
                            <small style="color: #f57c00;">Измените имя пользователя, так как "admin" уже занято</small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" required 
                               value="<?php echo htmlspecialchars($_POST['email'] ?? 'admin@system.local'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="full_name">Полное имя *</label>
                        <input type="text" id="full_name" name="full_name" required 
                               value="<?php echo htmlspecialchars($_POST['full_name'] ?? 'Системный администратор'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Пароль *</label>
                        <input type="password" id="password" name="password" required minlength="6">
                        <small>Минимум 6 символов</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="password_confirm">Подтверждение пароля *</label>
                        <input type="password" id="password_confirm" name="password_confirm" required minlength="6">
                    </div>
                    
                    <button type="submit" class="btn btn-primary">Создать администратора</button>
                </form>
            <?php endif; ?>
            
            <div class="auth-footer">
                <p><a href="login.php">Вернуться к входу</a></p>
            </div>
        </div>
    </div>
</body>
</html>

