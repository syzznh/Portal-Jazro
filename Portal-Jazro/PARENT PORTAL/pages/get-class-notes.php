
<?php
/*
 * JAZRO PARENT PORTAL
 * CLASS NOTES API
 *
 * ONLINE   : JTC curriculum module only
 * PHYSICAL : All curriculum modules except JTC
 */

session_start();
header("Content-Type: application/json; charset=utf-8");

function sendJson(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Verify parent login
if (
    !isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true ||
    !isset($_SESSION["role"]) || $_SESSION["role"] !== "PARENT" ||
    !isset($_SESSION["parent_id"])
) {
    sendJson(401, [
        "success" => false,
        "message" => "Please log in to view class notes."
    ]);
}

// Validate selected student
$studentId = filter_input(INPUT_GET, "student_id", FILTER_VALIDATE_INT);

if (!$studentId || $studentId < 1) {
    sendJson(400, [
        "success" => false,
        "message" => "No valid student was selected."
    ]);
}

$parentId = (int) $_SESSION["parent_id"];

require_once __DIR__ . "/../config/db.php";

// Get student and latest active class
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
        ) latest
        ON latest.latest_enrollment = e1.enrollment_id

    ) active_enrollment
    ON active_enrollment.student_id = s.student_id

    LEFT JOIN classes c
    ON c.class_id = active_enrollment.class_id

    WHERE s.student_id = ?
    AND s.parent_id = ?

    LIMIT 1
";

$studentStmt = $conn->prepare($studentSql);

if (!$studentStmt) {
    sendJson(500, [
        "success" => false,
        "message" => "Unable to retrieve student information."
    ]);
}

$studentStmt->bind_param("ii", $studentId, $parentId);
$studentStmt->execute();

$student = $studentStmt->get_result()->fetch_assoc();
$studentStmt->close();

if (!$student) {
    sendJson(404, [
        "success" => false,
        "message" => "Student not found under this parent account."
    ]);
}

// Check active class
if (empty($student["class_id"]) || empty($student["class_type"])) {
    $conn->close();

    sendJson(200, [
        "success" => true,
        "student" => $student,
        "class_type" => null,
        "materials" => [],
        "message" => "This student does not have an active class assigned yet."
    ]);
}

$classType = strtolower(trim($student["class_type"]));

if (!in_array($classType, ["online", "physical"], true)) {
    $conn->close();

    sendJson(422, [
        "success" => false,
        "message" => "The student's class type is not recognised."
    ]);
}

/*
 * IMPORTANT:
 * Use learning_material.curriculum_module and
 * learning_material.stage_level directly.
 *
 * Do not INNER JOIN the module table because some
 * learning_material records have module_id = NULL.
 */

if ($classType === "online") {

    // ONLINE STUDENTS: JTC ONLY
    $materialSql = "
        SELECT
            material_id,
            stage_name,
            stage_level,
            curriculum_module,
            material_title,
            file_url,
            description,
            upload_date

        FROM learning_material

        WHERE UPPER(TRIM(COALESCE(curriculum_module, ''))) = 'JTC'

        ORDER BY
            CAST(REGEXP_SUBSTR(stage_level, '[0-9]+') AS UNSIGNED) ASC,
            stage_name ASC,
            material_title ASC
    ";

    $filter = "JTC";

} else {

    // PHYSICAL STUDENTS: ALL EXCEPT JTC
    $materialSql = "
        SELECT
            material_id,
            stage_name,
            stage_level,
            curriculum_module,
            material_title,
            file_url,
            description,
            upload_date

        FROM learning_material

        WHERE curriculum_module IS NOT NULL
        AND TRIM(curriculum_module) <> ''
        AND UPPER(TRIM(curriculum_module)) <> 'JTC'

        ORDER BY
            curriculum_module ASC,
            CAST(REGEXP_SUBSTR(stage_level, '[0-9]+') AS UNSIGNED) ASC,
            stage_level ASC,
            material_title ASC
    ";

    $filter = "NON-JTC";
}

$materialStmt = $conn->prepare($materialSql);

if (!$materialStmt) {
    $conn->close();

    sendJson(500, [
        "success" => false,
        "message" => "Unable to prepare learning materials query."
    ]);
}

if (!$materialStmt->execute()) {
    $materialStmt->close();
    $conn->close();

    sendJson(500, [
        "success" => false,
        "message" => "Unable to retrieve learning materials."
    ]);
}

$result = $materialStmt->get_result();
$materials = [];

while ($row = $result->fetch_assoc()) {

    // Validate PDF path
    $fileUrl = str_replace(
        "\\",
        "/",
        trim((string)($row["file_url"] ?? ""))
    );

    $fileUrl = ltrim($fileUrl, "/");

    if (
        $fileUrl === "" ||
        strpos($fileUrl, "uploads/learning_materials/") !== 0 ||
        strpos($fileUrl, "..") !== false
    ) {
        $row["file_url"] = null;
    } else {
        $row["file_url"] = $fileUrl;
    }

    $materials[] = $row;
}

$materialStmt->close();
$conn->close();

// Return result
sendJson(200, [
    "success" => true,
    "student" => $student,
    "class_type" => $classType,
    "materials" => $materials,
    "filter" => $filter
]);

?>

