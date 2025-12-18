<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Logger.php';

class JWT {
    private $db;
    private $logger;
    private $secretKey;
    private $algorithm = 'HS256';
    private $accessTokenExpiry = 3600;
    private $refreshTokenExpiry = 604800;
    
    public function __construct($db, $logger = null, $secretKey = null) {
        $this->db = $db;
        $this->logger = $logger ?? new Logger($db->getConnection());
        $this->secretKey = $secretKey ?? $this->getSecretKey();
    }
    
    private function getSecretKey() {
        $keyFile = __DIR__ . '/../config/jwt_secret.key';
        if (file_exists($keyFile)) {
            return file_get_contents($keyFile);
        }
        
        $key = bin2hex(random_bytes(32));
        if (!is_dir(__DIR__ . '/../config')) {
            mkdir(__DIR__ . '/../config', 0755, true);
        }
        file_put_contents($keyFile, $key);
        return $key;
    }
    
    public function generateToken($userId, $payload = []) {
        $this->logger->debug("Generating JWT token", ['user_id' => $userId]);
        
        $header = [
            'typ' => 'JWT',
            'alg' => $this->algorithm
        ];
        
        $now = time();
        $payload['user_id'] = $userId;
        $payload['iat'] = $now;
        $payload['exp'] = $now + $this->accessTokenExpiry;
        $payload['jti'] = bin2hex(random_bytes(16));
        
        $headerEncoded = $this->base64UrlEncode(json_encode($header));
        $payloadEncoded = $this->base64UrlEncode(json_encode($payload));
        $signature = $this->sign($headerEncoded . '.' . $payloadEncoded);
        
        $token = $headerEncoded . '.' . $payloadEncoded . '.' . $signature;
        
        $refreshToken = bin2hex(random_bytes(32));
        $refreshTokenHash = hash('sha256', $refreshToken);
        $tokenHash = hash('sha256', $token);
        
        $this->storeToken($userId, $tokenHash, $refreshTokenHash, $payload['exp'], $now + $this->refreshTokenExpiry);
        
        $this->logger->info("JWT token generated", ['user_id' => $userId, 'token_id' => $payload['jti']]);
        
        return [
            'access_token' => $token,
            'refresh_token' => $refreshToken,
            'expires_in' => $this->accessTokenExpiry
        ];
    }
    
    public function verifyToken($token) {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            $this->logger->warning("Invalid JWT format");
            return false;
        }
        
        list($headerEncoded, $payloadEncoded, $signature) = $parts;
        
        $expectedSignature = $this->sign($headerEncoded . '.' . $payloadEncoded);
        if (!hash_equals($expectedSignature, $signature)) {
            $this->logger->warning("Invalid JWT signature");
            return false;
        }
        
        $payload = json_decode($this->base64UrlDecode($payloadEncoded), true);
        
        if (!$payload || !isset($payload['exp']) || $payload['exp'] < time()) {
            $this->logger->warning("JWT token expired");
            return false;
        }
        
        $tokenHash = hash('sha256', $token);
        $tokenData = $this->getTokenByHash($tokenHash);
        
        if (!$tokenData || $tokenData['is_revoked'] || strtotime($tokenData['expires_at']) < time()) {
            $this->logger->warning("JWT token revoked or expired in DB");
            return false;
        }
        
        return $payload;
    }
    
    public function refreshToken($refreshToken) {
        $refreshTokenHash = hash('sha256', $refreshToken);
        $tokenData = $this->getTokenByRefreshHash($refreshTokenHash);
        
        if (!$tokenData || $tokenData['is_revoked'] || strtotime($tokenData['refresh_expires_at']) < time()) {
            $this->logger->warning("Refresh token invalid or expired");
            return false;
        }
        
        $this->revokeToken($tokenData['token_hash']);
        
        return $this->generateToken($tokenData['user_id']);
    }
    
    public function revokeToken($token) {
        $tokenHash = hash('sha256', $token);
        $this->logger->info("Revoking JWT token", ['token_hash' => substr($tokenHash, 0, 10)]);
        
        $sql = "UPDATE jwt_tokens SET is_revoked = 1 WHERE token_hash = ? OR refresh_token_hash = ?";
        $this->db->execute($sql, [$tokenHash, $tokenHash]);
        
        return true;
    }
    
    public function revokeAllUserTokens($userId) {
        $this->logger->warning("Revoking all user tokens", ['user_id' => $userId]);
        
        $sql = "UPDATE jwt_tokens SET is_revoked = 1 WHERE user_id = ? AND is_revoked = 0";
        $this->db->execute($sql, [$userId]);
        
        return true;
    }
    
    private function storeToken($userId, $tokenHash, $refreshTokenHash, $expiresAt, $refreshExpiresAt) {
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        $sql = "INSERT INTO jwt_tokens (user_id, token_hash, refresh_token_hash, ip_address, user_agent, expires_at, refresh_expires_at) 
                VALUES (?, ?, ?, ?, ?, FROM_UNIXTIME(?), FROM_UNIXTIME(?))";
        $this->db->execute($sql, [$userId, $tokenHash, $refreshTokenHash, $ipAddress, $userAgent, $expiresAt, $refreshExpiresAt]);
    }
    
    public function getTokenByHash($tokenHash) {
        $sql = "SELECT * FROM jwt_tokens WHERE token_hash = ? LIMIT 1";
        return $this->db->fetchOne($sql, [$tokenHash]);
    }
    
    private function getTokenByRefreshHash($refreshTokenHash) {
        $sql = "SELECT * FROM jwt_tokens WHERE refresh_token_hash = ? LIMIT 1";
        return $this->db->fetchOne($sql, [$refreshTokenHash]);
    }
    
    private function sign($data) {
        return $this->base64UrlEncode(hash_hmac('sha256', $data, $this->secretKey, true));
    }
    
    private function base64UrlEncode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    private function base64UrlDecode($data) {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}

