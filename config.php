<?php
// /includes/config.php
// Заборона прямого доступу
if (!defined('PERMITTED')) {
    die('Доступ заборонено');
}

// ===================== БАЗОВІ НАЛАШТУВАННЯ =====================
define('SITE_NAME', 'DERMASAFE');
define('SITE_URL', 'https://dermasafe.com.ua'); // Ваш реальний домен
define('SITE_ROOT', dirname(dirname(__FILE__)));

// ===================== НАЛАШТУВАННЯ БАЗИ ДАНИХ =====================
define('DB_HOST', 'localhost');
define('DB_NAME', 'u9_derm');      // Замініть на реальну назву БД
define('DB_USER', 'u9_derma');     // Замініть на реального користувача
define('DB_PASS', 'ваш_пароль');   // Замініть на реальний пароль

// ===================== НАЛАШТУВАННЯ БЕЗПЕКИ =====================
define('SECRET_KEY', 'ваш_унікальний_складний_ключ_тут_мінімум_32_символи');
session_start();

// ===================== ШЛЯХИ ДО ПАПОК =====================
define('UPLOADS_PATH', SITE_ROOT . '/assets/uploads/');
define('LIBS_PATH', SITE_ROOT . '/lib/');

// ===================== НАЛАШТУВАННЯ ЕКЗАМЕНУ =====================
// Для тату-майстра
define('EXAM_MASTER_TOTAL', 40);
define('EXAM_MASTER_TIME', 60); // хвилини
define('EXAM_MASTER_PASS', 32); // 80%

// Для тату-студії
define('EXAM_STUDIO_TOTAL', 40);
define('EXAM_STUDIO_TIME', 60); // хвилини
define('EXAM_STUDIO_PASS', 30); // 75%

// ===================== ЦВІТИ =====================
define('ACCENT_COLOR', '#42947b');

// ===================== АВТОПІДКЛЮЧЕННЯ КЛАСІВ =====================
spl_autoload_register(function ($class_name) {
    $file = SITE_ROOT . '/includes/classes/' . $class_name . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Базове підключення до БД
require_once SITE_ROOT . '/includes/database.php';
?> 