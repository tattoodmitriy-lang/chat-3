<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';

// Перевіряємо авторизацію
if (!isLoggedIn()) {
    header('Location: /login.php');
    exit;
}

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();

// Отримуємо поточний статус оплати
$query = "SELECT * FROM payments WHERE user_id = ? ORDER BY created_at DESC LIMIT 1";
$stmt = $db->prepare($query);
$stmt->execute([$user['id']]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

$title = "Оплата сертифікації";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container">
    <div class="row">
        <div class="col-md-12">
            <h1 class="page-title"><?php echo $title; ?></h1>
            
            <?php if (hasFlash('error')): ?>
                <div class="alert alert-danger"><?php echo getFlash('error'); ?></div>
            <?php endif; ?>
            
            <?php if (hasFlash('success')): ?>
                <div class="alert alert-success"><?php echo getFlash('success'); ?></div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h3>Виберіть пакет сертифікації</h3>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php if ($user['role'] === 'master'): ?>
                            <!-- Пакет для майстра -->
                            <div class="col-md-6 mb-4">
                                <div class="pricing-card <?php echo (!$payment || $payment['status'] !== 'completed') ? 'recommended' : ''; ?>">
                                    <div class="pricing-header">
                                        <h4>СЕРТИФІКАЦІЯ ТАТУ-МАЙСТРА</h4>
                                        <div class="price">3 500 <span>грн</span></div>
                                        <div class="period">на 12 місяців</div>
                                    </div>
                                    <div class="pricing-features">
                                        <ul>
                                            <li>✅ Онлайн-іспит (40 питань)</li>
                                            <li>✅ Іменний сертифікат</li>
                                            <li>✅ QR-код для перевірки</li>
                                            <li>✅ Запис у публічний реєстр</li>
                                            <li>✅ Підтримка 24/7</li>
                                        </ul>
                                    </div>
                                    <div class="pricing-footer">
                                        <?php if ($payment && $payment['status'] === 'completed'): ?>
                                            <button class="btn btn-success" disabled>ОПЛАЧЕНО</button>
                                            <small class="text-muted d-block mt-2">
                                                Дійсний до: <?php echo date('d.m.Y', strtotime($payment['valid_until'])); ?>
                                            </small>
                                        <?php else: ?>
                                            <form method="POST" action="/cabinet/process-payment.php">
                                                <input type="hidden" name="package" value="master_annual">
                                                <input type="hidden" name="amount" value="3500">
                                                <button type="submit" name="method" value="liqpay" class="btn btn-primary mb-2">
                                                    💳 Оплатити карткою
                                                </button>
                                                <button type="submit" name="method" value="crypto" class="btn btn-outline-primary">
                                                    ₿ Оплатити крипто
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Продовження для майстра -->
                            <?php if ($payment && $payment['status'] === 'completed' && strtotime($payment['valid_until']) - time() < 30*24*60*60): ?>
                            <div class="col-md-6 mb-4">
                                <div class="pricing-card">
                                    <div class="pricing-header">
                                        <h4>ПРОДОВЖЕННЯ</h4>
                                        <div class="price">3 000 <span>грн</span></div>
                                        <div class="period">ще на 12 місяців</div>
                                    </div>
                                    <div class="pricing-features">
                                        <ul>
                                            <li>✅ Продовження сертифікату</li>
                                            <li>✅ Оновлення в реєстрі</li>
                                            <li>✅ Новий QR-код</li>
                                            <li>✅ Пріоритетна підтримка</li>
                                        </ul>
                                    </div>
                                    <div class="pricing-footer">
                                        <form method="POST" action="/cabinet/process-payment.php">
                                            <input type="hidden" name="package" value="master_renewal">
                                            <input type="hidden" name="amount" value="3000">
                                            <button type="submit" name="method" value="liqpay" class="btn btn-primary">
                                                💳 Продовжити
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                        <?php elseif ($user['role'] === 'studio'): ?>
                            <!-- Пакет для студії -->
                            <div class="col-md-6 mb-4">
                                <div class="pricing-card <?php echo (!$payment || $payment['status'] !== 'completed') ? 'recommended' : ''; ?>">
                                    <div class="pricing-header">
                                        <h4>СЕРТИФІКАЦІЯ ТАТУ-СТУДІЇ</h4>
                                        <div class="price">4 500 <span>грн</span></div>
                                        <div class="period">на 24 місяці</div>
                                    </div>
                                    <div class="pricing-features">
                                        <ul>
                                            <li>✅ Іспит для відповідальної особи</li>
                                            <li>✅ Сертифікат студії</li>
                                            <li>✅ QR-код для перевірки</li>
                                            <li>✅ Запис у публічний реєстр</li>
                                            <li>✅ Сертифікати для майстрів (до 5)</li>
                                            <li>✅ Підтримка 24/7</li>
                                        </ul>
                                    </div>
                                    <div class="pricing-footer">
                                        <?php if ($payment && $payment['status'] === 'completed'): ?>
                                            <button class="btn btn-success" disabled>ОПЛАЧЕНО</button>
                                            <small class="text-muted d-block mt-2">
                                                Дійсний до: <?php echo date('d.m.Y', strtotime($payment['valid_until'])); ?>
                                            </small>
                                        <?php else: ?>
                                            <form method="POST" action="/cabinet/process-payment.php">
                                                <input type="hidden" name="package" value="studio_biennial">
                                                <input type="hidden" name="amount" value="4500">
                                                <button type="submit" name="method" value="liqpay" class="btn btn-primary mb-2">
                                                    💳 Оплатити карткою
                                                </button>
                                                <button type="submit" name="method" value="crypto" class="btn btn-outline-primary">
                                                    ₿ Оплатити крипто
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Продовження для студії -->
                            <?php if ($payment && $payment['status'] === 'completed' && strtotime($payment['valid_until']) - time() < 30*24*60*60): ?>
                            <div class="col-md-6 mb-4">
                                <div class="pricing-card">
                                    <div class="pricing-header">
                                        <h4>ПРОДОВЖЕННЯ СТУДІЇ</h4>
                                        <div class="price">4 000 <span>грн</span></div>
                                        <div class="period">ще на 24 місяці</div>
                                    </div>
                                    <div class="pricing-features">
                                        <ul>
                                            <li>✅ Продовження сертифікату</li>
                                            <li>✅ Оновлення в реєстрі</li>
                                            <li>✅ Нові QR-коди</li>
                                            <li>✅ Пріоритетна підтримка</li>
                                        </ul>
                                    </div>
                                    <div class="pricing-footer">
                                        <form method="POST" action="/cabinet/process-payment.php">
                                            <input type="hidden" name="package" value="studio_renewal">
                                            <input type="hidden" name="amount" value="4000">
                                            <button type="submit" name="method" value="liqpay" class="btn btn-primary">
                                                💳 Продовжити
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Історія платежів -->
            <?php if ($payment): ?>
            <div class="card mt-4">
                <div class="card-header">
                    <h3>Історія платежів</h3>
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Дата</th>
                                <th>Сума</th>
                                <th>Пакет</th>
                                <th>Статус</th>
                                <th>Дійсний до</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $query = "SELECT * FROM payments WHERE user_id = ? ORDER BY created_at DESC";
                            $stmt = $db->prepare($query);
                            $stmt->execute([$user['id']]);
                            $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            
                            foreach ($payments as $pay): ?>
                            <tr>
                                <td><?php echo date('d.m.Y H:i', strtotime($pay['created_at'])); ?></td>
                                <td><?php echo number_format($pay['amount'], 0, ',', ' '); ?> грн</td>
                                <td><?php echo htmlspecialchars($pay['package']); ?></td>
                                <td>
                                    <?php if ($pay['status'] === 'completed'): ?>
                                        <span class="badge bg-success">Оплачено</span>
                                    <?php elseif ($pay['status'] === 'pending'): ?>
                                        <span class="badge bg-warning">Очікує</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Скасовано</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d.m.Y', strtotime($pay['valid_until'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h4>Інформація про оплату</h4>
                </div>
                <div class="card-body">
                    <h5>Способи оплати:</h5>
                    <div class="payment-methods">
                        <div class="method mb-3">
                            <strong>💳 Банківська карта (LiqPay)</strong>
                            <p class="small">Visa, Mastercard, Google Pay, Apple Pay</p>
                        </div>
                        <div class="method mb-3">
                            <strong>₿ Криптовалюта</strong>
                            <p class="small">Bitcoin (BTC), Ethereum (ETH), USDT</p>
                            <p class="small text-muted">Крипто-платежі обробляються автоматично через CoinGate</p>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <h5>Після оплати:</h5>
                    <ul class="small">
                        <li>Доступ до іспиту активується автоматично</li>
                        <li>Сертифікат генерується після успішного складання</li>
                        <li>Технічна підтримка: support@dermasafe.com.ua</li>
                    </ul>
                    
                    <div class="alert alert-info mt-3">
                        <small>
                            <strong>Гарантія повернення:</strong><br>
                            Якщо ви не склали іспит, ми повернемо 80% від суми оплати.
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.pricing-card {
    border: 2px solid #ddd;
    border-radius: 10px;
    padding: 25px;
    height: 100%;
    transition: all 0.3s;
    position: relative;
}
.pricing-card.recommended {
    border-color: #42947b;
    box-shadow: 0 0 20px rgba(66, 148, 123, 0.1);
}
.pricing-header {
    text-align: center;
    margin-bottom: 20px;
}
.pricing-header h4 {
    color: #333;
    font-weight: bold;
    margin-bottom: 10px;
}
.price {
    font-size: 42px;
    font-weight: bold;
    color: #42947b;
    margin: 10px 0;
}
.price span {
    font-size: 24px;
    color: #666;
}
.period {
    color: #666;
    font-size: 16px;
}
.pricing-features ul {
    list-style: none;
    padding-left: 0;
}
.pricing-features li {
    padding: 8px 0;
    border-bottom: 1px solid #eee;
}
.pricing-features li:last-child {
    border-bottom: none;
}
.pricing-footer {
    text-align: center;
    margin-top: 25px;
}
.payment-methods .method {
    padding: 15px;
    background: #f8f9fa;
    border-radius: 8px;
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>