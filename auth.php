<?php
// /includes/auth.php
if (!defined('PERMITTED')) {
    die('Доступ заборонено');
}

require_once SITE_ROOT . '/includes/config.php';
require_once SITE_ROOT . '/includes/database.php';

class Auth {
    private $db;

    public function __construct() {
        global $db;
        $this->db = $db;
    }

    // Реєстрація користувача
    public function register($email, $password, $role = 'master') {
        // Валідація email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Некоректний email'];
        }

        // Перевірка наявності email
        $existing = $this->db->getRow("SELECT id FROM users WHERE email = ?", [$email]);
        if ($existing) {
            return ['success' => false, 'message' => 'Користувач з таким email вже існує'];
        }

        // Хешування пароля
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        // Вставка користувача
        $sql = "INSERT INTO users (email, password_hash, role, is_active, created_at) 
                VALUES (?, ?, ?, 1, NOW())";
        
        try {
            $this->db->query($sql, [$email, $password_hash, $role]);
            $user_id = $this->db->lastInsertId();
            
            // Створення профілю в залежності від ролі
            if ($role == 'master') {
                $this->db->query("INSERT INTO profiles_master (user_id, status) VALUES (?, 'draft')", [$user_id]);
            } elseif ($role == 'studio') {
                $this->db->query("INSERT INTO profiles_studio (user_id, status) VALUES (?, 'draft')", [$user_id]);
            }

            return ['success' => true, 'message' => 'Реєстрація успішна'];
        } catch (Exception $e) {
            error_log("Помилка реєстрації: " . $e->getMessage());
            return ['success' => false, 'message' => 'Помилка бази даних'];
        }
    }

    // Авторизація
    public function login($email, $password) {
        $sql = "SELECT id, email, password_hash, role, is_active FROM users WHERE email = ?";
        $user = $this->db->getRow($sql, [$email]);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Невірний email або пароль'];
        }

        if ($user['is_active'] != 1) {
            return ['success' => false, 'message' => 'Обліковий запис деактивовано'];
        }

        // Створення сесії
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['logged_in'] = true;

        // Логування входу
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $this->db->query(
            "INSERT INTO user_logs (user_id, action, ip_address, user_agent) VALUES (?, 'login', ?, ?)",
            [$user['id'], $ip, $_SERVER['HTTP_USER_AGENT'] ?? '']
        );

        return ['success' => true, 'role' => $user['role']];
    }

    // Перевірка авторизації
    public static function check() {
        return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
    }

    // Перевірка ролі
    public static function hasRole($requiredRole) {
        if (!self::check()) return false;
        return $_SESSION['user_role'] === $requiredRole;
    }

    // Отримання поточного користувача
    public static function getUser() {
        if (!self::check()) return null;
        
        global $db;
        $sql = "SELECT u.*, 
                       pm.full_name as master_name, pm.status as master_status,
                       ps.studio_name, ps.status as studio_status
                FROM users u
                LEFT JOIN profiles_master pm ON u.id = pm.user_id AND u.role = 'master'
                LEFT JOIN profiles_studio ps ON u.id = ps.user_id AND u.role = 'studio'
                WHERE u.id = ?";
        
        return $db->getRow($sql, [$_SESSION['user_id']]);
    }

    // Вихід
    public function logout() {
        if (self::check()) {
            // Логування виходу
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $this->db->query(
                "INSERT INTO user_logs (user_id, action, ip_address, user_agent) VALUES (?, 'logout', ?, ?)",
                [$_SESSION['user_id'], $ip, $_SERVER['HTTP_USER_AGENT'] ?? '']
            );
        }
        
        session_unset();
        session_destroy();
        return true;
    }
}

// Ініціалізація об'єкта Auth
$auth = new Auth();
?> 