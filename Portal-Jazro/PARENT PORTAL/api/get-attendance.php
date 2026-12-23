<?php
/**
 * JAZRO Parent Portal — Attendance API
 * Read-only endpoint for the logged-in parent's children.
 *
 * GET api/get-attendance.php
 * Returns this month's summary, per-child summary, and recent records.
 */
session_start();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

function jsonResponse(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (
    !isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true ||
    !isset($_SESSION["role"]) || $_SESSION["role"] !== "PARENT" ||
    !isset($_SESSION["parent_id"])
) {
    jsonResponse(401, [
        "success" => false,
        "message" => "Your parent session has expired. Please log in again."
    ]);
}

require_once __DIR__ . "/../config/db.php";

$parentId = (int) $_SESSION["parent_id"];
$currentYear = (int) date("Y");
$requestedYear = filter_input(INPUT_GET, "year", FILTER_VALIDATE_INT);
$year = ($requestedYear !== false && $requestedYear !== null && $requestedYear >= 2000 && $requestedYear <= $currentYear + 1)
    ? (int) $requestedYear
    : $currentYear;
$yearStart = sprintf("%04d-01-01", $year);
$nextYearStart = sprintf("%04d-01-01", $year + 1);
$yearLabel = (string) $year;

/*
 * The query is scoped through student.parent_id from the authenticated
 * session. No student_id supplied by the browser is trusted.
 *
 * Only actual attendance rows are counted. A class session with no
 * attendance row is not treated as Absent.
 */
$sql = "
    SELECT
        a.attendance_id,
        a.attendance_status,
        a.remark,
        s.student_id,
        TRIM(s.student_name) AS student_name,
        LOWER(TRIM(COALESCE(s.gender, ''))) AS gender,
        cs.session_id,
        cs.session_date,
        cs.topic,
        cs.group_topic,
        cs.status AS session_status,
        c.class_id,
        c.class_code,
        c.class_name,
        c.class_type
    FROM attendance a
    INNER JOIN student s
        ON s.student_id = a.student_id
    INNER JOIN class_session cs
        ON cs.session_id = a.session_id
    LEFT JOIN classes c
        ON c.class_id = cs.class_id
    WHERE s.parent_id = ?
      AND cs.session_date >= ?
      AND cs.session_date < ?
    ORDER BY cs.session_date DESC, a.attendance_id DESC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log("Attendance API prepare failed: " . $conn->error);
    jsonResponse(500, [
        "success" => false,
        "message" => "Unable to prepare attendance records."
    ]);
}

$stmt->bind_param("iss", $parentId, $yearStart, $nextYearStart);
if (!$stmt->execute()) {
    error_log("Attendance API execute failed: " . $stmt->error);
    $stmt->close();
    jsonResponse(500, [
        "success" => false,
        "message" => "Unable to load attendance records."
    ]);
}

$result = $stmt->get_result();
$records = [];
$summary = [
    "total" => 0,
    "present" => 0,
    "absent" => 0,
    "late" => 0,
    "excused" => 0,
    "percentage" => 0
];
$children = [];

while ($row = $result->fetch_assoc()) {
    $status = strtolower(trim((string) $row["attendance_status"]));

    $record = [
        "attendance_id" => (int) $row["attendance_id"],
        "student_id" => (int) $row["student_id"],
        "student_name" => $row["student_name"],
        "gender" => $row["gender"],
        "session_id" => (int) $row["session_id"],
        "session_date" => $row["session_date"],
        "topic" => $row["topic"] ?: "",
        "group_topic" => $row["group_topic"] ?: "",
        "class_code" => $row["class_code"] ?: "",
        "class_name" => $row["class_name"] ?: "Class information unavailable",
        "class_type" => $row["class_type"] ?: "",
        "attendance_status" => $row["attendance_status"],
        "remark" => $row["remark"] ?: ""
    ];
    $records[] = $record;

    $summary["total"]++;
    if (isset($summary[$status])) {
        $summary[$status]++;
    }

    $sid = (int) $row["student_id"];
    if (!isset($children[$sid])) {
        $children[$sid] = [
            "student_id" => $sid,
            "student_name" => $row["student_name"],
            "gender" => $row["gender"],
            "total" => 0,
            "present" => 0,
            "absent" => 0,
            "late" => 0,
            "excused" => 0,
            "percentage" => 0
        ];
    }

    $children[$sid]["total"]++;
    if (isset($children[$sid][$status])) {
        $children[$sid][$status]++;
    }
}

$stmt->close();
$conn->close();

$summary["percentage"] = $summary["total"] > 0
    ? round(($summary["present"] / $summary["total"]) * 100, 1)
    : 0;

foreach ($children as &$child) {
    $child["percentage"] = $child["total"] > 0
        ? round(($child["present"] / $child["total"]) * 100, 1)
        : 0;
}
unset($child);

jsonResponse(200, [
    "success" => true,
    "period" => [
        "label" => $yearLabel,
        "year" => $year,
        "start" => $yearStart,
        "end_exclusive" => $nextYearStart
    ],
    "summary" => $summary,
    "children" => array_values($children),
    "records" => $records
]);
?>
