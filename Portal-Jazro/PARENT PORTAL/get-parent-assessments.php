<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/db.php';

function respond($code, $data) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if (
    empty($_SESSION['logged_in']) ||
    $_SESSION['logged_in'] !== true ||
    ($_SESSION['role'] ?? '') !== 'PARENT' ||
    empty($_SESSION['parent_id'])
) {
    respond(401, ['success' => false, 'message' => 'Please log in again.']);
}

$studentId = (int)($_GET['student_id'] ?? 0);
if ($studentId < 1) {
    respond(400, ['success' => false, 'message' => 'Please select a student first.']);
}

$studentCheck = $conn->prepare("
    SELECT student_id, student_name
    FROM student
    WHERE student_id = ? AND parent_id = ?
    LIMIT 1
");
$studentCheck->bind_param('ii', $studentId, $_SESSION['parent_id']);
$studentCheck->execute();
$student = $studentCheck->get_result()->fetch_assoc();
$studentCheck->close();

if (!$student) {
    respond(403, ['success' => false, 'message' => 'This student does not belong to your account.']);
}

$query = $conn->prepare("
    SELECT
        a.assessment_id,
        a.title,
        a.description,
        a.total_marks,
        a.status,
        a.module_id,
        m.module_name,
        (
            SELECT COUNT(*)
            FROM assessment_question q
            WHERE q.assessment_id = a.assessment_id
        ) AS question_count
    FROM assessment_access aa
    INNER JOIN assessment a ON a.assessment_id = aa.assessment_id
    LEFT JOIN module m ON m.module_id = a.module_id
    WHERE aa.student_id = ?
      AND aa.access_status = 'GRANTED'
    ORDER BY a.assessment_id DESC
");
$query->bind_param('i', $studentId);
$query->execute();
$result = $query->get_result();

$assessments = [];
while ($row = $result->fetch_assoc()) {
    $assessmentId = (int)$row['assessment_id'];

    $attemptQuery = $conn->prepare("
        SELECT result_id, attempt_number, score, percentage, completed_date
        FROM result_assessment
        WHERE assessment_id = ? AND student_id = ?
        ORDER BY attempt_number DESC
    ");
    $attemptQuery->bind_param('ii', $assessmentId, $studentId);
    $attemptQuery->execute();
    $attemptResult = $attemptQuery->get_result();

    $attemptHistory = [];
    while ($attempt = $attemptResult->fetch_assoc()) {
        $attemptHistory[] = [
            'result_id' => (int)$attempt['result_id'],
            'attempt_number' => (int)$attempt['attempt_number'],
            'score' => (float)$attempt['score'],
            'percentage' => (float)$attempt['percentage'],
            'passed' => (float)$attempt['percentage'] >= 50,
            'completed_date' => $attempt['completed_date']
        ];
    }
    $attemptQuery->close();

    $latestAttempt = $attemptHistory[0] ?? null;
    $passed = $latestAttempt && $latestAttempt['passed'];

    $assessments[] = [
        'assessment_id' => $assessmentId,
        'title' => $row['title'],
        'description' => $row['description'],
        'total_marks' => (float)$row['total_marks'],
        'status' => $row['status'],
        'module_id' => (int)$row['module_id'],
        'module_name' => $row['module_name'] ?? 'Module',
        'question_count' => (int)$row['question_count'],
        'latest_attempt' => $latestAttempt,
        'attempt_history' => $attemptHistory,
        'attempt_count' => count($attemptHistory),
        'can_attempt' => !$passed,
        'final_status' => $passed ? 'PASSED' : ($latestAttempt ? 'RETAKE_AVAILABLE' : 'AVAILABLE')
    ];
}
$query->close();

respond(200, [
    'success' => true,
    'student' => [
        'student_id' => (int)$student['student_id'],
        'student_name' => trim($student['student_name'])
    ],
    'assessments' => $assessments
]);
?>
