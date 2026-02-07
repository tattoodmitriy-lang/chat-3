<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/database.php';

$db = Database::getInstance()->getConnection();

// Отримуємо номер сертифіката з URL
$certificateNumber = $_GET['code'] ?? '';
$title = "Перевірка сертифіката | DERMASAFE";

// Якщо номер сертифіката передано - шукаємо
if ($certificateNumber) {
    $query = "SELECT 
                c.*,
                r.display_name,
                r.type,
                r.city,
                r.country,
                r.status as registry_status
              FROM certificates c
              LEFT JOIN registry r ON c.id = r.certificate_id
              WHERE c.certificate_number = ?";
    
    $stmt = $db->prepare($query);
    $stmt->execute([$certificateNumber]);
    $certificate = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($certificate) {
        $title = "Перевірка: " . htmlspecialchars($certificate['display_name']) . " | DERMASAFE";
    }
}

// Визначаємо статус для відображення
$status = 'not_found';
$statusText = 'СЕРТИФІКАТ НЕ ЗНАЙДЕНО';
$statusColor = 'secondary';
$statusIcon = '❓';

if (isset($certificate)) {
    switch ($certificate['status']) {
        case 'valid':
            $status = 'valid';
            $statusText = 'СЕРТИФІКАТ ДІЙСНИЙ';
            $statusColor = 'success';
            $statusIcon = '✅';
            break;
        case 'suspended':
            $status = 'suspended';
            $statusText = 'СЕРТИФІКАТ ПРИЗУПИНЕНО';
            $statusColor = 'warning';
            $statusIcon = '⚠️';
            break;
        case 'revoked':
            $status = 'revoked';
            $statusText = 'СЕРТИФІКАТ АНУЛЬОВАНО';
            $statusColor = 'danger';
            $statusIcon = '❌';
            break;
        default:
            $status = 'unknown';
            $statusText = 'СТАТУС НЕВІДОМИЙ';
            $statusColor = 'secondary';
            $statusIcon = '❓';
    }
}

// Мінімалістичний дизайн без повного header/footer
?>
<!DOCTYPE html>
<html lang="uk" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Стилі DERMASAFE -->
    <style>
        :root {
            --dermasafe-primary: #42947b;
            --dermasafe-dark: #1a1a1a;
            --dermasafe-light: #f8f9fa;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #ffffff;
            color: var(--dermasafe-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        .verify-container {
            flex: 1;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            text-align: center;
            padding: 30px 0 20px;
            border-bottom: 1px solid #eee;
            margin-bottom: 30px;
        }
        
        .logo {
            font-size: 28px;
            font-weight: 700;
            color: var(--dermasafe-primary);
            letter-spacing: 1px;
            text-decoration: none;
        }
        
        .logo-subtitle {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
            font-weight: 400;
        }
        
        .status-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            overflow: hidden;
        }
        
        .status-header {
            padding: 25px;
            text-align: center;
        }
        
        .status-icon {
            font-size: 48px;
            margin-bottom: 15px;
        }
        
        .status-title {
            font-size: 28px;
            font-weight: 700;
            margin: 0;
        }
        
        .details-card {
            border-radius: 12px;
            border: 1px solid #e9ecef;
            background: #f8f9fa;
        }
        
        .detail-row {
            padding: 15px 20px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
        }
        
        .detail-row:last-child {
            border-bottom: none;
        }
        
        .detail-label {
            font-weight: 600;
            color: #495057;
            min-width: 160px;
        }
        
        .detail-value {
            color: var(--dermasafe-dark);
            flex: 1;
        }
        
        .certificate-number {
            font-family: 'Courier New', monospace;
            font-size: 18px;
            font-weight: 600;
            color: var(--dermasafe-primary);
        }
        
        .qr-code-container {
            text-align: center;
            padding: 30px;
        }
        
        .qr-code {
            width: 200px;
            height: 200px;
            margin: 0 auto;
            background: #fff;
            padding: 15px;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }
        
        .footer {
            text-align: center;
            padding: 20px 0;
            color: #666;
            font-size: 13px;
            border-top: 1px solid #eee;
            margin-top: 40px;
        }
        
        .btn-dermasafe {
            background-color: var(--dermasafe-primary);
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 6px;
            font-weight: 500;
            transition: background-color 0.2s;
        }
        
        .btn-dermasafe:hover {
            background-color: #367a65;
            color: white;
        }
        
        /* Кольори статусів */
        .status-valid {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
        }
        
        .status-suspended {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            color: #856404;
        }
        
        .status-revoked {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
        }
        
        .status-notfound {
            background: linear-gradient(135deg, #e9ecef 0%, #dee2e6 100%);
            color: #495057;
        }
        
        /* Мобільна адаптація */
        @media (max-width: 768px) {
            .verify-container {
                padding: 15px;
            }
            
            .status-title {
                font-size: 22px;
            }
            
            .detail-row {
                flex-direction: column;
            }
            
            .detail-label {
                min-width: auto;
                margin-bottom: 5px;
            }
            
            .qr-code {
                width: 150px;
                height: 150px;
            }
        }
    </style>
</head>
<body>
    <div class="verify-container">
        <!-- Header -->
        <div class="header">
            <a href="<?php echo BASE_URL; ?>" class="logo">DERMASAFE</a>
            <div class="logo-subtitle">Офіційна перевірка сертифікатів</div>
        </div>
        
        <!-- Статус сертифіката -->
        <div class="status-card status-<?php echo $status; ?>">
            <div class="status-header">
                <div class="status-icon"><?php echo $statusIcon; ?></div>
                <h1 class="status-title"><?php echo $statusText; ?></h1>
                
                <?php if ($status === 'valid'): ?>
                    <p class="mb-0 mt-2">Цей сертифікат підтверджує відповідність стандартам DERMASAFE</p>
                <?php elseif ($status === 'suspended'): ?>
                    <p class="mb-0 mt-2">Дія сертифіката тимчасово призупинена</p>
                <?php elseif ($status === 'revoked'): ?>
                    <p class="mb-0 mt-2">Сертифікат анульовано. Сертифікація недійсна.</p>
                <?php elseif ($status === 'not_found'): ?>
                    <p class="mb-0 mt-2">Сертифікат не знайдено в реєстрі DERMASAFE</p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Деталі сертифіката -->
        <?php if (isset($certificate)): ?>
        <div class="details-card mb-4">
            <div class="detail-row">
                <div class="detail-label">Тип сертифікації:</div>
                <div class="detail-value">
                    <?php echo $certificate['type'] === 'master' ? 'Тату-майстер' : 'Тату-студія'; ?>
                </div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">ПІБ / Назва студії:</div>
                <div class="detail-value">
                    <?php echo htmlspecialchars($certificate['display_name']); ?>
                </div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Місто / Країна:</div>
                <div class="detail-value">
                    <?php echo htmlspecialchars($certificate['city']); ?>
                    <?php if (!empty($certificate['country'])): ?>
                        / <?php echo htmlspecialchars($certificate['country']); ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Номер сертифіката:</div>
                <div class="detail-value">
                    <span class="certificate-number"><?php echo htmlspecialchars($certificate['certificate_number']); ?></span>
                </div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Дата видачі:</div>
                <div class="detail-value">
                    <?php echo date('d.m.Y', strtotime($certificate['issued_at'])); ?>
                </div>
            </div>
        </div>
        
        <!-- QR-код -->
        <div class="qr-code-container">
            <div class="qr-code mb-3">
                <?php
                // Генеруємо QR-код для поточного URL
                $currentUrl = BASE_URL . '/verify.php?code=' . urlencode($certificateNumber);
                
                // Використовуємо Google Charts API для QR (тимчасово)
                // В реальному проекті - використовуйте локальну бібліотеку
                $qrUrl = 'https://chart.googleapis.com/chart?chs=200x200&cht=qr&chl=' . urlencode($currentUrl) . '&choe=UTF-8';
                ?>
                <img src="<?php echo $qrUrl; ?>" alt="QR Code" width="170" height="170">
            </div>
            <p class="text-muted small">Відскануйте для перевірки цього сертифіката</p>
        </div>
        <?php endif; ?>
        
        <!-- Пошук іншого сертифіката -->
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title">Перевірити інший сертифікат</h5>
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-8">
                        <input type="text" class="form-control" name="code" 
                               placeholder="Введіть номер сертифіката (DS-XXXXXX)" 
                               value="<?php echo htmlspecialchars($certificateNumber); ?>">
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-dermasafe w-100">
                            <i class="fas fa-search"></i> Перевірити
                        </button>
                    </div>
                </form>
                <p class="form-text text-muted mt-2 mb-0">
                    Номер сертифіката вказано на документі або можна відсканувати QR-код
                </p>
            </div>
        </div>
        
        <!-- Кнопка на головну -->
        <div class="text-center mb-4">
            <a href="<?php echo BASE_URL; ?>" class="btn btn-outline-secondary">
                <i class="fas fa-home"></i> Перейти на сайт DERMASAFE
            </a>
        </div>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        <div class="container">
            DERMASAFE — незалежна система добровільної сертифікації<br>
            Перевірка здійснюється виключно через офіційний реєстр<br>
            <small>© <?php echo date('Y'); ?> DERMASAFE. Всі права захищено.</small>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
    // Автоматичне виділення поля пошуку
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.querySelector('input[name="code"]');
        if (searchInput && !searchInput.value) {
            searchInput.focus();
        }
        
        // Додаємо обробку QR-сканування (заглушка)
        if (window.QRScanner) {
            // Реалізація для мобільних додатків
        }
    });
    </script>
</body>
</html>