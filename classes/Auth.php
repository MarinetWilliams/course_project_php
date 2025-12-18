<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/User.php';
require_once __DIR__ . '/JWT.php';
require_once __DIR__ . '/Role.php';
require_once __DIR__ . '/WorkSession.php';
require_once __DIR__ . '/Logger.php';

class Auth {
    private $db;
    private $user;
    private $jwt;
    private $role;
    private $logger;
    private $currentUser = null;
    private $currentToken = null;
    
    public function __construct($db, $logger = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
        $this->user = new User($db, $this->logger);
        $this->jwt = new JWT($db, $this->logger);
        $this->role = new Role($db, $this->logger);
    }
    
    public function login($username, $password) {
        $this->logger->info("Login attempt", ['username' => $username]);
        
        $user = $this->user->getByUsername($username);
        
        if (!$user) {
            $this->logger->warning("Login failed: user not found", ['username' => $username]);
            return ['success' => false, 'message' => 'Неверное имя пользователя или пароль'];
        }
        
        if ($user['status'] !== 'active') {
            $this->logger->warning("Login failed: user inactive", ['user_id' => $user['id']]);
            return ['success' => false, 'message' => 'Аккаунт неактивен'];
        }
        
        if (!$this->user->verifyPassword($password, $user['password_hash'])) {
            $this->logger->warning("Login failed: invalid password", ['user_id' => $user['id']]);
            return ['success' => false, 'message' => 'Неверное имя пользователя или пароль'];
        }
        
        $tokens = $this->jwt->generateToken($user['id']);
        $tokenId = $this->getTokenId($tokens['access_token']);
        
        
        $workSession = new WorkSession($this->db, $this->logger);
        $workSession->start($user['id'], $tokenId);
        
        $this->logger->info("Login successful", ['user_id' => $user['id']]);
        
        return [
            'success' => true,
            'tokens' => $tokens,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'full_name' => $user['full_name']
            ]
        ];
    }
    
    public function register($username, $email, $password, $fullName) {
        $this->logger->info("Registration attempt", ['username' => $username, 'email' => $email]);
        
        if ($this->user->getByUsername($username)) {
            $this->logger->warning("Registration failed: username exists", ['username' => $username]);
            return ['success' => false, 'message' => 'Имя пользователя уже занято'];
        }
        
        if ($this->user->getByEmail($email)) {
            $this->logger->warning("Registration failed: email exists", ['email' => $email]);
            return ['success' => false, 'message' => 'Email уже зарегистрирован'];
        }
        
        if (strlen($password) < 6) {
            $this->logger->warning("Registration failed: weak password");
            return ['success' => false, 'message' => 'Пароль должен содержать минимум 6 символов'];
        }
        
        try {
            $userId = $this->user->create($username, $email, $password, $fullName);
            
            $employeeRole = $this->role->getBySlug('employee');
            if ($employeeRole) {
                $this->role->assignToUser($userId, $employeeRole['id']);
            }
            
            $this->logger->info("Registration successful", ['user_id' => $userId]);
            
            return [
                'success' => true,
                'message' => 'Регистрация успешна. Вы можете войти в систему.',
                'user_id' => $userId
            ];
        } catch (Exception $e) {
            $this->logger->error("Registration failed", ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => 'Ошибка при регистрации. Попробуйте позже.'];
        }
    }
    
    public function logout($token = null) {
        if (!$token) {
            $token = $this->getTokenFromRequest();
        }
        
        if (!$token) {
            return ['success' => false, 'message' => 'Токен не найден'];
        }
        
        $payload = $this->jwt->verifyToken($token);
        if (!$payload) {
            return ['success' => false, 'message' => 'Недействительный токен'];
        }
        
        $userId = $payload['user_id'];
        $this->logger->info("Logout attempt", ['user_id' => $userId]);
        
        $this->jwt->revokeToken($token);
        
        $workSession = new WorkSession($this->db, $this->logger);
        $tokenId = $this->getTokenId($token);
        $activeWorkSession = $workSession->getActiveByUserId($userId);
        if ($activeWorkSession) {
            $workSession->end($activeWorkSession['id']);
        }
        
        
        $this->logger->info("Logout successful", ['user_id' => $userId]);
        
        return ['success' => true, 'message' => 'Выход выполнен успешно'];
    }
    
    public function authenticate($token = null) {
        try {
            if (!$token) {
                $token = $this->getTokenFromRequest();
            }
            
            if (!$token) {
                $this->logger->debug("Authentication failed: no token");
                return false;
            }
            
            $payload = $this->jwt->verifyToken($token);
            if (!$payload) {
                $this->logger->warning("Authentication failed: invalid token");
                
                $tokenHash = hash('sha256', $token);
                $tokenData = $this->jwt->getTokenByHash($tokenHash);
                if ($tokenData && !$tokenData['is_revoked']) {
                    $expiresAt = strtotime($tokenData['expires_at']);
                    if ($expiresAt && $expiresAt < time()) {
                        $userId = $tokenData['user_id'];
                        $this->logger->info("Token expired, ending work session", ['user_id' => $userId]);
                        
                        $workSession = new WorkSession($this->db, $this->logger);
                        $activeWorkSession = $workSession->getActiveByUserId($userId);
                        if ($activeWorkSession) {
                            $workSession->end($activeWorkSession['id']);
                        }
                    }
                }
                
                return false;
            }
            
            $this->currentToken = $token;
            $this->currentUser = $this->user->getById($payload['user_id']);
            
            if ($this->currentUser === false) {
                $this->logger->warning("Authentication failed: user not found", ['user_id' => $payload['user_id']]);
                return false;
            }
            
            if ($this->currentUser['status'] !== 'active') {
                $this->logger->warning("Authentication failed: user inactive", ['user_id' => $this->currentUser['id']]);
                return false;
            }
            
            $this->logger->debug("Authentication successful", ['user_id' => $this->currentUser['id']]);
            return true;
        } catch (Exception $e) {
            $this->logger->error("Authentication error", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }
    
    public function isAuthenticated() {
        if ($this->currentUser !== null) {
            return $this->currentUser !== false;
        }
        
        return $this->authenticate();
    }
    
    public function getCurrentUser() {
        if (!$this->isAuthenticated()) {
            return null;
        }
        
        return $this->currentUser;
    }
    
    public function getCurrentToken() {
        return $this->currentToken;
    }
    
    public function requireAuth() {
        if (!$this->isAuthenticated()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Требуется авторизация']);
            exit;
        }
    }
    
    public function requirePermission($permissionSlug) {
        $this->requireAuth();
        
        $userId = $this->currentUser['id'];
        
        if (!$this->role->hasPermission($userId, $permissionSlug)) {
            $this->logger->warning("Permission denied", [
                'user_id' => $userId,
                'permission' => $permissionSlug
            ]);
            
            
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Доступ запрещен']);
            exit;
        }
        
        return true;
    }
    
    public function hasPermission($permissionSlug) {
        if (!$this->isAuthenticated()) {
            return false;
        }
        
        return $this->role->hasPermission($this->currentUser['id'], $permissionSlug);
    }
    
    public function getUserPermissions() {
        try {
            if (!$this->isAuthenticated()) {
                return [];
            }
            
            return $this->role->getUserPermissions($this->currentUser['id']);
        } catch (Exception $e) {
            $this->logger->error("Failed to get user permissions", [
                'user_id' => $this->currentUser['id'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return [];
        }
    }
    
    public function getUserRoles() {
        try {
            if (!$this->isAuthenticated()) {
                return [];
            }
            
            return $this->role->getUserRoles($this->currentUser['id']);
        } catch (Exception $e) {
            $this->logger->error("Failed to get user roles", [
                'user_id' => $this->currentUser['id'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return [];
        }
    }
    
    public function refreshToken($refreshToken) {
        $tokens = $this->jwt->refreshToken($refreshToken);
        
        if ($tokens) {
            $this->logger->info("Token refreshed", ['user_id' => $tokens['user_id'] ?? 'unknown']);
            return ['success' => true, 'tokens' => $tokens];
        }
        
        return ['success' => false, 'message' => 'Недействительный refresh token'];
    }
    
    private function getTokenFromRequest() {
        $headers = getallheaders();
        
        if (isset($headers['Authorization'])) {
            $authHeader = $headers['Authorization'];
            if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                return $matches[1];
            }
        }
        
        if (isset($_COOKIE['access_token'])) {
            return $_COOKIE['access_token'];
        }
        
        if (isset($_GET['token'])) {
            return $_GET['token'];
        }
        
        return null;
    }
    
    private function getTokenId($token) {
        if (!$token) {
            return null;
        }
        
        $tokenHash = hash('sha256', $token);
        $sql = "SELECT id FROM jwt_tokens WHERE token_hash = ? LIMIT 1";
        $result = $this->db->fetchOne($sql, [$tokenHash]);
        
        return $result ? $result['id'] : null;
    }
}
