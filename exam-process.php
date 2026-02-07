<?php
// /cabinet/exam-process.php
define('PERMITTED', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/exam-functions.php';

// Тільки AJAX-запити
if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || 
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
    die('Доступ заборонено');
}

// Перевірка авторизації
if (!Auth::check()) {
    echo json_encode(['success' => false, 'message' => 'Не авторизовано']);
    exit;
}

$user = Auth::getUser();
$action = $_POST['action'] ?? '';

header('Content-Type: application/json');

switch ($action) {
    case 'save_answer':
        $attemptId = $_POST['attempt_id'] ?? 0;
        $questionId = $_POST['question_id'] ?? 0;
        $answer = $_POST['answer'] ?? '';
        
        // Перевірка, чи належить спроба користувачеві
        $attempt = $db->getRow(
            "SELECT user_id FROM exam_attempts WHERE id = ?",
            [$attemptId]
        );
        
        if (!$attempt || $attempt['user_id'] != $user['id']) {
            echo json_encode(['success' => false, 'message' => 'Недійсна спроба']);
            exit;
        }
        
        // Зберегти відповідь
        $result = saveAnswer($attemptId, $questionId, $answer);
        echo json_encode($result);
        break;
        
    case 'check_time':
        $attemptId = $_POST['attempt_id'] ?? 0;
        
        // Отримати час початку з бази
        $attempt = $db->getRow(
            "SELECT time_started, exam_type FROM exam_attempts WHERE id = ? AND user_id = ?",
            [$attemptId, $user['id']]
        );
        
        if (!$attempt) {
            echo json_encode(['success' => false, 'time_left' => 0]);
            exit;
        }
        
        $timeLimit = ($attempt['exam_type'] == 'master') ? EXAM_MASTER_TIME : EXAM_STUDIO_TIME;
        $timeLimitSeconds = $timeLimit * 60;
        
        $startTime = strtotime($attempt['time_started']);
        $elapsed = time() - $startTime;
        $timeLeft = max(0, $timeLimitSeconds - $elapsed);
        
        // Автоматичне завершення при закінченні часу
        if ($timeLeft <= 0) {
            finishExam($attemptId);
            echo json_encode(['success' => true, 'time_left' => 0, 'finished' => true]);
        } else {
            echo json_encode(['success' => true, 'time_left' => $timeLeft]);
        }
        break;
        
    case 'ping':
        // Простий пінг для відстеження активності
        echo json_encode(['success' => true, 'timestamp' => time()]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Невідома дія']);
}
?>