<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/db.php';

function respond($code, $data) { http_response_code($code); echo json_encode($data); exit; }

if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || ($_SESSION['role'] ?? '') !== 'PARENT' || empty($_SESSION['parent_id'])) {
    respond(401, ['success' => false, 'message' => 'Your parent session has expired. Please log in again.']);
}
$studentId = (int)($_GET['student_id'] ?? 0);
if ($studentId < 1) respond(400, ['success' => false, 'message' => 'Please select a child first.']);

$studentQuery = $conn->prepare('SELECT student_id, student_name FROM student WHERE student_id = ? AND parent_id = ? LIMIT 1');
$studentQuery->bind_param('ii', $studentId, $_SESSION['parent_id']);
$studentQuery->execute();
$student = $studentQuery->get_result()->fetch_assoc();
$studentQuery->close();
if (!$student) respond(403, ['success' => false, 'message' => 'This child is not linked to your parent account.']);

/* Admin-side integration contract: report_card.publication_status = DRAFT | PUBLISHED.
   Parent API deliberately returns PUBLISHED rows only. */
try {
    $query = $conn->prepare("SELECT rc.reportcard_id, rc.student_id, rc.class_id, rc.academic_term, rc.academic_year,
        rc.attendance_score, rc.skills_score, rc.softskills_score, rc.portal_assessment_score,
        rc.overall_score, rc.grade, rc.report_date, rc.comment,
        c.class_code, c.class_name, c.class_type
        FROM report_card rc
        INNER JOIN classes c ON c.class_id = rc.class_id
        WHERE rc.student_id = ? AND rc.publication_status = 'PUBLISHED'
        ORDER BY rc.academic_year DESC, rc.report_date DESC, rc.reportcard_id DESC");
    $query->bind_param('i', $studentId);
    $query->execute();
    $result = $query->get_result();
    $cards = [];
    while ($row = $result->fetch_assoc()) {
        $reportId = (int)$row['reportcard_id'];
        $topics = [];
        $softSkills = [];
        $topicQuery = $conn->prepare("SELECT topic_name, item_type, achievement_score FROM report_card_topic WHERE reportcard_id = ? AND item_type IN ('TOPIC', 'SOFT_SKILL') ORDER BY report_topic_id ASC");
        $topicQuery->bind_param('i', $reportId); $topicQuery->execute(); $topicResult = $topicQuery->get_result();
        while ($item = $topicResult->fetch_assoc()) {
            $mapped = ['name' => $item['topic_name'], 'score' => $item['achievement_score'] === null ? null : (float)$item['achievement_score']];
            if ($item['item_type'] === 'SOFT_SKILL') $softSkills[] = $mapped;
            else $topics[] = $mapped;
        }
        $topicQuery->close();

        $cards[] = [
            'reportcard_id' => $reportId,
            'student_name' => trim($student['student_name']),
            'academic_term' => $row['academic_term'],
            'academic_year' => (int)$row['academic_year'],
            'report_date' => $row['report_date'],
            'class_code' => $row['class_code'],
            'class_name' => $row['class_name'],
            'class_type' => $row['class_type'],
            'attendance_score' => $row['attendance_score'] === null ? null : (float)$row['attendance_score'],
            'skills_score' => $row['skills_score'] === null ? null : (float)$row['skills_score'],
            'softskills_score' => $row['softskills_score'] === null ? null : (float)$row['softskills_score'],
            'portal_assessment_score' => $row['portal_assessment_score'] === null ? null : (float)$row['portal_assessment_score'],
            'overall_score' => $row['overall_score'] === null ? null : (float)$row['overall_score'],
            'grade' => $row['grade'],
            'comment' => $row['comment'],
            'topics' => $topics,
            'soft_skills' => $softSkills
        ];
    }
    $query->close();
    respond(200, ['success' => true, 'student' => ['student_id' => (int)$student['student_id'], 'student_name' => trim($student['student_name'])], 'report_cards' => $cards]);
} catch (Throwable $e) {
    error_log('Parent report card API: ' . $e->getMessage());
    respond(503, ['success' => false, 'integration_pending' => true, 'message' => 'Published report cards are not available yet. JAZRO Admin is preparing the report card publishing connection.']);
}
?>