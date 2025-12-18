<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
date_default_timezone_set('Europe/Moscow');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/Logger.php';
require_once __DIR__ . '/classes/User.php';
require_once __DIR__ . '/classes/JWT.php';
require_once __DIR__ . '/classes/Role.php';
require_once __DIR__ . '/classes/Permission.php';
require_once __DIR__ . '/classes/Activity.php';
require_once __DIR__ . '/classes/WorkSession.php';
require_once __DIR__ . '/classes/Task.php';
require_once __DIR__ . '/classes/TaskComment.php';
require_once __DIR__ . '/classes/WorkSchedule.php';
require_once __DIR__ . '/classes/Group.php';
require_once __DIR__ . '/classes/Auth.php';

try {
    $dbConfig = require __DIR__ . '/config/database.php';
    $db = new Database($dbConfig);
    $logger = new Logger($db->getConnection());
    $auth = new Auth($db, $logger);
    
    $auth->authenticate();
} catch (Exception $e) {
    $errorLog = new Logger();
    $errorLog->critical("Init fatal error", [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);
    
    if (php_sapi_name() !== 'cli') {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        die('Внутренняя ошибка сервера. Пожалуйста, попробуйте позже.');
    }
    throw $e;
}

