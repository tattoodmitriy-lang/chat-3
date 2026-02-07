<?php
// /includes/functions.php
// Заборона прямого доступу
if (!defined('PERMITTED')) {
    die('Доступ заборонено');
}

/**
 * Безпечний вивід тексту
 */
function e($text) {
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Перенаправлення з повідомленням про успіх/помилку
 */
function redirect($url, $message = null, $type = 'success') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header("Location: $url");
    exit();
}

/**
 * Показати flash-повідомлення
 */
function showFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $type = $_SESSION['flash_type'] ?? 'info';
        $message = $_SESSION['flash_message'];
        
        echo '<div class="alert alert-' . e($type) . ' alert-dismissible fade show" role="alert">';
        echo e($message);
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
        
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
    }
}

/**
 * Генерація унікального номера сертифіката
 * Формат: DS-XXXXXX (де X — цифра або велика літера)
 */
function generateCertificateNumber() {
    $prefix = 'DS-';
    $characters = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // Видалено I, O для уникнення плутанини
    $length = 6;
    
    do {
        $number = '';
        for ($i = 0; $i < $length; $i++) {
            $number .= $characters[rand(0, strlen($characters) - 1)];
        }
        $cert_number = $prefix . $number;
        
        // Перевірка на унікальність в базі
        global $db;
        $exists = $db->getRow("SELECT id FROM certificates WHERE certificate_number = ?", [$cert_number]);
    } while ($exists);
    
    return $cert_number;
}

/**
 * Перевірка формату email
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Логування дій (для безпеки екзамену)
 */
function logAction($userId, $action, $details = null) {
    global $db;
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // Створення hash пристрою для ідентифікації
    $deviceHash = hash('sha256', $ip . $userAgent);
    
    $db->query(
        "INSERT INTO user_logs (user_id, action, details, ip_address, user_agent, device_hash) 
         VALUES (?, ?, ?, ?, ?, ?)",
        [$userId, $action, $details, $ip, $userAgent, $deviceHash]
    );
}

/**
 * Форматування часу: секунди → хвилини:секунди
 */
function formatExamTime($seconds) {
    $minutes = floor($seconds / 60);
    $secs = $seconds % 60;
    return sprintf("%02d:%02d", $minutes, $secs);
}

/**
 * Отримати назву модуля за номером (для майстра)
 */
function getMasterModuleName($moduleNumber) {
    $modules = [
        1 => 'Санітарія та гігієна',
        2 => 'Стерильність, інструменти та матеріали',
        3 => 'Процедура татуювання',
        4 => 'Ризики, відповідальність та етика'
    ];
    return $modules[$moduleNumber] ?? 'Невідомий модуль';
}

/**
 * Отримати назву модуля за номером (для студії)
 */
function getStudioModuleName($moduleNumber) {
    $modules = [
        1 => 'Організація та управління студією',
        2 => 'Санітарні умови та контроль безпеки',
        3 => 'Персонал, відповідальність та документообіг',
        4 => 'Ризики, етика та взаємодія з клієнтами'
    ];
    return $modules[$moduleNumber] ?? 'Невідомий модуль';
}

/**
 * Перевірка дозволів для екзамену
 */
function canTakeExam($userId, $examType) {
    global $db;
    
    // Отримати профіль користувача
    if ($examType == 'master') {
        $profile = $db->getRow(
            "SELECT status, exam_attempts_left FROM profiles_master WHERE user_id = ?",
            [$userId]
        );
    } else {
        $profile = $db->getRow(
            "SELECT status, exam_attempts_left FROM profiles_studio WHERE user_id = ?",
            [$userId]
        );
    }
    
    if (!$profile) {
        return ['success' => false, 'message' => 'Профіль не знайдено'];
    }
    
    // Перевірка статусу
    if ($profile['status'] != 'approved') {
        return ['success' => false, 'message' => 'Заявка не підтверджена адміністратором'];
    }
    
    // Перевірка кількості спроб
    if ($profile['exam_attempts_left'] <= 0) {
        return ['success' => false, 'message' => 'Ліміт спроб вичерпано'];
    }
    
    // Перевірка активного екзамену
    $activeExam = $db->getRow(
        "SELECT id FROM exam_attempts 
         WHERE user_id = ? AND exam_type = ? AND time_finished IS NULL",
        [$userId, $examType]
    );
    
    if ($activeExam) {
        return ['success' => false, 'message' => 'У вас вже є активна спроба екзамену'];
    }
    
    return ['success' => true];
}

/**
 * Отримати акцентний колір з конфігурації
 */
function getAccentColor() {
    return defined('ACCENT_COLOR') ? ACCENT_COLOR : '#42947b';
}
?>