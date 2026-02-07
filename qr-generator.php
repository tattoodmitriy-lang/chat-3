<?php
// /includes/qr-generator.php
if (!defined('PERMITTED')) {
    die('Доступ заборонено');
}

/**
 * Генерація QR-коду для сертифіката
 * @param string $certificateNumber Номер сертифіката
 * @param string $outputPath Шлях для збереження зображення
 * @return bool Успіх операції
 */
function generateQRCode($certificateNumber, $outputPath = null) {
    // URL для перевірки
    $verifyUrl = SITE_URL . '/verify.php?cert=' . urlencode($certificateNumber);
    
    // Якщо бібліотека завантажена через Composer
    if (file_exists(SITE_ROOT . '/vendor/autoload.php')) {
        require_once SITE_ROOT . '/vendor/autoload.php';
        $qrCode = new chillerlan\QRCode\QRCode();
        $qrCode->render($verifyUrl, $outputPath);
        return true;
    }
    // Якщо бібліотека завантажена вручну в /lib/
    elseif (file_exists(LIBS_PATH . 'php-qrcode/autoload.php')) {
        require_once LIBS_PATH . 'php-qrcode/autoload.php';
        $qrCode = new chillerlan\QRCode\QRCode();
        $qrCode->render($verifyUrl, $outputPath);
        return true;
    }
    // Якщо бібліотеки немає - використовуємо Google Charts API (резервний варіант)
    else {
        return generateQRCodeGoogle($verifyUrl, $outputPath);
    }
}

/**
 * Резервний метод генерації через Google Charts API
 */
function generateQRCodeGoogle($data, $outputPath) {
    $size = '300x300';
    $encoding = 'UTF-8';
    $errorCorrection = 'L';
    
    $url = "https://chart.googleapis.com/chart?cht=qr&chs=$size&chl=" . urlencode($data) . 
           "&choe=$encoding&chld=$errorCorrection";
    
    $imageData = file_get_contents($url);
    
    if ($imageData === false) {
        error_log("Не вдалося згенерувати QR-код через Google API");
        return false;
    }
    
    if ($outputPath) {
        return file_put_contents($outputPath, $imageData) !== false;
    }
    
    return $imageData;
}

/**
 * Генерація QR-коду та повернення base64
 */
function generateQRCodeBase64($certificateNumber) {
    $verifyUrl = SITE_URL . '/verify.php?cert=' . urlencode($certificateNumber);
    
    // Спробувати локальну генерацію
    if (file_exists(LIBS_PATH . 'php-qrcode/autoload.php')) {
        require_once LIBS_PATH . 'php-qrcode/autoload.php';
        
        $qrCode = new chillerlan\QRCode\QRCode();
        $qrCodeOutput = new chillerlan\QRCode\Output\QRImage;
        
        $qr = new chillerlan\QRCode\QRCode;
        $qr->addByteSegment($verifyUrl);
        
        $matrix = $qr->getQRMatrix();
        $output = new chillerlan\QRCode\Output\QRImage($matrix);
        
        ob_start();
        $output->dump();
        $imageData = ob_get_clean();
        
        return 'data:image/png;base64,' . base64_encode($imageData);
    }
    
    // Google Charts API як резерв
    $size = '200x200';
    $url = "https://chart.googleapis.com/chart?cht=qr&chs=$size&chl=" . urlencode($verifyUrl);
    
    $imageData = @file_get_contents($url);
    if ($imageData) {
        return 'data:image/png;base64,' . base64_encode($imageData);
    }
    
    return false;
}
?>