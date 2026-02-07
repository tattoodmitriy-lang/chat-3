<?php
// /cabinet/exam-result.php
define('PERMITTED', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!Auth::check()) {
    redirect('/login.php', 'Будь ласка, увійдіть', 'error');
}

$user = Auth::getUser();
$result = $_SESSION['exam_result'] ?? null;

if (!$result) {
    // Спробувати отримати останній результат з БД
    global $db;
    $lastAttempt = $db->getRow(
        "SELECT id, score, passed, time_finished, exam_type 
         FROM exam_attempts 
         WHERE user_id = ? 
         ORDER BY time_finished DESC 
         LIMIT 1",
        [$user['id']]
    );
    
    if ($lastAttempt) {
        $total = ($lastAttempt['exam_type'] == 'master') ? EXAM_MASTER_TOTAL : EXAM_STUDIO_TOTAL;
        $passing = ($lastAttempt['exam_type'] == 'master') ? EXAM_MASTER_PASS : EXAM_STUDIO_PASS;
        
        $result = [
            'passed' => $lastAttempt['passed'],
            'score' => $lastAttempt['score'],
            'total' => $total,
            'passing_score' => $passing,
            'percentage' => round(($lastAttempt['score'] / $total) * 100, 1)
        ];
    } else {
        redirect('/cabinet/', 'Результатів екзамену не знайдено', 'error');
    }
}

// Очистити результат з сесії
unset($_SESSION['exam_result']);

// Отримати інформацію про сертифікат (якщо складено)
$certificate = null;
if ($result['passed']) {
    global $db;
    $certificate = $db->getRow(
        "SELECT certificate_number, issued_at, expires_at 
         FROM certificates 
         WHERE user_id = ? 
         ORDER BY issued_at DESC 
         LIMIT 1",
        [$user['id']]
    );
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Результат іспиту - DERMASAFE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            min-height: 100vh;
            padding-top: 50px;
        }
        
        .result-card {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .result-header {
            background-color: <?php echo getAccentColor(); ?>;
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .result-icon {
            font-size: 4em;
            margin-bottom: 20px;
        }
        
        .passed-icon {
            color: #28a745;
        }
        
        .failed-icon {
            color: #dc3545;
        }
        
        .result-body {
            padding: 30px;
        }
        
        .score-circle {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            margin: 0 auto 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5em;
            font-weight: bold;
            color: white;
        }
        
        .score-passed {
            background: linear-gradient(135deg, #28a745, #20c997);
        }
        
        .score-failed {
            background: linear-gradient(135deg, #dc3545, #fd7e14);
        }
        
        .score-border {
            border: 5px solid #e9ecef;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin: 30px 0;
        }
        
        .stat-item {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        
        .stat-value {
            font-size: 1.8em;
            font-weight: bold;
            color: <?php echo getAccentColor(); ?>;
        }
        
        .stat-label {
            font-size: 0.9em;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .certificate-info {
            background: #e8f4f1;
            border-left: 4px solid <?php echo getAccentColor(); ?>;
            padding: 20px;
            border-radius: 5px;
            margin-top: 30px;
        }
        
        .btn-result {
            background-color: <?php echo getAccentColor(); ?>;
            border-color: <?php echo getAccentColor(); ?>;
            color: white;
            padding: 12px 40px;
            font-weight: 500;
            border-radius: 25px;
            margin-top: 20px;
        }
        
        .btn-result:hover {
            background-color: #367a6a;
            border-color: #367a6a;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="result-card">
            <!-- Заголовок -->
            <div class="result-header">
                <div class="result-icon">
                    <?php if ($result['passed']): ?>
                        <i class="fas fa-trophy passed-icon"></i>
                    <?php else: ?>
                        <i class="fas fa-times-circle failed-icon"></i>
                    <?php endif; ?>
                </div>
                <h2>
                    <?php if ($result['passed']): ?>
                        Вітаємо! Іспит складено
                    <?php else: ?>
                        Іспит не складено
                    <?php endif; ?>
                </h2>
            </div>
            
            <!-- Тіло результату -->
            <div class="result-body">
                <!-- Коло з результатом -->
                <div class="score-circle score-border <?php echo $result['passed'] ? 'score-passed' : 'score-failed'; ?>">
                    <?php echo $result['score']; ?>/<?php echo $result['total']; ?>
                </div>
                
                <!-- Статистика -->
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $result['score']; ?></div>
                        <div class="stat-label">Набрано балів</div>
                    </div>
                    
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $result['total']; ?></div>
                        <div class="stat-label">Максимум балів</div>
                    </div>
                    
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $result['passing_score']; ?></div>
                        <div class="stat-label">Прохідний бал</div>
                    </div>
                    
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $result['percentage']; ?>%</div>
                        <div class="stat-label">Відсоток успішності</div>
                    </div>
                </div>
                
                <!-- Повідомлення -->
                <div class="text-center">
                    <?php if ($result['passed']): ?>
                        <div class="alert alert-success">
                            <h4><i class="fas fa-check-circle"></i> Успішно!</h4>
                            <p>Ви набрали <?php echo $result['score']; ?> з <?php echo $result['total']; ?> балів 
                            (потрібно було <?php echo $result['passing_score']; ?>). 
                            Це <?php echo $result['percentage']; ?>% правильних відповідей.</p>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-danger">
                            <h4><i class="fas fa-exclamation-triangle"></i> Необхідно покращити знання</h4>
                            <p>Ви набрали <?php echo $result['score']; ?> з <?php echo $result['total']; ?> балів. 
                            Для успішного складання потрібно <?php echo $result['passing_score']; ?> балів.</p>
                            <p class="mb-0">Рекомендуємо повторити матеріал перед наступною спробою.</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Інформація про сертифікат -->
                <?php if ($result['passed'] && $certificate): ?>
                <div class="certificate-info">
                    <h4><i class="fas fa-certificate"></i> Ваш сертифікат готовий</h4>
                    <p><strong>Номер сертифіката:</strong> <?php echo e($certificate['certificate_number']); ?></p>
                    <p><strong>Дата видачі:</strong> <?php echo date('d.m.Y', strtotime($certificate['issued_at'])); ?></p>
                    <p><strong>Дійсний до:</strong> <?php echo date('d.m.Y', strtotime($certificate['expires_at'])); ?></p>
                    
                    <div class="text-center mt-3">
                        <a href="/cabinet/certificate.php" class="btn btn-result">
                            <i class="fas fa-download"></i> Перейти до сертифіката
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Дії -->
                <div class="text-center mt-4">
                    <?php if (!$result['passed']): ?>
                        <a href="/cabinet/exam.php?start=true" class="btn btn-result">
                            <i class="fas fa-redo"></i> Повторити спробу
                        </a>
                    <?php endif; ?>
                    
                    <a href="/cabinet/" class="btn btn-outline-secondary">
                        <i class="fas fa-home"></i> В особистий кабінет
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>