<?php
/*
 * JAZRO PARENT PORTAL
 * Retrieve all available recordings for the selected child's active Online class.
 */
session_start();
header("Content-Type: application/json; charset=utf-8");

function sendJson(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (
    !isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true ||
    !isset($_SESSION["role"]) || $_SESSION["role"] !== "PARENT" ||
    !isset($_SESSION["parent_id"])
) {
    sendJson(401, ["success" => false, "message" => "Please log in to view class recordings."]);
}

$studentId = filter_input(INPUT_GET, "student_id", FILTER_VALIDATE_INT);
if (!$studentId || $studentId < 1) {
    sendJson(400, ["success" => false, "message" => "No valid student was selected. Please return to My Children."]);
}

$parentId = (int) $_SESSION["parent_id"];
require_once __DIR__ . "/../config/db.php";

// Verify that the selected student belongs to this parent and identify their latest active enrolment.
$studentSql = "
    SELECT
        s.student_id,
        TRIM(s.student_name) AS student_name,
        s.age,
        TRIM(s.gender) AS gender,
        c.class_id,
        TRIM(c.class_name) AS class_name,
        TRIM(c.class_type) AS class_type,
        TRIM(c.class_category) AS class_category
    FROM student s
    LEFT JOIN (
        SELECT e1.student_id, e1.class_id
        FROM enrollment e1
        INNER JOIN (
            SELECT student_id, MAX(enrollment_id) AS latest_enrollment
            FROM enrollment
            WHERE status = 'Active'
            GROUP BY student_id
        ) latest ON latest.latest_enrollment = e1.enrollment_id
    ) active_enrollment ON active_enrollment.student_id = s.student_id
    LEFT JOIN classes c ON c.class_id = active_enrollment.class_id
    WHERE s.student_id = ? AND s.parent_id = ?
    LIMIT 1
";

$studentStmt = $conn->prepare($studentSql);
if (!$studentStmt) {
    sendJson(500, ["success" => false, "message" => "Unable to prepare student information query."]);
}
$studentStmt->bind_param("ii", $studentId, $parentId);
$studentStmt->execute();
$studentResult = $studentStmt->get_result();
$student = $studentResult->fetch_assoc();
$studentStmt->close();

if (!$student) {
    sendJson(404, ["success" => false, "message" => "Student not found under this parent account."]);
}

if (empty($student["class_id"]) || empty($student["class_type"])) {
    $conn->close();
    sendJson(200, [
        "success" => true,
        "student" => $student,
        "class_type" => null,
        "recordings" => [],
        "message" => "This student does not have an active class assigned yet."
    ]);
}

$classType = strtolower(trim($student["class_type"]));
if ($classType !== "online") {
    $conn->close();
    sendJson(403, ["success" => false, "message" => "Online class recordings are only available for Online students."]);
}

// Fetch every recording attached to a session in this student's active class, newest first.
$recordingSql = "
    SELECT
        r.recording_id,
        r.session_id,
        r.recording_url,
        r.title,
        r.date AS recording_date,
        cs.session_date,
        cs.topic,
        cs.status AS session_status,
        c.class_id,
        c.class_name,
        c.class_code
    FROM classes c
    INNER JOIN class_session cs ON cs.class_id = c.class_id
    INNER JOIN recording r ON r.session_id = cs.session_id
    WHERE c.class_id = ?
      AND c.class_type = 'Online'
    ORDER BY COALESCE(r.date, cs.session_date) DESC, r.recording_id DESC
";

$recordingStmt = $conn->prepare($recordingSql);
if (!$recordingStmt) {
    $conn->close();
    sendJson(500, ["success" => false, "message" => "Unable to prepare class recordings query."]);
}
$classId = (int) $student["class_id"];
$recordingStmt->bind_param("i", $classId);
$recordingStmt->execute();
$recordingResult = $recordingStmt->get_result();
$recordings = [];

while ($row = $recordingResult->fetch_assoc()) {
    $row["display_date"] = $row["recording_date"] ?: $row["session_date"];
    $recordings[] = $row;
}

$recordingStmt->close();
$conn->close();

sendJson(200, [
    "success" => true,
    "student" => $student,
    "class_type" => $classType,
    "recordings" => $recordings,
    "total_recordings" => count($recordings)
]);
?>
