<?php
require_once __DIR__ . '/../lib/mpdf/vendor/autoload.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/qr-generator.php';

class PDFCertificateGenerator {
    private $db;
    private $mpdf;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    /**
     * Генерує PDF сертифікат
     */
    public function generateCertificate($userId, $type = 'master') {
        try {
            // Отримуємо дані користувача
            $certificateData = $this->getCertificateData($userId, $type);
            
            if (!$certificateData) {
                throw new Exception('Дані для генерації сертифіката не знайдені');
            }
            
            // Створюємо директорії
            $this->createDirectories();
            
            // Генеруємо QR-код
            $qrPath = $this->generateQRCodeForCertificate($certificateData['certificate_number']);
            
            // Створюємо PDF
            $html = $this->generateCertificateHTML($certificateData, $qrPath, $type);
            
            // Ініціалізуємо mPDF
            $this->mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'orientation' => 'P',
                'margin_left' => 0,
                'margin_right' => 0,
                'margin_top' => 0,
                'margin_bottom' => 0,
                'default_font' => 'dejavusans'
            ]);
            
            // Додаємо стилі
            $stylesheet = $this->getCertificateStyles();
            $this->mpdf->WriteHTML($stylesheet, \Mpdf\HTMLParserMode::HEADER_CSS);
            
            // Додаємо HTML
            $this->mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
            
            // Зберігаємо файл
            $filename = 'certificate_' . $certificateData['certificate_number'] . '.pdf';
            $filepath = $_SERVER['DOCUMENT_ROOT'] . '/assets/uploads/certificates/' . $filename;
            
            $this->mpdf->Output($filepath, 'F');
            
            // Оновлюємо БД
            $this->updateCertificateFile($certificateData['certificate_id'], $filename);
            
            return [
                'success' => true,
                'filename' => $filename,
                'filepath' => $filepath,
                'download_url' => BASE_URL . '/assets/uploads/certificates/' . $filename
            ];
            
        } catch (Exception $e) {
            error_log('PDF Generation Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    private function getCertificateData($userId, $type) {
        $table = ($type === 'master') ? 'profiles_master' : 'profiles_studio';
        $nameField = ($type === 'master') ? 'full_name' : 'studio_name';
        
        $query = "SELECT 
                    c.id as certificate_id,
                    c.certificate_number,
                    c.issued_at,
                    c.status,
                    p.$nameField as display_name,
                    p.city,
                    p.country,
                    u.email
                  FROM certificates c
                  JOIN $table p ON c.user_id = p.user_id
                  JOIN users u ON c.user_id = u.id
                  WHERE c.user_id = ? AND c.type = ?";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute([$userId, $type]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    private function createDirectories() {
        $directories = [
            '/assets/uploads/certificates',
            '/assets/uploads/qrcodes'
        ];
        
        foreach ($directories as $dir) {
            $fullPath = $_SERVER['DOCUMENT_ROOT'] . $dir;
            if (!file_exists($fullPath)) {
                mkdir($fullPath, 0777, true);
            }
        }
    }
    
    private function generateQRCodeForCertificate($certificateNumber) {
        $qrUrl = BASE_URL . '/verify.php?code=' . urlencode($certificateNumber);
        $filename = 'qr_' . $certificateNumber . '.png';
        $filepath = $_SERVER['DOCUMENT_ROOT'] . '/assets/uploads/qrcodes/' . $filename;
        
        $qrGenerator = new QRGenerator();
        $qrGenerator->generateQRCode($qrUrl, $filepath);
        
        return $filepath;
    }
    
    private function generateCertificateHTML($data, $qrPath, $type) {
        $certificateType = ($type === 'master') ? 'Тату-майстер' : 'Тату-студія';
        $issuedDate = date('d.m.Y', strtotime($data['issued_at']));
        
        // Конвертуємо QR в base64 для включення в PDF
        $qrBase64 = '';
        if (file_exists($qrPath)) {
            $qrImageData = file_get_contents($qrPath);
            $qrBase64 = 'data:image/png;base64,' . base64_encode($qrImageData);
        }
        
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
        </head>
        <body>
            <div class="certificate-container">
                <!-- Логотип та заголовок -->
                <div class="certificate-header">
                    <div class="logo">DERMASAFE</div>
                    <div class="title">СЕРТИФІКАТ ВІДПОВІДНОСТІ</div>
                </div>
                
                <!-- Основний контент -->
                <div class="certificate-content">
                    <div class="certificate-text">
                        Цим підтверджується, що
                    </div>
                    
                    <div class="certificate-name">
                        ' . htmlspecialchars($data['display_name']) . '
                    </div>
                    
                    <div class="certificate-text">
                        відповідає вимогам стандартів безпеки, санітарії, етики<br>
                        та професійної відповідальності системи сертифікації DERMASAFE.
                    </div>
                </div>
                
                <!-- Деталі сертифіката -->
                <div class="certificate-details">
                    <div class="detail-row">
                        <span class="detail-label">Тип сертифікації:</span>
                        <span class="detail-value">' . $certificateType . '</span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label">Місто / Країна:</span>
                        <span class="detail-value">' . htmlspecialchars($data['city']) . ' / ' . htmlspecialchars($data['country']) . '</span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label">Номер сертифіката:</span>
                        <span class="detail-value certificate-number">' . $data['certificate_number'] . '</span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label">Дата видачі:</span>
                        <span class="detail-value">' . $issuedDate . '</span>
                    </div>
                </div>
                
                <!-- QR-код -->
                <div class="qr-section">
                    <div class="qr-title">QR-код для перевірки дійсності сертифіката</div>
                    <div class="qr-container">';
        
        if ($qrBase64) {
            $html .= '<img src="' . $qrBase64 . '" class="qr-code" alt="QR Code">';
        }
        
        $html .= '
                    </div>
                    <div class="qr-note">
                        через офіційний реєстр DERMASAFE
                    </div>
                </div>
                
                <!-- Футер -->
                <div class="certificate-footer">
                    DERMASAFE — незалежна система добровільної сертифікації<br>
                    Сертифікат дійсний за умови актуального статусу в реєстрі
                </div>
            </div>
        </body>
        </html>';
        
        return $html;
    }
    
    private function getCertificateStyles() {
        return '
        <style>
            body {
                font-family: "DejaVu Sans", sans-serif;
                margin: 0;
                padding: 0;
                color: #000000;
            }
            
            .certificate-container {
                width: 794px;
                height: 1123px;
                position: relative;
                border: 15px solid #42947b;
                box-sizing: border-box;
                padding: 60px;
                background: #ffffff;
            }
            
            .certificate-header {
                text-align: center;
                margin-bottom: 60px;
                padding-bottom: 30px;
                border-bottom: 3px solid #42947b;
            }
            
            .logo {
                font-size: 48px;
                font-weight: 700;
                color: #42947b;
                letter-spacing: 3px;
                margin-bottom: 15px;
            }
            
            .title {
                font-size: 32px;
                font-weight: 600;
                color: #1a1a1a;
                text-transform: uppercase;
                letter-spacing: 1px;
            }
            
            .certificate-content {
                text-align: center;
                margin: 40px 0 60px 0;
            }
            
            .certificate-text {
                font-size: 20px;
                line-height: 1.6;
                margin-bottom: 20px;
                color: #333333;
            }
            
            .certificate-name {
                font-size: 32px;
                font-weight: 700;
                color: #42947b;
                margin: 30px 0;
                padding: 15px 0;
                border-top: 2px solid #e9ecef;
                border-bottom: 2px solid #e9ecef;
                text-transform: uppercase;
                letter-spacing: 1px;
            }
            
            .certificate-details {
                background: #f8f9fa;
                padding: 30px;
                margin: 40px 0;
                border-radius: 8px;
                border-left: 5px solid #42947b;
            }
            
            .detail-row {
                margin-bottom: 15px;
                font-size: 18px;
            }
            
            .detail-row:last-child {
                margin-bottom: 0;
            }
            
            .detail-label {
                font-weight: 600;
                color: #495057;
                display: inline-block;
                width: 200px;
            }
            
            .detail-value {
                color: #1a1a1a;
            }
            
            .certificate-number {
                font-family: "Courier New", monospace;
                font-size: 20px;
                font-weight: 600;
                letter-spacing: 1px;
            }
            
            .qr-section {
                text-align: center;
                margin: 50px 0;
            }
            
            .qr-title {
                font-size: 16px;
                color: #666666;
                margin-bottom: 15px;
                font-weight: 500;
            }
            
            .qr-container {
                display: inline-block;
                padding: 20px;
                background: #ffffff;
                border: 2px solid #e9ecef;
                border-radius: 8px;
                margin-bottom: 10px;
            }
            
            .qr-code {
                width: 150px;
                height: 150px;
            }
            
            .qr-note {
                font-size: 14px;
                color: #666666;
                font-style: italic;
            }
            
            .certificate-footer {
                position: absolute;
                bottom: 40px;
                left: 0;
                right: 0;
                text-align: center;
                font-size: 14px;
                color: #666666;
                padding: 20px 60px;
                border-top: 1px solid #e9ecef;
            }
            
            /* Додаткові ефекти */
            .certificate-container:before {
                content: "";
                position: absolute;
                top: 30px;
                right: 30px;
                width: 100px;
                height: 100px;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Cpath d='M50,5 L95,50 L50,95 L5,50 Z' fill='none' stroke='%2342947b' stroke-width='2' stroke-opacity='0.1'/%3E%3C/svg%3E");
                background-repeat: no-repeat;
                opacity: 0.3;
            }
            
            .certificate-container:after {
                content: "";
                position: absolute;
                bottom: 30px;
                left: 30px;
                width: 80px;
                height: 80px;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ccircle cx='50' cy='50' r='45' fill='none' stroke='%2342947b' stroke-width='2' stroke-opacity='0.1'/%3E%3C/svg%3E");
                background-repeat: no-repeat;
                opacity: 0.3;
            }
        </style>';
    }
    
    private function updateCertificateFile($certificateId, $filename) {
        $query = "UPDATE certificates SET pdf_filename = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$filename, $certificateId]);
    }
    
    /**
     * Завантажує сертифікат для користувача
     */
    public function downloadCertificate($userId, $type = 'master') {
        $query = "SELECT pdf_filename FROM certificates WHERE user_id = ? AND type = ?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$userId, $type]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result || empty($result['pdf_filename'])) {
            // Генеруємо новий сертифікат
            $generationResult = $this->generateCertificate($userId, $type);
            if (!$generationResult['success']) {
                return false;
            }
            $filename = $generationResult['filename'];
        } else {
            $filename = $result['pdf_filename'];
        }
        
        $filepath = $_SERVER['DOCUMENT_ROOT'] . '/assets/uploads/certificates/' . $filename;
        
        if (!file_exists($filepath)) {
            // Перегенеруємо, якщо файл втрачено
            $generationResult = $this->generateCertificate($userId, $type);
            if (!$generationResult['success']) {
                return false;
            }
            $filepath = $generationResult['filepath'];
        }
        
        // Віддаємо файл для завантаження
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filepath));
        readfile($filepath);
        exit;
    }
    
    /**
     * Перевіряє наявність сертифіката
     */
    public function checkCertificateExists($userId, $type = 'master') {
        $query = "SELECT pdf_filename FROM certificates WHERE user_id = ? AND type = ?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$userId, $type]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['pdf_filename'])) {
            $filepath = $_SERVER['DOCUMENT_ROOT'] . '/assets/uploads/certificates/' . $result['pdf_filename'];
            return file_exists($filepath);
        }
        
        return false;
    }
}

// Допоміжна функція для використання в інших файлах
function generateCertificateForUser($userId, $type = 'master') {
    $generator = new PDFCertificateGenerator();
    return $generator->generateCertificate($userId, $type);
}

function downloadUserCertificate($userId, $type = 'master') {
    $generator = new PDFCertificateGenerator();
    return $generator->downloadCertificate($userId, $type);
}
?>