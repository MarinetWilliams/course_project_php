<?php
if (!isset($auth) || !$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);
$isAdmin = $auth->hasPermission('system.manage');
$hasManyMenuItems = $auth->hasPermission('users.view') || $auth->hasPermission('roles.view') || $auth->hasPermission('reports.view') || $auth->hasPermission('groups.view') || $auth->hasPermission('worktime.manage_schedule');
?>
<header class="header <?php echo ($isAdmin || $hasManyMenuItems) ? 'admin-header' : ''; ?>">
    <div class="container">
        <div class="header-content">
            <div class="logo">
                <h1>Учет рабочего времени</h1>
            </div>
            <button class="burger-menu" id="burgerMenu" onclick="toggleMenu()" aria-label="Меню">
                <span></span>
                <span></span>
                <span></span>
            </button>
            <nav class="nav" id="mainNav">
                <a href="landing.php" class="nav-link <?php echo ($currentPage === 'landing.php') ? 'active' : ''; ?>">Главная</a>
                <a href="dashboard.php" class="nav-link <?php echo ($currentPage === 'dashboard.php') ? 'active' : ''; ?>">Дашборд</a>
                <?php if ($auth->hasPermission('users.view')): ?>
                    <a href="employees.php" class="nav-link <?php echo ($currentPage === 'employees.php') ? 'active' : ''; ?>">Сотрудники</a>
                <?php endif; ?>
                <?php if ($auth->hasPermission('roles.view')): ?>
                    <a href="roles.php" class="nav-link <?php echo ($currentPage === 'roles.php') ? 'active' : ''; ?>">Роли</a>
                <?php endif; ?>
                <a href="activities.php" class="nav-link <?php echo ($currentPage === 'activities.php') ? 'active' : ''; ?>">Списание времени</a>
                <a href="tasks.php" class="nav-link <?php echo ($currentPage === 'tasks.php') ? 'active' : ''; ?>">Задачи</a>
                <?php if ($auth->hasPermission('worktime.view') || $auth->hasPermission('worktime.view_all')): ?>
                    <a href="worktime.php" class="nav-link <?php echo ($currentPage === 'worktime.php') ? 'active' : ''; ?>">Рабочее время</a>
                <?php endif; ?>
                <?php if ($auth->hasPermission('reports.view')): ?>
                    <a href="reports.php" class="nav-link <?php echo ($currentPage === 'reports.php') ? 'active' : ''; ?>">Отчеты</a>
                <?php endif; ?>
                <?php if ($auth->hasPermission('groups.view')): ?>
                    <a href="groups.php" class="nav-link <?php echo ($currentPage === 'groups.php') ? 'active' : ''; ?>">Группы</a>
                <?php endif; ?>
                <?php if ($auth->hasPermission('worktime.manage_schedule')): ?>
                    <a href="schedule.php" class="nav-link <?php echo ($currentPage === 'schedule.php') ? 'active' : ''; ?>">Расписание</a>
                <?php endif; ?>
                <a href="profile.php" class="nav-link <?php echo ($currentPage === 'profile.php') ? 'active' : ''; ?>">Профиль</a>
                <a href="process_logout.php" class="nav-link">Выход</a>
            </nav>
        </div>
    </div>
</header>
<script src="assets/js/header.js"></script>

