<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Перевіряємо авторизацію
if (!isLoggedIn()) {
    header('Location: /login.php');
    exit;
}

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();

// Обробка форми оплати
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $package = $_POST['package'] ?? '';
    $amount = (int)($_POST['amount'] ?? 0);
    $method = $_POST['method'] ?? '';
    
    // Валідація
    $validPackages = ['master_annual', 'master_renewal', 'studio_biennial', 'studio_renewal'];
    $validMethods = ['liqpay', 'crypto', 'apple_pay', 'monobank'];
    
    if (!in_array($package, $validPackages) || !in_array($method, $validMethods) || $amount < 100) {
        setFlash('error', 'Некоректні дані для оплати');
        header('Location: /cabinet/payment.php');
        exit;
    }
    
    // Генеруємо унікальний ID платежу
    $paymentId = 'PAY-' . strtoupper(uniqid());
    
    // Визначаємо період дії
    $validMonths = 12; // за замовчуванням
    if ($package === 'studio_biennial' || $package === 'studio_renewal') {
        $validMonths = 24;
    }
    
    $validUntil = date('Y-m-d H:i:s', strtotime("+{$validMonths} months"));
    
    // Створюємо запис про платеж
    $query = "INSERT INTO payments (
                user_id, 
                payment_id, 
                package, 
                amount, 
                currency, 
                method, 
                status, 
                valid_until,
                created_at
              ) VALUES (?, ?, ?, ?, 'UAH', ?, 'pending', ?, NOW())";
    
    $stmt = $db->prepare($query);
    $stmt->execute([$user['id'], $paymentId, $package, $amount, $method, $validUntil]);
    
    // Перенаправляємо в залежності від методу оплати
    switch ($method) {
        case 'crypto':
            // Для крипто-платежів показуємо реквізити
            header("Location: /cabinet/crypto-payment.php?payment_id={$paymentId}");
            exit;
            
        case 'apple_pay':
        case 'monobank':
            // Для Apple Pay/Monobank - повідомлення про ручну оплату
            setFlash('info', 'Оплата через ' . ($method === 'apple_pay' ? 'Apple Pay' : 'Monobank') . 
                     ' - зверніться до адміністратора для отримання реквізитів');
            header('Location: /cabinet/payment.php');
            exit;
            
        case 'liqpay':
            // Для LiqPay - перенаправляємо на їх сторінку оплати
            // (цей блок буде активовано після налаштування акаунту LiqPay)
            setFlash('info', 'Модуль LiqPay буде активовано після налаштування платіжного акаунту');
            header('Location: /cabinet/payment.php');
            exit;
    }
}

// Якщо не POST-запит - повертаємо на сторінку оплати
header('Location: /cabinet/payment.php');
exit;
?>