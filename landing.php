<?php
require_once 'init.php';

$isAuthenticated = $auth->isAuthenticated();
$currentUser = $isAuthenticated ? $auth->getCurrentUser() : null;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Система учета рабочего времени удаленных сотрудников</title>
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/footer.css">
</head>
<body>
    <header class="header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1>Учет рабочего времени</h1>
                </div>
                <nav class="nav">
                    <?php if ($isAuthenticated): ?>
                        <a href="dashboard.php" class="nav-link">Панель управления</a>
                        <a href="process_logout.php" class="btn btn-outline">Выйти</a>
                    <?php else: ?>
                        <a href="login.php" class="nav-link">Вход</a>
                        <a href="register.php" class="btn btn-primary">Регистрация</a>
                    <?php endif; ?>
                </nav>
            </div>
        </div>
    </header>

    <main>
        <section class="hero">
            <div class="container">
                <div class="hero-content">
                    <h2 class="hero-title">Система учета рабочего времени удаленных сотрудников</h2>
                    <p class="hero-description">Эффективное управление удаленной командой с полным контролем активности и производительности</p>
                    <?php if (!$isAuthenticated): ?>
                        <div class="hero-buttons">
                            <a href="register.php" class="btn btn-primary btn-large">Начать работу</a>
                            <a href="login.php" class="btn btn-secondary btn-large">Войти</a>
                        </div>
                    <?php else: ?>
                        <div class="hero-buttons">
                            <a href="dashboard.php" class="btn btn-primary btn-large">Перейти в панель</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="features">
            <div class="container">
                <h2 class="section-title">Основные модули системы</h2>
                <div class="modules-grid">
                    <div class="module-card">
                        <div class="module-icon">📊</div>
                        <h3 class="module-title">Панель управления</h3>
                        <p class="module-description">Централизованная панель с общей статистикой, активными сессиями и быстрым доступом к функциям</p>
                        <?php if ($isAuthenticated): ?>
                            <a href="dashboard.php" class="module-link">Открыть →</a>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>

                    <div class="module-card">
                        <div class="module-icon">👥</div>
                        <h3 class="module-title">Управление сотрудниками</h3>
                        <p class="module-description">Добавление, редактирование и управление учетными записями сотрудников, назначение ролей</p>
                        <?php if ($isAuthenticated && $auth->hasPermission('users.view')): ?>
                            <a href="employees.php" class="module-link">Открыть →</a>
                        <?php elseif ($isAuthenticated): ?>
                            <span class="module-link disabled">Недостаточно прав</span>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>

                    <div class="module-card">
                        <div class="module-icon">📈</div>
                        <h3 class="module-title">Списание времени</h3>
                        <p class="module-description">Учет рабочего времени по задачам с различными типами списания: разработка, тестирование, встречи и др.</p>
                        <?php if ($isAuthenticated): ?>
                            <a href="activities.php" class="module-link">Открыть →</a>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>

                    <div class="module-card">
                        <div class="module-icon">✅</div>
                        <h3 class="module-title">Задачи</h3>
                        <p class="module-description">Создание, назначение и отслеживание выполнения задач сотрудниками с приоритетами и сроками</p>
                        <?php if ($isAuthenticated): ?>
                            <a href="tasks.php" class="module-link">Открыть →</a>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>

                    <div class="module-card">
                        <div class="module-icon">⏱️</div>
                        <h3 class="module-title">Рабочее время</h3>
                        <p class="module-description">Учет и статистика рабочего времени сотрудников, анализ производительности и отчеты</p>
                        <?php if ($isAuthenticated): ?>
                            <a href="worktime.php" class="module-link">Открыть →</a>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>

                    <div class="module-card">
                        <div class="module-icon">📋</div>
                        <h3 class="module-title">Отчеты</h3>
                        <p class="module-description">Детальные отчеты по активности, рабочему времени, выполненным задачам с возможностью экспорта</p>
                        <?php if ($isAuthenticated && $auth->hasPermission('reports.view')): ?>
                            <a href="reports.php" class="module-link">Открыть →</a>
                        <?php elseif ($isAuthenticated): ?>
                            <span class="module-link disabled">Недостаточно прав</span>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>

                    <div class="module-card">
                        <div class="module-icon">⚙️</div>
                        <h3 class="module-title">Настройки профиля</h3>
                        <p class="module-description">Управление личными данными, изменение пароля и настройка параметров аккаунта</p>
                        <?php if ($isAuthenticated): ?>
                            <a href="profile.php" class="module-link">Открыть →</a>
                        <?php else: ?>
                            <span class="module-link disabled">Требуется авторизация</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="info">
            <div class="container">
                <div class="info-grid">
                    <div class="info-card">
                        <h3>Безопасность</h3>
                        <p>Защищенное хранение данных, шифрование паролей и контроль доступа на основе ролей</p>
                    </div>
                    <div class="info-card">
                        <h3>Аналитика</h3>
                        <p>Детальная статистика и аналитика работы сотрудников для принятия обоснованных решений</p>
                    </div>
                    <div class="info-card">
                        <h3>Удобство</h3>
                        <p>Интуитивный интерфейс, адаптивный дизайн и быстрый доступ ко всем функциям</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <?php include 'includes/footer.php'; ?>
</body>
</html>

