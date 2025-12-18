<?php
require_once 'init.php';

$token = $_COOKIE['access_token'] ?? null;
$result = $auth->logout($token);

setcookie('access_token', '', time() - 3600, '/');
setcookie('refresh_token', '', time() - 3600, '/');

if ($result['success']) {
    header('Location: login.php?message=logout_success');
} else {
    header('Location: landing.php?error=' . urlencode($result['message']));
}
exit;

