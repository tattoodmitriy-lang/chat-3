<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/database.php';
requireLogin();

$user = getUser();
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <title>Особистий кабінет - Dermasafe</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/cabinet.css">
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="cabinet-content">
        <div class="welcome-section">
            <h1>Вітаємо, <?php echo htmlspecialchars($user['full_name'] ?: $user['email']); ?>!</h1>
            <p>Особистий кабінет для сертифікації</p>
        </div>
        
        <div class="dashboard-cards">
            <div class="card">
                <h3>Сертифікація</h3>
                <?php
                $stmt = $pdo->prepare("SELECT * FROM certificates WHERE user_id = ? ORDER BY issued_at DESC LIMIT 1");
                $stmt->execute([$user['id']]);
                $certificate = $stmt->fetch();
                
                if ($certificate):
                ?>
                    <p class="status status-success">✅ Сертифікат активний</p>
                    <p>Номер: <?php echo $certificate['certificate_number']; ?></p>
                    <p>Дійсний до: <?php echo date('d.m.Y', strtotime($certificate['valid_until'])); ?></p>
                    <a href="/cabinet/certificate.php" class="btn btn-primary">Переглянути сертифікат</a>
                <?php else: ?>
                    <p class="status status-warning">⏳ Сертифікація не пройдена</p>
                    <a href="/cabinet/exam.php" class="btn btn-primary">Почати сертифікацію</a>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h3>Профіль</h3>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                <p><strong>Тип:</strong> <?php echo $user['user_type'] === 'master' ? 'Майстер' : 'Студія'; ?></p>
                <p><strong>Дата реєстрації:</strong> <?php echo date('d.m.Y', strtotime($user['created_at'])); ?></p>
                <a href="/cabinet/profile.php" class="btn btn-secondary">Редагувати профіль</a>
            </div>
        </div>
    </div>
</body>
</html> 