<?php
// /cabinet/certificate.php
define('PERMITTED', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/qr-generator.php';

if (!Auth::check()) {
    redirect('/login.php', 'Будь ласка, увійдіть для доступу до сертифіката', 'error');
}

$user = Auth::getUser();
$userId = $user['id'];
$userRole = $user['role'];

global $db;

// Отримати сертифікат користувача
$certificate = $db->getRow(
    "SELECT c.*, 
            ea.score, ea.time_finished,
            CASE 
                WHEN c.type = 'master' THEN pm.full_name
                ELSE ps.studio_name 
            END as display_name
     FROM certificates c
     LEFT JOIN exam_attempts ea ON c.exam_attempt_id = ea.id
     LEFT JOIN profiles_master pm ON c.user_id = pm.user_id AND c.type = 'master'
     LEFT JOIN profiles_studio ps ON c.user_id = ps.user_id AND c.type = 'studio'
     WHERE c.user_id = ? AND c.status = 'valid'
     ORDER BY c.issued_at DESC 
     LIMIT 1",
    [$userId]
);

if (!$certificate) {
    redirect('/cabinet/', 'У вас немає активного сертифіката', 'error');
}

// Генерація QR-коду (якщо ще не згенеровано)
if (!$certificate['qr_code_path']) {
    $qrFileName = 'qr_' . $certificate['certificate_number'] . '.png';
    $qrPath = UPLOADS_PATH . $qrFileName;
    
    if (generateQRCode($certificate['certificate_number'], $qrPath)) {
        // Оновити шлях в базі
        $db->query(
            "UPDATE certificates SET qr_code_path = ? WHERE id = ?",
            [$qrFileName, $certificate['id']]
        );
        $certificate['qr_code_path'] = $qrFileName;
    }
}

// Отримати QR-код у base64 для відображення
$qrCodeBase64 = generateQRCodeBase64($certificate['certificate_number']);

// Обробка запиту на завантаження PDF
if (isset($_GET['download']) && $_GET['download'] == 'pdf') {
    require_once __DIR__ . '/../includes/pdf-generator.php';
    generateCertificatePDF($certificate['id']);
    exit;
}

// Обробка події відновлення сертифіката
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'renew') {
        // Перевірити, чи можна відновлювати (за 1 місяць до закінчення)
        $expiresDate = new DateTime($certificate['expires_at']);
        $currentDate = new DateTime();
        $daysToExpire = $currentDate->diff($expiresDate)->days;
        
        if ($daysToExpire > 30) {
            redirect('/cabinet/certificate.php', 'Відновлення можливе не раніше ніж за 1 місяць до закінчення терміну', 'error');
        }
        
        // Перенаправити на сторінку оплати відновлення
        $_SESSION['renew_certificate_id'] = $certificate['id'];
        redirect('/cabinet/payment.php?type=renewal');
    }
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Сертифікат DERMASAFE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            padding-top: 30px;
            padding-bottom: 50px;
        }
        
        .certificate-container {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .certificate-preview {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 50px rgba(0,0,0,0.15);
            overflow: hidden;
            margin-bottom: 30px;
            border: 1px solid #dee2e6;
        }
        
        .certificate-header {
            background: <?php echo getAccentColor(); ?>;
            color: white;
            padding: 25px;
            text-align: center;
            position: relative;
        }
        
        .certificate-body {
            padding: 40px;
            position: relative;
        }
        
        .certificate-logo {
            font-size: 2.5em;
            font-weight: bold;
            margin-bottom: 10px;
            letter-spacing: 2px;
        }
        
        .certificate-title {
            font-size: 1.8em;
            margin-bottom: 5px;
            font-weight: 300;
        }
        
        .certificate-subtitle {
            font-size: 1em;
            opacity: 0.9;
            margin-bottom: 30px;
        }
        
        .certificate-content {
            text-align: center;
            margin: 40px 0;
        }
        
        .certificate-text {
            font-size: 1.1em;
            line-height: 1.8;
            margin-bottom: 30px;
            padding: 0 20px;
        }
        
        .certificate-name {
            font-size: 2em;
            font-weight: bold;
            color: <?php echo getAccentColor(); ?>;
            margin: 30px 0;
            padding: 15px;
            border-top: 2px solid #dee2e6;
            border-bottom: 2px solid #dee2e6;
        }
        
        .certificate-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 40px 0;
        }
        
        .detail-item {
            text-align: center;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
            border: 1px solid #e9ecef;
        }
        
        .detail-label {
            font-size: 0.9em;
            color: #6c757d;
            margin-bottom: 5px;
        }
        
        .detail-value {
            font-size: 1.2em;
            font-weight: 500;
            color: <?php echo getAccentColor(); ?>;
        }
        
        .qr-container {
            text-align: center;
            margin: 30px 0;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        
        .qr-code {
            max-width: 200px;
            margin: 0 auto 15px;
            border: 1px solid #dee2e6;
            padding: 10px;
            background: white;
        }
        
        .qr-text {
            font-size: 0.9em;
            color: #6c757d;
            max-width: 300px;
            margin: 0 auto;
        }
        
        .actions-container {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 10px;
            margin-top: 30px;
        }
        
        .btn-certificate {
            background-color: <?php echo getAccentColor(); ?>;
            border-color: <?php echo getAccentColor(); ?>;
            color: white;
            padding: 12px 30px;
            font-weight: 500;
            margin: 5px;
        }
        
        .btn-certificate:hover {
            background-color: #367a6a;
            border-color: #367a6a;
        }
        
        .status-badge {
            position: absolute;
            top: 20px;
            right: 20px;
            padding: 8px 20px;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.9em;
        }
        
        .status-valid {
            background: #d4edda;
            color: #155724;
        }
        
        .expiry-warning {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            
            .no-print {
                display: none !important;
            }
            
            .certificate-preview {
                box-shadow: none;
                border: none;
            }
        }
    </style>
</head>
<body>
    <div class="container certificate-container">
        <!-- Панель керування -->
        <div class="d-flex justify-content-between align-items-center mb-4 no-print">
            <div>
                <h1><i class="fas fa-certificate"></i> Ваш сертифікат</h1>
                <p class="text-muted">Офіційний сертифікат відповідності стандартам DERMASAFE</p>
            </div>
            <div>
                <a href="/cabinet/" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Назад
                </a>
            </div>
        </div>
        
        <!-- Попередження про закінчення терміну -->
        <?php
        $expiresDate = new DateTime($certificate['expires_at']);
        $currentDate = new DateTime();
        $daysToExpire = $currentDate->diff($expiresDate)->days;
        $isExpiringSoon = $daysToExpire <= 30;
        
        if ($isExpiringSoon):
        ?>
        <div class="expiry-warning no-print">
            <h5><i class="fas fa-exclamation-triangle"></i> Термін дії сертифіката закінчується!</h5>
            <p class="mb-2">Ваш сертифікат дійсний ще <strong><?php echo $daysToExpire; ?></strong> днів.</p>
            <p class="mb-0">Відновіть сертифікат за 30 днів до закінчення терміну.</p>
        </div>
        <?php endif; ?>
        
        <!-- Попередній перегляд сертифіката -->
        <div class="certificate-preview">
            <div class="certificate-header">
                <div class="status-badge status-valid">
                    <i class="fas fa-check-circle"></i> ДІЙСНИЙ
                </div>
                
                <div class="certificate-logo">DERMASAFE</div>
                <div class="certificate-title">СЕРТИФІКАТ ВІДПОВІДНОСТІ</div>
                <div class="certificate-subtitle">
                    Незалежна система добровільної сертифікації
                </div>
            </div>
            
            <div class="certificate-body">
                <!-- Основний текст сертифіката -->
                <div class="certificate-content">
                    <div class="certificate-text">
                        Цим підтверджується, що
                    </div>
                    
                    <div class="certificate-name">
                        <?php echo e($certificate['display_name']); ?>
                    </div>
                    
                    <div class="certificate-text">
                        успішно пройшов(ла) сертифікацію<br>
                        та відповідає стандартам безпеки, санітарних вимог, етики<br>
                        та професійної відповідальності системи DERMASAFE.
                    </div>
                </div>
                
                <!-- Деталі сертифіката -->
                <div class="certificate-details">
                    <div class="detail-item">
                        <div class="detail-label">Тип сертифікації</div>
                        <div class="detail-value">
                            <?php echo $certificate['type'] == 'master' ? 'Тату-майстер' : 'Тату-студія'; ?>
                        </div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-label">Номер сертифіката</div>
                        <div class="detail-value"><?php echo e($certificate['certificate_number']); ?></div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-label">Місто / Країна</div>
                        <div class="detail-value">
                            <?php echo e($certificate['city']); ?>, <?php echo e($certificate['country']); ?>
                        </div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-label">Дата видачі</div>
                        <div class="detail-value">
                            <?php echo date('d.m.Y', strtotime($certificate['issued_at'])); ?>
                        </div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-label">Дійсний до</div>
                        <div class="detail-value">
                            <?php echo date('d.m.Y', strtotime($certificate['expires_at'])); ?>
                        </div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-label">Результат іспиту</div>
                        <div class="detail-value">
                            <?php echo $certificate['score'] ?? 'N/A'; ?> / 
                            <?php echo $certificate['type'] == 'master' ? EXAM_MASTER_TOTAL : EXAM_STUDIO_TOTAL; ?>
                        </div>
                    </div>
                </div>
                
                <!-- QR-код -->
                <div class="qr-container">
                    <div class="qr-code">
                        <?php if ($qrCodeBase64): ?>
                            <img src="<?php echo $qrCodeBase64; ?>" alt="QR Code" class="img-fluid">
                        <?php else: ?>
                            <div class="text-muted">QR-код тимчасово недоступний</div>
                        <?php endif; ?>
                    </div>
                    <div class="qr-text">
                        Скануйте цей QR-код для перевірки дійсності сертифіката 
                        через офіційний реєстр DERMASAFE
                    </div>
                </div>
                
                <!-- Футер сертифіката -->
                <div class="text-center text-muted mt-4 pt-4 border-top">
                    <small>
                        Сертифікат дійсний за умови актуального статусу в реєстрі.<br>
                        Перевірка доступна на сайті: <?php echo SITE_URL; ?>
                    </small>
                </div>
            </div>
        </div>
        
        <!-- Панель дій -->
        <div class="actions-container no-print">
            <div class="row">
                <div class="col-md-8">
                    <h5><i class="fas fa-download"></i> Завантажити сертифікат</h5>
                    <p class="text-muted">Завантажте офіційну версію сертифікату у форматі PDF</p>
                </div>
                <div class="col-md-4 text-end">
                    <a href="/cabinet/certificate.php?download=pdf" class="btn btn-certificate">
                        <i class="fas fa-file-pdf"></i> Завантажити PDF
                    </a>
                    
                    <button onclick="window.print()" class="btn btn-outline-secondary">
                        <i class="fas fa-print"></i> Друк
                    </button>
                </div>
            </div>
            
            <!-- Відновлення сертифіката -->
            <?php if ($isExpiringSoon): ?>
            <div class="row mt-4 pt-4 border-top">
                <div class="col-md-8">
                    <h5><i class="fas fa-sync-alt"></i> Відновлення сертифіката</h5>
                    <p class="text-muted">
                        Відновіть сертифікат за <?php echo $certificate['type'] == 'master' ? '3000 грн' : '4000 грн'; ?> 
                        протягом 30 днів до закінчення терміну
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <form method="POST" onsubmit="return confirm('Ви впевнені, що хочете відновити сертифікат?');">
                        <input type="hidden" name="action" value="renew">
                        <button type="submit" class="btn btn-warning">
                            <i class="fas fa-sync-alt"></i> Відновити за 
                            <?php echo $certificate['type'] == 'master' ? '3000 грн' : '4000 грн'; ?>
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Додаткові опції -->
            <div class="row mt-3">
                <div class="col-12">
                    <div class="btn-group" role="group">
                        <a href="<?php echo SITE_URL; ?>/verify.php?cert=<?php echo urlencode($certificate['certificate_number']); ?>" 
                           target="_blank" class="btn btn-outline-info">
                            <i class="fas fa-external-link-alt"></i> Перевірити в реєстрі
                        </a>
                        
                        <button type="button" class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#shareModal">
                            <i class="fas fa-share-alt"></i> Поділитися
                        </button>
                        
                        <a href="/cabinet/payment.php?type=<?php echo $certificate['type'] == 'master' ? 'master_cert' : 'studio_cert'; ?>" 
                           class="btn btn-outline-success">
                            <i class="fas fa-credit-card"></i> Оплатити сертифікацію
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Додаткова інформація -->
        <div class="row mt-4 no-print">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-info-circle"></i> Інформація про сертифікат
                    </div>
                    <div class="card-body">
                        <ul class="list-unstyled">
                            <li class="mb-2">
                                <i class="fas fa-check text-success"></i>
                                <strong>Статус:</strong> Активний та дійсний
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-calendar-alt text-primary"></i>
                                <strong>Дата складання іспиту:</strong> 
                                <?php echo date('d.m.Y H:i', strtotime($certificate['time_finished'])); ?>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-history text-info"></i>
                                <strong>Залишилось днів:</strong> <?php echo $daysToExpire; ?> днів
                            </li>
                            <li>
                                <i class="fas fa-shield-alt text-warning"></i>
                                <strong>Захист:</strong> Унікальний номер та QR-код
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-question-circle"></i> Як використовувати сертифікат
                    </div>
                    <div class="card-body">
                        <ol class="mb-0">
                            <li class="mb-2">Роздрукуйте сертифікат та розмістіть у студії</li>
                            <li class="mb-2">Показуйте клієнтам QR-код для перевірки</li>
                            <li class="mb-2">Додайте сертифікат до портфоліо на сайті</li>
                            <li>Відновлюйте за 30 днів до закінчення терміну</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Модальне вікно для поширення -->
    <div class="modal fade" id="shareModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-share-alt"></i> Поділитися сертифікатом</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Посилання для перевірки вашого сертифіката:</p>
                    <div class="input-group mb-3">
                        <input type="text" class="form-control" id="shareUrl" 
                               value="<?php echo SITE_URL . '/verify.php?cert=' . urlencode($certificate['certificate_number']); ?>" 
                               readonly>
                        <button class="btn btn-outline-secondary" type="button" onclick="copyShareUrl()">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                    
                    <div class="text-center">
                        <div class="qr-code mb-3">
                            <?php if ($qrCodeBase64): ?>
                                <img src="<?php echo $qrCodeBase64; ?>" alt="QR Code" class="img-fluid" style="max-width: 150px;">
                            <?php endif; ?>
                        </div>
                        <p class="text-muted small">Скануйте цей QR-код для швидкої перевірки</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Скрипти -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function copyShareUrl() {
            const urlInput = document.getElementById('shareUrl');
            urlInput.select();
            urlInput.setSelectionRange(0, 99999);
            
            try {
                navigator.clipboard.writeText(urlInput.value);
                alert('Посилання скопійовано в буфер обміну!');
            } catch (err) {
                alert('Не вдалося скопіювати посилання');
            }
        }
        
        // Автоматичне закриття модального вікна після копіювання
        document.getElementById('shareUrl').addEventListener('click', function() {
            this.select();
        });
    </script>
</body>
</html>