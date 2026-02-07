<?php
// /includes/exam-functions.php
if (!defined('PERMITTED')) {
    die('Доступ заборонено');
}

/**
 * Формування екзаменаційного тесту
 * @param string $examType 'master' або 'studio'
 * @return array Масив з 40 питань
 */
function generateExam($examType) {
    global $db;
    
    $tableName = ($examType == 'master') ? 'exam_questions_master' : 'exam_questions_studio';
    $questions = [];
    
    // Для кожного модуля (1-4)
    for ($module = 1; $module <= 4; $module++) {
        // 4 питання рівня A
        $questions = array_merge($questions, getRandomQuestions($tableName, $module, 'A', 4));
        
        // 4 питання рівня B
        $questions = array_merge($questions, getRandomQuestions($tableName, $module, 'B', 4));
        
        // 2 питання рівня C
        $questions = array_merge($questions, getRandomQuestions($tableName, $module, 'C', 2));
    }
    
    // Перемішати порядок питань (опційно, за бажанням)
    shuffle($questions);
    
    return $questions;
}

/**
 * Отримати випадкові питання з бази
 */
function getRandomQuestions($tableName, $module, $difficulty, $limit) {
    global $db;
    
    $sql = "SELECT id, question_id, question_text, option_a, option_b, option_c, option_d, 
                   correct_option, difficulty, module
            FROM $tableName 
            WHERE module = ? AND difficulty = ? AND is_active = 1
            ORDER BY RAND()
            LIMIT ?";
    
    $result = $db->getRows($sql, [$module, $difficulty, $limit]);
    
    // Прибрати правильну відповідь перед відправкою на фронтенд
    foreach ($result as &$question) {
        unset($question['correct_option']);
    }
    
    return $result;
}

/**
 * Почати нову спробу екзамену
 */
function startExamAttempt($userId, $examType) {
    global $db;
    
    // Перевірити, чи може користувач складати екзамен
    $canExam = canTakeExam($userId, $examType);
    if (!$canExam['success']) {
        return $canExam;
    }
    
    // Згенерувати питання
    $questions = generateExam($examType);
    if (count($questions) != 40) {
        return ['success' => false, 'message' => 'Не вдалося сформувати екзамен. Зверніться до адміністратора.'];
    }
    
    // Зберегти тільки ID питань
    $questionIds = array_column($questions, 'id');
    
    // Створити запис про спробу
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $deviceHash = hash('sha256', $ip . $userAgent);
    
    $db->query(
        "INSERT INTO exam_attempts 
         (user_id, exam_type, questions, time_started, ip_address, user_agent, device_hash) 
         VALUES (?, ?, ?, NOW(), ?, ?, ?)",
        [$userId, $examType, json_encode($questionIds), $ip, $userAgent, $deviceHash]
    );
    
    $attemptId = $db->lastInsertId();
    
    // Зменшити кількість спроб у профілі
    if ($examType == 'master') {
        $db->query(
            "UPDATE profiles_master 
             SET exam_attempts_left = exam_attempts_left - 1 
             WHERE user_id = ?",
            [$userId]
        );
    } else {
        $db->query(
            "UPDATE profiles_studio 
             SET exam_attempts_left = exam_attempts_left - 1 
             WHERE user_id = ?",
            [$userId]
        );
    }
    
    // Логування
    logAction($userId, 'exam_started', "Тип: $examType, Спроба ID: $attemptId");
    
    return [
        'success' => true,
        'attempt_id' => $attemptId,
        'questions' => $questions,
        'total_questions' => 40,
        'time_limit' => ($examType == 'master') ? EXAM_MASTER_TIME : EXAM_STUDIO_TIME
    ];
}

/**
 * Отримати поточне питання
 */
function getCurrentQuestion($attemptId, $questionNumber) {
    global $db;
    
    // Отримати спробу
    $attempt = $db->getRow(
        "SELECT questions, user_answers FROM exam_attempts WHERE id = ?",
        [$attemptId]
    );
    
    if (!$attempt) {
        return ['success' => false, 'message' => 'Спроба не знайдена'];
    }
    
    // Десереалізувати питання
    $questionIds = json_decode($attempt['questions'], true);
    $userAnswers = $attempt['user_answers'] ? json_decode($attempt['user_answers'], true) : [];
    
    if ($questionNumber < 1 || $questionNumber > count($questionIds)) {
        return ['success' => false, 'message' => 'Невірний номер питання'];
    }
    
    // Отримати питання з бази (без правильної відповіді)
    $questionId = $questionIds[$questionNumber - 1];
    $examType = getExamTypeByAttempt($attemptId);
    $tableName = ($examType == 'master') ? 'exam_questions_master' : 'exam_questions_studio';
    
    $question = $db->getRow(
        "SELECT id, question_id, question_text, option_a, option_b, option_c, option_d, 
                difficulty, module 
         FROM $tableName 
         WHERE id = ?",
        [$questionId]
    );
    
    if (!$question) {
        return ['success' => false, 'message' => 'Питання не знайдено'];
    }
    
    // Додати номер питання та загальну кількість
    $question['current_number'] = $questionNumber;
    $question['total_questions'] = count($questionIds);
    
    // Додати попередню відповідь (якщо є)
    $question['previous_answer'] = $userAnswers[$questionId] ?? null;
    
    return ['success' => true, 'question' => $question];
}

/**
 * Зберегти відповідь на питання
 */
function saveAnswer($attemptId, $questionId, $answer) {
    global $db;
    
    // Отримати поточні відповіді
    $attempt = $db->getRow(
        "SELECT user_answers FROM exam_attempts WHERE id = ?",
        [$attemptId]
    );
    
    if (!$attempt) {
        return ['success' => false, 'message' => 'Спроба не знайдена'];
    }
    
    $userAnswers = $attempt['user_answers'] ? json_decode($attempt['user_answers'], true) : [];
    $userAnswers[$questionId] = $answer;
    
    // Оновити у базі
    $db->query(
        "UPDATE exam_attempts SET user_answers = ? WHERE id = ?",
        [json_encode($userAnswers), $attemptId]
    );
    
    return ['success' => true];
}

/**
 * Завершити екзамен та перевірити результати
 */
function finishExam($attemptId) {
    global $db;
    
    // Отримати дані спроби
    $attempt = $db->getRow(
        "SELECT * FROM exam_attempts WHERE id = ?",
        [$attemptId]
    );
    
    if (!$attempt) {
        return ['success' => false, 'message' => 'Спроба не знайдена'];
    }
    
    if ($attempt['time_finished']) {
        return ['success' => false, 'message' => 'Екзамен вже завершено'];
    }
    
    // Розрахувати результат
    $result = calculateExamResult($attemptId);
    
    if (!$result['success']) {
        return $result;
    }
    
    // Оновити спробу
    $timeSpent = time() - strtotime($attempt['time_started']);
    $passed = ($result['score'] >= $result['passing_score']) ? 1 : 0;
    
    $db->query(
        "UPDATE exam_attempts 
         SET score = ?, passed = ?, time_finished = NOW(), time_spent_seconds = ?
         WHERE id = ?",
        [$result['score'], $passed, $timeSpent, $attemptId]
    );
    
    // Логування
    logAction($attempt['user_id'], 'exam_finished', 
        "Спроба ID: $attemptId, Результат: {$result['score']}/{$result['total']}, " . 
        ($passed ? 'Складено' : 'Не складено'));
    
    // Якщо складено успішно - створити сертифікат
    if ($passed) {
        createCertificate($attemptId, $attempt['user_id'], $attempt['exam_type'], $result['score']);
    }
    
    return [
        'success' => true,
        'passed' => $passed,
        'score' => $result['score'],
        'total' => $result['total'],
        'passing_score' => $result['passing_score'],
        'percentage' => round(($result['score'] / $result['total']) * 100, 1)
    ];
}

/**
 * Розрахувати результати екзамену
 */
function calculateExamResult($attemptId) {
    global $db;
    
    $attempt = $db->getRow(
        "SELECT * FROM exam_attempts WHERE id = ?",
        [$attemptId]
    );
    
    $examType = $attempt['exam_type'];
    $tableName = ($examType == 'master') ? 'exam_questions_master' : 'exam_questions_studio';
    $passingScore = ($examType == 'master') ? EXAM_MASTER_PASS : EXAM_STUDIO_PASS;
    
    // Отримати відповіді користувача
    $userAnswers = $attempt['user_answers'] ? json_decode($attempt['user_answers'], true) : [];
    
    // Отримати правильні відповіді для всіх питань у спробі
    $questionIds = json_decode($attempt['questions'], true);
    $questionIdsStr = implode(',', array_map('intval', $questionIds));
    
    $correctAnswers = $db->getRows(
        "SELECT id, correct_option FROM $tableName WHERE id IN ($questionIdsStr)"
    );
    
    // Створити масив правильних відповідей
    $correctMap = [];
    foreach ($correctAnswers as $ca) {
        $correctMap[$ca['id']] = $ca['correct_option'];
    }
    
    // Підрахунок балів
    $score = 0;
    foreach ($userAnswers as $questionId => $userAnswer) {
        if (isset($correctMap[$questionId]) && $correctMap[$questionId] === $userAnswer) {
            $score++;
        }
    }
    
    return [
        'success' => true,
        'score' => $score,
        'total' => count($questionIds),
        'passing_score' => $passingScore
    ];
}

/**
 * Отримати тип екзамену за ID спроби
 */
function getExamTypeByAttempt($attemptId) {
    global $db;
    
    $attempt = $db->getRow(
        "SELECT exam_type FROM exam_attempts WHERE id = ?",
        [$attemptId]
    );
    
    return $attempt['exam_type'] ?? null;
}

/**
 * Створити сертифікат після успішного екзамену
 */
function createCertificate($attemptId, $userId, $examType, $score) {
    global $db;
    
    // Отримати дані користувача
    if ($examType == 'master') {
        $userData = $db->getRow(
            "SELECT u.email, pm.full_name, pm.city, pm.country 
             FROM users u
             JOIN profiles_master pm ON u.id = pm.user_id
             WHERE u.id = ?",
            [$userId]
        );
        $displayName = $userData['full_name'];
    } else {
        $userData = $db->getRow(
            "SELECT u.email, ps.studio_name, ps.city, ps.country 
             FROM users u
             JOIN profiles_studio ps ON u.id = ps.user_id
             WHERE u.id = ?",
            [$userId]
        );
        $displayName = $userData['studio_name'];
    }
    
    // Генерація номера сертифіката
    $certNumber = generateCertificateNumber();
    
    // Визначити термін дії
    $issuedAt = date('Y-m-d');
    if ($examType == 'master') {
        $expiresAt = date('Y-m-d', strtotime('+12 months'));
    } else {
        $expiresAt = date('Y-m-d', strtotime('+24 months'));
    }
    
    // Створити запис сертифіката
    $db->query(
        "INSERT INTO certificates 
         (user_id, exam_attempt_id, type, certificate_number, 
          full_name, studio_name, city, country, 
          issued_at, expires_at, status) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'valid')",
        [
            $userId, $attemptId, $examType, $certNumber,
            $displayName, ($examType == 'studio' ? $displayName : null),
            $userData['city'], $userData['country'],
            $issuedAt, $expiresAt
        ]
    );
    
    $certificateId = $db->lastInsertId();
    
    // Додати до публічного реєстру
    $db->query(
        "INSERT INTO registry 
         (certificate_id, certificate_number, display_name, type, 
          city, country, issued_at, expires_at, status) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'valid')",
        [
            $certificateId, $certNumber, $displayName, $examType,
            $userData['city'], $userData['country'],
            $issuedAt, $expiresAt
        ]
    );
    
    // Оновити статус профілю
    if ($examType == 'master') {
        $db->query(
            "UPDATE profiles_master SET status = 'certified' WHERE user_id = ?",
            [$userId]
        );
    } else {
        $db->query(
            "UPDATE profiles_studio SET status = 'certified' WHERE user_id = ?",
            [$userId]
        );
    }
    
    logAction($userId, 'certificate_created', "Номер: $certNumber, Тип: $examType");
    
    return $certificateId;
}
?>