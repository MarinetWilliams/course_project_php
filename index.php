<?php
require_once 'init.php';

if ($auth->isAuthenticated()) {
    header('Location: dashboard.php');
    exit;
} else {
    header('Location: landing.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Главная - Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/auth.css">
    <style>
        .dashboard {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .logout-btn {
            padding: 10px 20px;
            background: #f44336;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            transition: background 0.3s;
        }
        .logout-btn:hover {
            background: #d32f2f;
        }
        .content {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>
<body style="background: #f5f5f5; min-height: 100vh; padding: 20px;">
    <div class="dashboard">
        <div class="header">
            <div class="user-info">
                <h1>Добро пожаловать, <?php echo htmlspecialchars($currentUser['full_name']); ?>!</h1>
                <span style="color: #666;">(<?php echo htmlspecialchars($currentUser['role']); ?>)</span>
            </div>
            <a href="process_logout.php" class="logout-btn">Выйти</a>
        </div>
        
        <div class="content">
            <h2>Панель управления</h2>
            <p>Вы успешно авторизованы в системе отслеживания сотрудников.</p>
            <p><strong>Имя пользователя:</strong> <?php echo htmlspecialchars($currentUser['username']); ?></p>
            <p><strong>Email:</strong> <?php echo htmlspecialchars($currentUser['email']); ?></p>
            <p><strong>Роль:</strong> <?php echo htmlspecialchars($currentUser['role']); ?></p>
        </div>
    </div>
</body>
</html>

