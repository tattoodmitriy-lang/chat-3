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

// Отримуємо ID платежу
$paymentId = $_GET['payment_id'] ?? '';
if (!$paymentId) {
    setFlash('error', 'ID платежу не вказано');
    header('Location: /cabinet/payment.php');
    exit;
}

// Отримуємо дані платежу
$query = "SELECT * FROM payments WHERE payment_id = ? AND user_id = ?";
$stmt = $db->prepare($query);
$stmt->execute([$paymentId, $user['id']]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    setFlash('error', 'Платіж не знайдено');
    header('Location: /cabinet/payment.php');
    exit;
}

$title = "Оплата криптовалютою";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h3 class="mb-0">💰 Оплата криптовалютою</h3>
                </div>
                <div class="card-body">
                    <!-- Інформація про платіж -->
                    <div class="payment-info mb-4 p-3 bg-light rounded">
                        <h5>Деталі платежу:</h5>
                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>ID платежу:</strong> <?php echo htmlspecialchars($payment['payment_id']); ?></p>
                                <p><strong>Сума:</strong> <?php echo number_format($payment['amount'], 0, ',', ' '); ?> UAH</p>
                            </div>
                            <div class="col-md-6">
                                <p><strong>Пакет:</strong> <?php echo htmlspecialchars($payment['package']); ?></p>
                                <p><strong>Статус:</strong> 
                                    <span class="badge bg-warning">Очікує оплати</span>
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Вибір криптовалюти -->
                    <div class="crypto-selection mb-4">
                        <h5>Оберіть криптовалюту для оплати:</h5>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="crypto-option card h-100 text-center <?php echo $_GET['crypto'] === 'btc' ? 'selected' : ''; ?>" 
                                     onclick="selectCrypto('btc')" style="cursor: pointer;">
                                    <div class="card-body">
                                        <h4>₿ Bitcoin</h4>
                                        <div class="crypto-amount" id="btc-amount">Розраховується...</div>
                                        <small class="text-muted">BTC</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="crypto-option card h-100 text-center <?php echo $_GET['crypto'] === 'eth' ? 'selected' : ''; ?>" 
                                     onclick="selectCrypto('eth')" style="cursor: pointer;">
                                    <div class="card-body">
                                        <h4>Ξ Ethereum</h4>
                                        <div class="crypto-amount" id="eth-amount">Розраховується...</div>
                                        <small class="text-muted">ETH</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="crypto-option card h-100 text-center <?php echo $_GET['crypto'] === 'sol' ? 'selected' : ''; ?>" 
                                     onclick="selectCrypto('sol')" style="cursor: pointer;">
                                    <div class="card-body">
                                        <h4>◎ Solana</h4>
                                        <div class="crypto-amount" id="sol-amount">Розраховується...</div>
                                        <small class="text-muted">SOL</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Реквізити для оплати -->
                    <div id="payment-details" class="d-none">
                        <div class="payment-details-card card border-success">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">Надішліть точну суму на вказану адресу</h5>
                            </div>
                            <div class="card-body">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <p><strong>Адреса гаманця:</strong></p>
                                        <div class="input-group mb-2">
                                            <input type="text" class="form-control" id="wallet-address" readonly>
                                            <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard('wallet-address')">
                                                Копіювати
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>Сума для оплати:</strong></p>
                                        <div class="input-group mb-2">
                                            <input type="text" class="form-control" id="crypto-amount" readonly>
                                            <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard('crypto-amount')">
                                                Копіювати
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="alert alert-info">
                                    <h6>⚡ Важливо:</h6>
                                    <ul class="mb-0">
                                        <li>Надсилайте <strong>точно вказану суму</strong></li>
                                        <li>Платіж буде підтверджено протягом <strong>15-60 хвилин</strong></li>
                                        <li>Збережіть хеш транзакції для перевірки</li>
                                    </ul>
                                </div>
                                
                                <!-- Форма для введення хеша транзакції -->
                                <form method="POST" action="/cabinet/confirm-crypto.php" class="mt-4">
                                    <input type="hidden" name="payment_id" value="<?php echo htmlspecialchars($paymentId); ?>">
                                    <input type="hidden" name="crypto_type" id="crypto-type">
                                    
                                    <div class="mb-3">
                                        <label for="tx_hash" class="form-label">Хеш транзакції (Transaction Hash):</label>
                                        <input type="text" class="form-control" id="tx_hash" name="tx_hash" 
                                               placeholder="Введіть хеш вашої транзакції" required>
                                        <small class="form-text text-muted">
                                            Знаходиться в деталях транзакції у вашому криптогаманці
                                        </small>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-success">
                                        ✅ Підтвердити оплату
                                    </button>
                                    <a href="/cabinet/payment.php" class="btn btn-secondary">Скасувати</a>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- QR-код для швидкої оплати (з'явиться після вибору валюти) -->
                    <div id="qr-code-container" class="text-center mt-4 d-none">
                        <h5>Скануйте для оплати:</h5>
                        <div id="qr-code"></div>
                    </div>
                </div>
            </div>
            
            <!-- Інструкція -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5>📖 Як оплатити криптовалютою:</h5>
                </div>
                <div class="card-body">
                    <ol>
                        <li>Оберіть криптовалюту вище</li>
                        <li>Скопіюйте адресу гаманця та точну суму</li>
                        <li>Відкрийте свій криптогаманець (Trust Wallet, MetaMask, Phantom тощо)</li>
                        <li>Надішліть вказану суму на вказану адресу</li>
                        <li>Після відправки введіть хеш транзакції та натисніть "Підтвердити оплату"</li>
                        <li>Чекайте підтвердження (зазвичай 15-60 хвилин)</li>
                    </ol>
                    
                    <div class="alert alert-warning">
                        <strong>⚠️ Увага:</strong> Не надсилайте тестові транзакції. Кожна транзакція має мережеву комісію.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Крипто-адреси (винесені в окремий файл в реальному проекті)
const cryptoAddresses = {
    btc: 'bc1pyse0u25exwxmhumtynavqy5zxk0jmqu47l46ylhu43eg8uukztpslfnwz5',
    eth: '0x87E5037E4C50298892c8477E96BA615471c1f51a',
    sol: 'Cp6JefA5AjWmEhm2oKkmRv8gNzVC2h2ktXaSeAZLTotN'
};

// Поточні курси (в реальному проекті - API запит)
let exchangeRates = {
    btc: 0,
    eth: 0,
    sol: 0
};

// Ініціалізація
document.addEventListener('DOMContentLoaded', function() {
    // Запит курсів (симуляція)
    simulateExchangeRates();
    
    // Обробка параметра URL
    const urlParams = new URLSearchParams(window.location.search);
    const selectedCrypto = urlParams.get('crypto');
    if (selectedCrypto && ['btc', 'eth', 'sol'].includes(selectedCrypto)) {
        selectCrypto(selectedCrypto);
    }
});

function simulateExchangeRates() {
    // Симуляція курсів (в реальному проекті - запит до API)
    exchangeRates.btc = 4500000; // 1 BTC = 4,500,000 UAH
    exchangeRates.eth = 250000;  // 1 ETH = 250,000 UAH
    exchangeRates.sol = 7000;    // 1 SOL = 7,000 UAH
    
    // Оновлення сум
    const amountUAH = <?php echo $payment['amount']; ?>;
    
    document.getElementById('btc-amount').textContent = 
        (amountUAH / exchangeRates.btc).toFixed(8) + ' BTC';
    document.getElementById('eth-amount').textContent = 
        (amountUAH / exchangeRates.eth).toFixed(6) + ' ETH';
    document.getElementById('sol-amount').textContent = 
        (amountUAH / exchangeRates.sol).toFixed(4) + ' SOL';
}

function selectCrypto(crypto) {
    // Оновлення URL
    const url = new URL(window.location);
    url.searchParams.set('crypto', crypto);
    window.history.pushState({}, '', url);
    
    // Скидаємо вибір
    document.querySelectorAll('.crypto-option').forEach(el => {
        el.classList.remove('selected', 'border-success');
        el.classList.add('border-light');
    });
    
    // Встановлюємо новий вибір
    const selectedEl = document.querySelector(`.crypto-option[onclick*="${crypto}"]`);
    selectedEl.classList.remove('border-light');
    selectedEl.classList.add('selected', 'border-success');
    
    // Показуємо деталі оплати
    showPaymentDetails(crypto);
}

function showPaymentDetails(crypto) {
    const amountUAH = <?php echo $payment['amount']; ?>;
    let cryptoAmount = 0;
    let cryptoName = '';
    
    switch(crypto) {
        case 'btc':
            cryptoAmount = (amountUAH / exchangeRates.btc).toFixed(8);
            cryptoName = 'Bitcoin (BTC)';
            break;
        case 'eth':
            cryptoAmount = (amountUAH / exchangeRates.eth).toFixed(6);
            cryptoName = 'Ethereum (ETH)';
            break;
        case 'sol':
            cryptoAmount = (amountUAH / exchangeRates.sol).toFixed(4);
            cryptoName = 'Solana (SOL)';
            break;
    }
    
    // Оновлюємо поля форми
    document.getElementById('wallet-address').value = cryptoAddresses[crypto];
    document.getElementById('crypto-amount').value = cryptoAmount;
    document.getElementById('crypto-type').value = crypto;
    
    // Генеруємо QR-код
    generateQRCode(crypto, cryptoAmount, cryptoAddresses[crypto]);
    
    // Показуємо блоки
    document.getElementById('payment-details').classList.remove('d-none');
    document.getElementById('qr-code-container').classList.remove('d-none');
}

function generateQRCode(crypto, amount, address) {
    // Формуємо текст для QR-коду
    let qrText = '';
    switch(crypto) {
        case 'btc':
            qrText = `bitcoin:${address}?amount=${amount}`;
            break;
        case 'eth':
            qrText = `ethereum:${address}?value=${amount}`;
            break;
        case 'sol':
            qrText = `solana:${address}?amount=${amount}`;
            break;
    }
    
    // Генеруємо QR-код (використовуємо бібліотеку qrcode.js)
    const qrContainer = document.getElementById('qr-code');
    qrContainer.innerHTML = '';
    
    // Якщо бібліотека підключена
    if (typeof QRCode !== 'undefined') {
        new QRCode(qrContainer, {
            text: qrText,
            width: 200,
            height: 200,
            colorDark : "#000000",
            colorLight : "#ffffff",
            correctLevel : QRCode.CorrectLevel.H
        });
    } else {
        qrContainer.innerHTML = `<p class="text-muted">QR-код: ${qrText}</p>`;
    }
}

function copyToClipboard(elementId) {
    const element = document.getElementById(elementId);
    element.select();
    element.setSelectionRange(0, 99999); // Для мобільних пристроїв
    
    navigator.clipboard.writeText(element.value)
        .then(() => {
            // Показуємо повідомлення про успіх
            const originalText = element.nextElementSibling.innerHTML;
            element.nextElementSibling.innerHTML = 'Скопійовано!';
            
            setTimeout(() => {
                element.nextElementSibling.innerHTML = originalText;
            }, 2000);
        })
        .catch(err => {
            console.error('Помилка копіювання: ', err);
        });
}
</script>

<style>
.crypto-option {
    transition: all 0.3s;
    border: 2px solid #e9ecef;
}
.crypto-option:hover {
    border-color: #42947b;
    transform: translateY(-5px);
}
.crypto-option.selected {
    border-color: #42947b !important;
    box-shadow: 0 5px 15px rgba(66, 148, 123, 0.2);
}
.crypto-amount {
    font-size: 18px;
    font-weight: bold;
    color: #42947b;
    margin: 10px 0;
}
.payment-details-card {
    border-width: 2px;
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>