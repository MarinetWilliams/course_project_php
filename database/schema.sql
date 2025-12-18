CREATE DATABASE IF NOT EXISTS employee_tracking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE employee_tracking;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    expected_hours_per_day DECIMAL(4,2) DEFAULT 8.00 COMMENT 'Ожидаемые часы работы в день',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    description TEXT,
    module VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_slug (slug),
    INDEX idx_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    description TEXT,
    is_system BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_slug (slug),
    INDEX idx_is_system (is_system)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
    UNIQUE KEY unique_role_permission (role_id, permission_id),
    INDEX idx_role_id (role_id),
    INDEX idx_permission_id (permission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    role_id INT NOT NULL,
    assigned_by INT,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_user_role (user_id, role_id),
    INDEX idx_user_id (user_id),
    INDEX idx_role_id (role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jwt_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) UNIQUE NOT NULL,
    refresh_token_hash VARCHAR(255) UNIQUE,
    ip_address VARCHAR(45),
    user_agent TEXT,
    expires_at TIMESTAMP NOT NULL,
    refresh_expires_at TIMESTAMP NULL DEFAULT NULL,
    is_revoked BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_token_hash (token_hash),
    INDEX idx_refresh_token_hash (refresh_token_hash),
    INDEX idx_expires_at (expires_at),
    INDEX idx_is_revoked (is_revoked)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    assigned_to INT,
    assigned_by INT,
    status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    due_date DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_status (status),
    INDEX idx_due_date (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS task_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    user_id INT NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_task_id (task_id),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    user_id INT NOT NULL,
    activity_type ENUM('development', 'testing', 'meeting', 'documentation', 'code_review', 'debugging', 'research', 'other') NOT NULL,
    time_spent INT NOT NULL COMMENT 'Время в секундах',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_task_id (task_id),
    INDEX idx_user_id (user_id),
    INDEX idx_activity_type (activity_type),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS screenshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_id INT,
    file_path VARCHAR(500) NOT NULL,
    file_size INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (token_id) REFERENCES jwt_tokens(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_token_id (token_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS work_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_id INT,
    start_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    end_time TIMESTAMP NULL,
    total_time INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (token_id) REFERENCES jwt_tokens(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_token_id (token_id),
    INDEX idx_is_active (is_active),
    INDEX idx_start_time (start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_id INT NOT NULL,
    user_id INT NOT NULL,
    added_by INT,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_group_user (group_id, user_id),
    UNIQUE KEY unique_user_id (user_id),
    INDEX idx_group_id (group_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS work_schedule (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    date DATE NOT NULL,
    expected_hours DECIMAL(4,2) DEFAULT 8.00 COMMENT 'Ожидаемые часы работы',
    is_working_day BOOLEAN DEFAULT TRUE COMMENT 'Рабочий день (true) или выходной (false)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_date (user_id, date),
    INDEX idx_user_id (user_id),
    INDEX idx_date (date),
    INDEX idx_is_working_day (is_working_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    log_level ENUM('debug', 'info', 'warning', 'error', 'critical') DEFAULT 'info',
    message TEXT NOT NULL,
    context TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_log_level (log_level),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (name, slug, description, module) VALUES
('Просмотр пользователей', 'users.view', 'Просмотр списка пользователей', 'users'),
('Создание пользователей', 'users.create', 'Создание новых пользователей', 'users'),
('Редактирование пользователей', 'users.edit', 'Редактирование данных пользователей', 'users'),
('Удаление пользователей', 'users.delete', 'Удаление пользователей', 'users'),
('Назначение ролей', 'users.assign_roles', 'Назначение ролей пользователям', 'users'),
('Просмотр ролей', 'roles.view', 'Просмотр списка ролей', 'roles'),
('Создание ролей', 'roles.create', 'Создание новых ролей', 'roles'),
('Редактирование ролей', 'roles.edit', 'Редактирование ролей', 'roles'),
('Удаление ролей', 'roles.delete', 'Удаление ролей', 'roles'),
('Управление пермишенами', 'roles.manage_permissions', 'Добавление и удаление пермишенов из ролей', 'roles'),
('Просмотр активности', 'activities.view', 'Просмотр активности пользователей', 'activities'),
('Просмотр всех активностей', 'activities.view_all', 'Просмотр активности всех пользователей', 'activities'),
('Создание активностей', 'activities.create', 'Создание активностей (списаний времени)', 'activities'),
('Редактирование активностей', 'activities.edit', 'Редактирование активностей', 'activities'),
('Удаление активностей', 'activities.delete', 'Удаление активностей', 'activities'),
('Создание задач', 'tasks.create', 'Создание задач', 'tasks'),
('Просмотр задач', 'tasks.view', 'Просмотр задач', 'tasks'),
('Просмотр всех задач', 'tasks.view_all', 'Просмотр всех задач', 'tasks'),
('Редактирование задач', 'tasks.edit', 'Редактирование задач', 'tasks'),
('Удаление задач', 'tasks.delete', 'Удаление задач', 'tasks'),
('Просмотр рабочего времени', 'worktime.view', 'Просмотр рабочего времени', 'worktime'),
('Просмотр всего рабочего времени', 'worktime.view_all', 'Просмотр рабочего времени всех пользователей', 'worktime'),
('Управление расписанием', 'worktime.manage_schedule', 'Управление расписанием сотрудников', 'worktime'),
('Просмотр отчетов', 'reports.view', 'Просмотр отчетов', 'reports'),
('Управление группами', 'groups.view', 'Просмотр групп сотрудников', 'groups'),
('Создание групп', 'groups.create', 'Создание групп сотрудников', 'groups'),
('Редактирование групп', 'groups.edit', 'Редактирование групп сотрудников', 'groups'),
('Удаление групп', 'groups.delete', 'Удаление групп сотрудников', 'groups'),
('Управление системой', 'system.manage', 'Полное управление системой', 'system')
ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), module=VALUES(module);

INSERT INTO roles (name, slug, description, is_system) VALUES
('Администратор', 'admin', 'Полный доступ ко всем функциям системы', TRUE),
('Менеджер', 'manager', 'Управление сотрудниками и просмотр отчетов', TRUE),
('Сотрудник', 'employee', 'Базовый доступ для работы', TRUE)
ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), is_system=VALUES(is_system);

INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions
ON DUPLICATE KEY UPDATE role_id=VALUES(role_id), permission_id=VALUES(permission_id);

INSERT INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE slug IN (
    'users.view', 'users.create', 'users.edit', 'users.assign_roles',
    'activities.view_all', 'activities.edit', 'activities.delete', 'tasks.view_all', 'tasks.create', 'tasks.edit',
    'worktime.view_all', 'worktime.manage_schedule', 'reports.view',
    'groups.view', 'groups.create', 'groups.edit', 'groups.delete'
)
ON DUPLICATE KEY UPDATE role_id=VALUES(role_id), permission_id=VALUES(permission_id);

INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE slug IN (
    'activities.view', 'activities.create', 'tasks.view', 'tasks.create', 'worktime.view'
)
ON DUPLICATE KEY UPDATE role_id=VALUES(role_id), permission_id=VALUES(permission_id);

-- Создание технической учетной записи администратора
-- ВАЖНО: Используйте скрипт create_admin.php для создания администратора с безопасным паролем
-- Или создайте администратора вручную через SQL с хэшем пароля, сгенерированным функцией password_hash()
-- 
-- Пример SQL для создания администратора (замените HASH_PASSWORD на реальный хэш):
-- INSERT INTO users (username, email, password_hash, full_name, status, expected_hours_per_day) VALUES
-- ('admin', 'admin@system.local', 'HASH_PASSWORD', 'Системный администратор', 'active', 8.00);
-- 
-- INSERT INTO user_roles (user_id, role_id, assigned_by)
-- SELECT u.id, r.id, u.id
-- FROM users u, roles r
-- WHERE u.username = 'admin' AND r.slug = 'admin';

-- Создание технической учетной записи администратора
-- Пароль по умолчанию: admin123 (рекомендуется изменить после первого входа)
INSERT INTO users (username, email, password_hash, full_name, status, expected_hours_per_day) VALUES
('admin', 'admin@system.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Системный администратор', 'active', 8.00)
ON DUPLICATE KEY UPDATE username = username;

-- Назначение роли администратора технической учетной записи
INSERT INTO user_roles (user_id, role_id, assigned_by)
SELECT u.id, r.id, u.id
FROM users u, roles r
WHERE u.username = 'admin' AND r.slug = 'admin'
ON DUPLICATE KEY UPDATE user_id = user_id;
