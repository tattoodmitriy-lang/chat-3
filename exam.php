<?php
// /cabinet/exam.php
define('PERMITTED', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/exam-functions.php';

// Перевірка авторизації
if (!Auth::check()) {
    redirect('/login.php', 'Будь ласка, увійдіть для доступу до екзамену', 'error');
}

$user = Auth::getUser();
$examType = ($user['role'] == 'master') ? 'master' : 'studio';

// Перевірити, чи може користувач складати екзамен
$canExam = canTakeExam($user['id'], $examType);
if (!$canExam['success']) {
    redirect('/cabinet/', $canExam['message'], 'error');
}

// Почати або продовжити екзамен
if (isset($_GET['start']) && $_GET['start'] == 'true') {
    $examData = startExamAttempt($user['id'], $examType);
    
    if (!$examData['success']) {
        redirect('/cabinet/', $examData['message'], 'error');
    }
    
    $_SESSION['exam_attempt_id'] = $examData['attempt_id'];
    $_SESSION['exam_questions'] = $examData['questions'];
    $_SESSION['exam_started'] = time();
    $_SESSION['exam_time_limit'] = $examData['time_limit'] * 60; // Переводимо в секунди
    
    redirect('/cabinet/exam.php?question=1');
}

// Отримати ID спроби
$attemptId = $_SESSION['exam_attempt_id'] ?? null;
if (!$attemptId) {
    // Перевірити активну спробу в БД
    $activeAttempt = $db->getRow(
        "SELECT id FROM exam_attempts 
         WHERE user_id = ? AND exam_type = ? AND time_finished IS NULL",
        [$user['id'], $examType]
    );
    
    if ($activeAttempt) {
        $_SESSION['exam_attempt_id'] = $activeAttempt['id'];
        $attemptId = $activeAttempt['id'];
    } else {
        redirect('/cabinet/exam.php?start=true');
    }
}

// Отримати номер поточного питання
$currentQuestion = isset($_GET['question']) ? (int)$_GET['question'] : 1;
if ($currentQuestion < 1) $currentQuestion = 1;

// Обробка відповіді на попереднє питання
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['answer']) && isset($_POST['question_id'])) {
    $saveResult = saveAnswer($attemptId, $_POST['question_id'], $_POST['answer']);
    
    if ($saveResult['success']) {
        // Перейти до наступного питання
        $nextQuestion = $currentQuestion + 1;
        if ($nextQuestion > 40) {
            // Завершити екзамен
            redirect('/cabinet/exam.php?finish=true');
        }
        redirect('/cabinet/exam.php?question=' . $nextQuestion);
    }
}

// Обробка завершення екзамену
if (isset($_GET['finish']) && $_GET['finish'] == 'true') {
    $result = finishExam($attemptId);
    
    if ($result['success']) {
        // Очистити сесію екзамену
        unset($_SESSION['exam_attempt_id'], $_SESSION['exam_questions'], 
               $_SESSION['exam_started'], $_SESSION['exam_time_limit']);
        
        // Перенаправити на сторінку результату
        $_SESSION['exam_result'] = $result;
        redirect('/cabinet/exam-result.php');
    }
}

// Отримати поточне питання
$questionData = getCurrentQuestion($attemptId, $currentQuestion);
if (!$questionData['success']) {
    redirect('/cabinet/', $questionData['message'], 'error');
}
$question = $questionData['question'];

// Розрахунок часу, що залишився
$timeLeft = 0;
if (isset($_SESSION['exam_started']) && isset($_SESSION['exam_time_limit'])) {
    $elapsed = time() - $_SESSION['exam_started'];
    $timeLeft = max(0, $_SESSION['exam_time_limit'] - $elapsed);
    
    // Автоматичне завершення при закінченні часу
    if ($timeLeft <= 0) {
        $result = finishExam($attemptId);
        unset($_SESSION['exam_attempt_id'], $_SESSION['exam_questions'], 
               $_SESSION['exam_started'], $_SESSION['exam_time_limit']);
        $_SESSION['exam_result'] = $result;
        redirect('/cabinet/exam-result.php');
    }
}

// Захист від копіювання та DevTools (JavaScript буде в окремому файлі)
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Онлайн-іспит DERMASAFE</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Стилі для екзамену -->
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .exam-container {
            max-width: 900px;
            margin: 20px auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .exam-header {
            background-color: <?php echo getAccentColor(); ?>;
            color: white;
            padding: 15px 20px;
            position: relative;
        }
        
        .timer-container {
            background: rgba(0,0,0,0.2);
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 1.2em;
            font-weight: bold;
        }
        
        .timer-critical {
            color: #ffcccc;
            animation: pulse 1s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        
        .question-container {
            padding: 30px;
        }
        
        .question-text {
            font-size: 1.2em;
            line-height: 1.6;
            margin-bottom: 25px;
            padding: 15px;
            background: #f8f9fa;
            border-left: 4px solid <?php echo getAccentColor(); ?>;
            border-radius: 5px;
        }
        
        .question-number {
            color: <?php echo getAccentColor(); ?>;
            font-weight: bold;
            margin-right: 10px;
        }
        
        .answer-option {
            margin: 10px 0;
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .answer-option:hover {
            border-color: <?php echo getAccentColor(); ?>;
            background: #f8f9fa;
        }
        
        .answer-option.selected {
            border-color: <?php echo getAccentColor(); ?>;
            background: rgba(66, 148, 123, 0.1);
        }
        
        .answer-option input[type="radio"] {
            display: none;
        }
        
        .option-label {
            font-weight: 500;
            margin-right: 10px;
            color: <?php echo getAccentColor(); ?>;
        }
        
        .progress-container {
            padding: 15px 20px;
            border-top: 1px solid #dee2e6;
            background: #f8f9fa;
        }
        
        .progress-bar {
            height: 10px;
            border-radius: 5px;
        }
        
        .btn-exam {
            background-color: <?php echo getAccentColor(); ?>;
            border-color: <?php echo getAccentColor(); ?>;
            color: white;
            padding: 10px 30px;
            font-weight: 500;
        }
        
        .btn-exam:hover {
            background-color: #367a6a;
            border-color: #367a6a;
        }
        
        .exam-warning {
            background: #fff3cd;
            border: 1px solid #ffecb5;
            color: #856404;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 0.9em;
        }
        
        /* Мобільні стилі */
        @media (max-width: 768px) {
            .exam-container {
                margin: 10px;
                border-radius: 5px;
            }
            
            .question-container {
                padding: 15px;
            }
            
            .question-text {
                font-size: 1.1em;
                padding: 10px;
            }
            
            .answer-option {
                padding: 12px;
                font-size: 0.95em;
            }
        }
        
        /* Заборона виділення тексту */
        .no-select {
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
            user-select: none;
        }
    </style>
</head>
<body class="no-select" oncontextmenu="return false;">
    <div class="exam-container">
        <!-- Заголовок з таймером -->
        <div class="exam-header">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h4 class="mb-0">
                        <i class="fas fa-graduation-cap"></i>
                        Онлайн-іспит DERMASAFE
                        <small class="d-block"><?php echo $examType == 'master' ? 'Тату-майстер' : 'Тату-студія'; ?></small>
                    </h4>
                </div>
                <div class="col-md-6 text-end">
                    <div class="timer-container <?php echo $timeLeft < 300 ? 'timer-critical' : ''; ?>">
                        <i class="fas fa-clock"></i>
                        <span id="exam-timer"><?php echo formatExamTime($timeLeft); ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Попередження про захист -->
        <div class="exam-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Увага!</strong> Під час екзамену заборонено: копіювати текст, відкривати DevTools (F12), 
            переключатися між вкладками, оновлювати сторінку. Порушення призведе до автоматичного завершення екзамену.
        </div>
        
        <!-- Прогрес-бар -->
        <div class="progress-container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    Питання <span class="question-number"><?php echo $question['current_number']; ?></span>
                    з <span class="question-number"><?php echo $question['total_questions']; ?></span>
                    <small>(Модуль <?php echo $question['module']; ?>: 
                    <?php echo $examType == 'master' ? getMasterModuleName($question['module']) : getStudioModuleName($question['module']); ?>)</small>
                </div>
                <div class="col-md-6">
                    <div class="progress">
                        <div class="progress-bar" 
                             role="progressbar" 
                             style="width: <?php echo ($question['current_number'] / $question['total_questions']) * 100; ?>%; background-color: <?php echo getAccentColor(); ?>;"
                             aria-valuenow="<?php echo $question['current_number']; ?>" 
                             aria-valuemin="0" 
                             aria-valuemax="<?php echo $question['total_questions']; ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Форма з питанням -->
        <div class="question-container">
            <form id="exam-form" method="POST" action="">
                <input type="hidden" name="question_id" value="<?php echo e($question['id']); ?>">
                
                <!-- Текст питання -->
                <div class="question-text">
                    <?php echo nl2br(e($question['question_text'])); ?>
                </div>
                
                <!-- Варіанти відповідей -->
                <div class="answer-options">
                    <?php
                    $options = [
                        'A' => $question['option_a'],
                        'B' => $question['option_b'],
                        'C' => $question['option_c'],
                        'D' => $question['option_d']
                    ];
                    
                    foreach ($options as $letter => $text):
                        $isSelected = ($question['previous_answer'] == $letter);
                    ?>
                    <div class="answer-option <?php echo $isSelected ? 'selected' : ''; ?>" 
                         onclick="selectAnswer('<?php echo $letter; ?>')">
                        <input type="radio" 
                               name="answer" 
                               id="answer_<?php echo $letter; ?>" 
                               value="<?php echo $letter; ?>"
                               <?php echo $isSelected ? 'checked' : ''; ?>>
                        <label for="answer_<?php echo $letter; ?>" class="option-label"><?php echo $letter; ?>.</label>
                        <?php echo e($text); ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Кнопки навігації -->
                <div class="d-flex justify-content-between mt-4">
                    <?php if ($question['current_number'] > 1): ?>
                    <a href="/cabinet/exam.php?question=<?php echo $question['current_number'] - 1; ?>" 
                       class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Попереднє питання
                    </a>
                    <?php else: ?>
                    <div></div> <!-- Пустий div для вирівнювання -->
                    <?php endif; ?>
                    
                    <button type="button" 
                            class="btn btn-exam" 
                            id="next-btn"
                            onclick="submitAnswer()"
                            <?php echo !$question['previous_answer'] ? 'disabled' : ''; ?>>
                        <?php if ($question['current_number'] == $question['total_questions']): ?>
                            Завершити екзамен <i class="fas fa-check"></i>
                        <?php else: ?>
                            Наступне питання <i class="fas fa-arrow-right"></i>
                        <?php endif; ?>
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Футер -->
        <div class="progress-container text-center">
            <small class="text-muted">
                <i class="fas fa-shield-alt"></i> Система захисту активована.
                ID спроби: <?php echo $attemptId; ?>
            </small>
        </div>
    </div>
    
    <!-- Bootstrap & Font Awesome -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    <!-- Власний JS для екзамену -->
    <script src="/assets/js/exam.js"></script>
    
    <script>
        // Глобальні змінні для JS
        var examTimeLeft = <?php echo $timeLeft; ?>;
        var attemptId = '<?php echo $attemptId; ?>';
        
        // Функція вибору відповіді
        function selectAnswer(letter) {
            // Зняти виділення з усіх варіантів
            document.querySelectorAll('.answer-option').forEach(function(el) {
                el.classList.remove('selected');
            });
            
            // Виділити обраний варіант
            var selectedOption = document.querySelector('.answer-option[onclick*="' + letter + '"]');
            if (selectedOption) {
                selectedOption.classList.add('selected');
                document.getElementById('answer_' + letter).checked = true;
                
                // Активувати кнопку "Далі"
                document.getElementById('next-btn').disabled = false;
                
                // Автозбереження відповіді через AJAX
                saveAnswerAjax('<?php echo $question['id']; ?>', letter);
            }
        }
        
        // Автозбереження відповіді
        function saveAnswerAjax(questionId, answer) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '/cabinet/exam-process.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send('action=save_answer&attempt_id=' + attemptId + 
                     '&question_id=' + questionId + '&answer=' + answer);
        }
        
        // Відправка форми
        function submitAnswer() {
            document.getElementById('exam-form').submit();
        }
        
        // Ініціалізація - вибрати попередню відповідь
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($question['previous_answer']): ?>
            selectAnswer('<?php echo $question['previous_answer']; ?>');
            <?php endif; ?>
        });
    </script>
</body>
</html>