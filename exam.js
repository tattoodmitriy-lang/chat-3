// /assets/js/exam.js
/**
 * Система захисту екзамену DERMASAFE
 * Захист від копіювання, DevTools, перемикання вкладок
 */

// ===================== КОНФІГУРАЦІЯ =====================
const EXAM_CONFIG = {
    pingInterval: 30000,        // Інтервал пінгу (30 секунд)
    inactivityLimit: 120000,    // Ліміт неактивності (2 хвилини)
    tabSwitchLimit: 3,          // Максимум перемикань вкладок
    devToolsCheckInterval: 1000 // Перевірка DevTools (1 секунда)
};

// ===================== ГЛОБАЛЬНІ ЗМІННІ =====================
let examTimer;
let pingTimer;
let inactivityTimer;
let devToolsCheckTimer;
let lastActivity = Date.now();
let tabSwitchCount = 0;
let isDevToolsOpen = false;
let timeLeft = window.examTimeLeft || 3600;

// ===================== ОСНОВНА ІНІЦІАЛІЗАЦІЯ =====================
document.addEventListener('DOMContentLoaded', function() {
    // Ініціалізація таймера
    updateTimerDisplay();
    startTimer();
    
    // Запуск систем захисту
    startPingSystem();
    startInactivityMonitoring();
    startDevToolsDetection();
    setupCopyProtection();
    setupTabSwitchProtection();
    setupContextMenuProtection();
    setupKeyboardProtection();
    
    // Відстеження активності
    setupActivityTracking();
    
    // Попередження при закритті сторінки
    setupBeforeUnloadWarning();
});

// ===================== ТАЙМЕР ЕКЗАМЕНУ =====================
function startTimer() {
    examTimer = setInterval(function() {
        if (timeLeft <= 0) {
            clearInterval(examTimer);
            finishExamByTimeout();
            return;
        }
        
        timeLeft--;
        updateTimerDisplay();
        
        // Оновлення через AJAX кожну хвилину
        if (timeLeft % 60 === 0) {
            updateTimeFromServer();
        }
        
        // Критичний залишок часу (менше 5 хвилин)
        if (timeLeft === 300) {
            showCriticalTimeWarning();
        }
        
    }, 1000);
}

function updateTimerDisplay() {
    const timerElement = document.getElementById('exam-timer');
    if (!timerElement) return;
    
    const minutes = Math.floor(timeLeft / 60);
    const seconds = timeLeft % 60;
    
    timerElement.textContent = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    
    // Додати клас для критичного часу
    if (timeLeft < 300) {
        timerElement.parentElement.classList.add('timer-critical');
    } else {
        timerElement.parentElement.classList.remove('timer-critical');
    }
}

function updateTimeFromServer() {
    if (!window.attemptId) return;
    
    fetch('/cabinet/exam-process.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: `action=check_time&attempt_id=${window.attemptId}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            if (data.finished) {
                window.location.href = '/cabinet/exam-result.php';
                return;
            }
            
            // Синхронізація часу з сервером
            timeLeft = data.time_left;
            updateTimerDisplay();
        }
    })
    .catch(error => console.error('Помилка синхронізації часу:', error));
}

// ===================== СИСТЕМА ПІНГУ (АКТИВНІСТЬ) =====================
function startPingSystem() {
    sendPing();
    pingTimer = setInterval(sendPing, EXAM_CONFIG.pingInterval);
}

function sendPing() {
    if (!window.attemptId) return;
    
    fetch('/cabinet/exam-process.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: `action=ping&attempt_id=${window.attemptId}`
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            console.warn('Пінг не пройшов');
        }
    })
    .catch(error => console.error('Помилка пінгу:', error));
}

// ===================== МОНІТОРИНГ НЕАКТИВНОСТІ =====================
function startInactivityMonitoring() {
    inactivityTimer = setInterval(checkInactivity, 10000); // Перевірка кожні 10 секунд
}

function checkInactivity() {
    const now = Date.now();
    const inactiveTime = now - lastActivity;
    
    if (inactiveTime > EXAM_CONFIG.inactivityLimit) {
        showWarning('Ви неактивні більше 2 хвилин. Екзамен буде завершено через 30 секунд.');
        
        // Автоматичне завершення через 30 секунд
        setTimeout(() => {
            finishExamByInactivity();
        }, 30000);
    } else if (inactiveTime > 60000) {
        showWarning('Ви неактивні більше 1 хвилини. Будь ласка, продовжіть екзамен.');
    }
}

function setupActivityTracking() {
    // Відстеження кліків
    document.addEventListener('click', updateActivity);
    document.addEventListener('mousemove', updateActivity);
    document.addEventListener('keypress', updateActivity);
    document.addEventListener('scroll', updateActivity);
    document.addEventListener('touchstart', updateActivity);
}

function updateActivity() {
    lastActivity = Date.now();
}

// ===================== ЗАХИСТ ВІД DEVTOOLS =====================
function startDevToolsDetection() {
    devToolsCheckTimer = setInterval(checkDevTools, EXAM_CONFIG.devToolsCheckInterval);
}

function checkDevTools() {
    const widthThreshold = window.outerWidth - window.innerWidth > 160;
    const heightThreshold = window.outerHeight - window.innerHeight > 160;
    
    // Перевірка за розміром вікна
    if (widthThreshold || heightThreshold) {
        if (!isDevToolsOpen) {
            isDevToolsOpen = true;
            handleDevToolsOpen();
        }
    } else {
        isDevToolsOpen = false;
    }
    
    // Додаткова перевірка за debugger
    (function() {
        const startTime = new Date();
        debugger; // eslint-disable-line no-debugger
        const endTime = new Date();
        
        if ((endTime - startTime) > 100) {
            handleDevToolsOpen();
        }
    })();
}

function handleDevToolsOpen() {
    tabSwitchCount += 2; // Штраф за DevTools
    showWarning('Виявлено відкриття інструментів розробника. Це порушення правил екзамену.');
    
    if (tabSwitchCount >= EXAM_CONFIG.tabSwitchLimit) {
        finishExamByViolation('Відкриття DevTools');
    }
}

// ===================== ЗАХИСТ ВІД КОПІЮВАННЯ =====================
function setupCopyProtection() {
    // Блокування виділення тексту
    document.addEventListener('selectstart', function(e) {
        showWarning('Копіювання тексту заборонено під час екзамену.');
        e.preventDefault();
        return false;
    });
    
    // Блокування контекстного меню
    document.addEventListener('contextmenu', function(e) {
        showWarning('Контекстне меню заборонено.');
        e.preventDefault();
        return false;
    });
    
    // Блокування комбінацій клавіш Ctrl+C, Ctrl+V, Ctrl+A
    document.addEventListener('keydown', function(e) {
        // Ctrl+C, Ctrl+V, Ctrl+A
        if (e.ctrlKey && (e.key === 'c' || e.key === 'v' || e.key === 'a')) {
            showWarning('Комбінація клавіш ' + e.key.toUpperCase() + ' заборонена.');
            e.preventDefault();
            return false;
        }
        
        // Print Screen
        if (e.key === 'PrintScreen' || (e.ctrlKey && e.key === 'p')) {
            showWarning('Створення скріншотів заборонено.');
            e.preventDefault();
            return false;
        }
    });
}

// ===================== ЗАХИСТ ВІД ПЕРЕМИКАННЯ ВКЛАДОК =====================
function setupTabSwitchProtection() {
    // Відстеження виходу з фокусу
    document.addEventListener('visibilitychange', function() {
        if (document.hidden) {
            tabSwitchCount++;
            showWarning(`Ви переключили вкладку. Порушення ${tabSwitchCount}/${EXAM_CONFIG.tabSwitchLimit}`);
            
            if (tabSwitchCount >= EXAM_CONFIG.tabSwitchLimit) {
                finishExamByViolation('Перемикання вкладок');
            }
        }
    });
    
    // Відстеження blur (втрати фокусу)
    window.addEventListener('blur', function() {
        if (!document.hidden) {
            tabSwitchCount++;
            showWarning(`Ви вийшли з вікна екзамену. Порушення ${tabSwitchCount}/${EXAM_CONFIG.tabSwitchLimit}`);
            
            if (tabSwitchCount >= EXAM_CONFIG.tabSwitchLimit) {
                finishExamByViolation('Вихід з вікна екзамену');
            }
        }
    });
}

// ===================== ІНШІ ЗАХИСТИ =====================
function setupContextMenuProtection() {
    document.addEventListener('contextmenu', function(e) {
        e.preventDefault();
        showWarning('Контекстне меню заборонено під час екзамену.');
        return false;
    });
}

function setupKeyboardProtection() {
    document.addEventListener('keydown', function(e) {
        // Блокування F12, Ctrl+Shift+I, Ctrl+Shift+J, Ctrl+U
        if (e.key === 'F12' || 
            (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'i' || e.key === 'J' || e.key === 'j')) ||
            (e.ctrlKey && e.key === 'U')) {
            e.preventDefault();
            showWarning('Спробу відкрити інструменти розробника зафіксовано.');
            return false;
        }
    });
}

function setupBeforeUnloadWarning() {
    window.addEventListener('beforeunload', function(e) {
        const message = 'Якщо ви закриєте сторінку, екзамен буде завершено автоматично. Ви впевнені?';
        e.returnValue = message;
        return message;
    });
}

// ===================== ОБРОБКА ПОРУШЕНЬ =====================
function finishExamByTimeout() {
    showFinalWarning('Час екзамену вийшов. Екзамен завершено автоматично.');
    setTimeout(() => {
        window.location.href = '/cabinet/exam.php?finish=true';
    }, 3000);
}

function finishExamByInactivity() {
    showFinalWarning('Екзамен завершено через неактивність.');
    setTimeout(() => {
        window.location.href = '/cabinet/exam.php?finish=true';
    }, 2000);
}

function finishExamByViolation(reason) {
    showFinalWarning(`Екзамен завершено через порушення правил: ${reason}`);
    
    // Відправити лог порушення на сервер
    fetch('/cabinet/exam-process.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: `action=violation&attempt_id=${window.attemptId}&reason=${encodeURIComponent(reason)}`
    });
    
    setTimeout(() => {
        window.location.href = '/cabinet/exam.php?finish=true';
    }, 2000);
}

// ===================== СПОВІЩЕННЯ =====================
function showWarning(message) {
    // Створення сповіщення
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-warning alert-dismissible fade show fixed-top mx-auto mt-3';
    alertDiv.style.cssText = 'max-width: 500px; left: 50%; transform: translateX(-50%); z-index: 9999;';
    
    alertDiv.innerHTML = `
        <i class="fas fa-exclamation-triangle me-2"></i>
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.body.appendChild(alertDiv);
    
    // Автоматичне видалення через 5 секунд
    setTimeout(() => {
        if (alertDiv.parentNode) {
            const bsAlert = new bootstrap.Alert(alertDiv);
            bsAlert.close();
        }
    }, 5000);
}

function showCriticalTimeWarning() {
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-danger alert-dismissible fade show fixed-top mx-auto mt-3';
    alertDiv.style.cssText = 'max-width: 500px; left: 50%; transform: translateX(-50%); z-index: 9999;';
    
    alertDiv.innerHTML = `
        <i class="fas fa-clock me-2"></i>
        <strong>Увага!</strong> Залишилось менше 5 хвилин до завершення екзамену!
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.body.appendChild(alertDiv);
}

function showFinalWarning(message) {
    // Блокування всіх елементів
    document.querySelectorAll('input, button, a, select, textarea').forEach(el => {
        el.disabled = true;
        el.style.pointerEvents = 'none';
        el.style.opacity = '0.5';
    });
    
    // Повідомлення на весь екран
    const overlay = document.createElement('div');
    overlay.className = 'position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center';
    overlay.style.cssText = 'background: rgba(0,0,0,0.85); z-index: 99999;';
    
    overlay.innerHTML = `
        <div class="text-center text-white p-5 rounded" style="background: #dc3545; max-width: 90%;">
            <i class="fas fa-ban fa-4x mb-4"></i>
            <h2 class="mb-3">ПОРУШЕННЯ ПРАВИЛ</h2>
            <p class="lead mb-4">${message}</p>
            <div class="spinner-border" role="status">
                <span class="visually-hidden">Завантаження...</span>
            </div>
            <p class="mt-3">Перенаправлення на сторінку результатів...</p>
        </div>
    `;
    
    document.body.appendChild(overlay);
}

// ===================== ЕКСПОРТ ФУНКЦІЙ (для HTML) =====================
// Функції, які викликаються з HTML
window.selectAnswer = function(letter) {
    // Функція вже визначена в exam.php
    // Це просто заглушка для уникнення помилок
    console.log('Відповідь обрана:', letter);
};

window.submitAnswer = function() {
    document.getElementById('exam-form').submit();
};

// Приховуємо всі логі в консолі
if (typeof console !== "undefined") {
    console.log = function() {};
    console.warn = function() {};
    console.error = function() {};
    console.info = function() {};
}

// ===================== АВТОЗАВАНТАЖЕННЯ =====================
// Автоматичний запуск при завантаженні
(function() {
    // Перевірка чи це сторінка екзамену
    if (document.querySelector('.exam-container')) {
        console.log('Система захисту екзамену DERMASAFE активована');
    }
})();