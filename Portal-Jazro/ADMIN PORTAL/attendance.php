<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/db.php';

$adminStmt = $pdo->prepare("SELECT admin_id, admin_name FROM admin WHERE user_id = ? LIMIT 1");
$adminStmt->execute([$_SESSION['user_id']]);
$admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    http_response_code(403);
    exit('Admin account not found. Please log in again.');
}

$adminId = (int)$admin['admin_id'];
$adminName = $admin['admin_name'] ?: ($_SESSION['username'] ?? 'Administrator');

$allowedStatuses = ['Present', 'Absent', 'Hold'];
$errorMessage = '';
$successMessage = isset($_GET['saved']) ? 'Attendance has been saved successfully.' : (isset($_GET['fee_saved']) ? 'Fee records have been saved successfully.' : (isset($_GET['group_topic_updated']) ? 'Class session topic has been updated successfully.' : (isset($_GET['session_updated']) ? 'Class session has been updated successfully.' : '')));

try {
    // Store fee payment separately for each student and selected class session.
    // The selected session ID is the canonical ID for that class date.
    $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_fee (
        fee_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        student_id INT NOT NULL,
        fee_status ENUM('Paid', 'Unpaid') NOT NULL DEFAULT 'Unpaid',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_session_student (session_id, student_id),
        KEY idx_attendance_fee_student (student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // If attendance_status is an ENUM column, add Hold while preserving its existing values/default.
    $attendanceColumnStmt = $pdo->query("SHOW COLUMNS FROM attendance LIKE 'attendance_status'");
    $attendanceColumn = $attendanceColumnStmt->fetch(PDO::FETCH_ASSOC);
    if ($attendanceColumn && preg_match('/^enum\((.*)\)$/i', $attendanceColumn['Type'], $enumMatch)) {
        $enumValues = str_getcsv($enumMatch[1], ',', "'", "\\");
        if (!in_array('Hold', $enumValues, true)) {
            $enumValues[] = 'Hold';
            $enumDefinition = implode(',', array_map([$pdo, 'quote'], $enumValues));
            $nullDefinition = ($attendanceColumn['Null'] === 'YES') ? 'NULL' : 'NOT NULL';
            $defaultDefinition = $attendanceColumn['Default'] !== null
                ? ' DEFAULT ' . $pdo->quote($attendanceColumn['Default'])
                : '';
            $pdo->exec("ALTER TABLE attendance MODIFY attendance_status ENUM($enumDefinition) $nullDefinition$defaultDefinition");
        }
    }

    $classes = $pdo->query(
        "SELECT class_id, class_code, class_name
         FROM classes
         WHERE status = 'Active'
         ORDER BY class_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
    if (!$selectedClassId && $classes) {
        $selectedClassId = (int)$classes[0]['class_id'];
    }

    $selectedClass = null;
    foreach ($classes as $class) {
        if ((int)$class['class_id'] === $selectedClassId) {
            $selectedClass = $class;
            break;
        }
    }

    if (!$selectedClass && $classes) {
        $selectedClass = $classes[0];
        $selectedClassId = (int)$selectedClass['class_id'];
    }

    // Monthly overview is independent from the daily session selector below.
    $monthlyMonth = $_GET['month'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthlyMonth)) {
        $monthlyMonth = date('Y-m');
    }
    $requestedView = (string)($_GET['view'] ?? 'daily');
    $activeView = in_array($requestedView, ['daily', 'monthly', 'fee'], true) ? $requestedView : 'daily';
    $requestedAttendanceDate = trim((string)($_GET['attendance_date'] ?? ''));
    $dateObject = $requestedAttendanceDate !== '' ? DateTime::createFromFormat('!Y-m-d', $requestedAttendanceDate) : false;
    if (!$dateObject || $dateObject->format('Y-m-d') !== $requestedAttendanceDate) {
        $requestedAttendanceDate = '';
    }
    $savedAttendanceDates = [];
    $monthStart = $monthlyMonth . '-01';
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $monthlyReport = [];
    $monthlySummary = ['sessions' => 0, 'present' => 0, 'absent' => 0, 'hold' => 0, 'rate' => 0];

    if ($selectedClass) {
        $monthlySessionStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT DATE(session_date))
             FROM class_session
             WHERE class_id = ?
               AND session_date >= ? AND session_date <= ?
               AND status = 'Completed'"
        );
        $monthlySessionStmt->execute([$selectedClassId, $monthStart, $monthEnd]);
        $monthlySummary['sessions'] = (int)$monthlySessionStmt->fetchColumn();

        // Count only attendance rows belonging to this class and selected month.
        $monthlyAttendanceStmt = $pdo->prepare(
            "SELECT s.student_id, s.student_name,
                    (SELECT COUNT(*)
                     FROM attendance a
                     INNER JOIN class_session cs ON cs.session_id = a.session_id
                     WHERE a.student_id = s.student_id
                       AND cs.class_id = ?
                       AND cs.session_date >= ? AND cs.session_date <= ?
                       AND a.attendance_status = 'Present') AS present_count,
                    (SELECT COUNT(*)
                     FROM attendance a
                     INNER JOIN class_session cs ON cs.session_id = a.session_id
                     WHERE a.student_id = s.student_id
                       AND cs.class_id = ?
                       AND cs.session_date >= ? AND cs.session_date <= ?
                       AND a.attendance_status = 'Absent') AS absent_count,
                    (SELECT COUNT(*)
                     FROM attendance a
                     INNER JOIN class_session cs ON cs.session_id = a.session_id
                     WHERE a.student_id = s.student_id
                       AND cs.class_id = ?
                       AND cs.session_date >= ? AND cs.session_date <= ?
                       AND a.attendance_status = 'Hold') AS hold_count,
                    (SELECT COUNT(*)
                     FROM attendance_fee af
                     INNER JOIN class_session cs ON cs.session_id = af.session_id
                     WHERE af.student_id = s.student_id
                       AND cs.class_id = ?
                       AND cs.session_date >= ? AND cs.session_date <= ?
                       AND af.fee_status = 'Paid') AS fee_paid_count,
                    (SELECT COUNT(*)
                     FROM attendance_fee af
                     INNER JOIN class_session cs ON cs.session_id = af.session_id
                     WHERE af.student_id = s.student_id
                       AND cs.class_id = ?
                       AND cs.session_date >= ? AND cs.session_date <= ?
                       AND af.fee_status = 'Unpaid') AS fee_unpaid_count
             FROM enrollment e
             INNER JOIN student s ON s.student_id = e.student_id
             WHERE e.class_id = ?
               AND e.status = 'Active'
               AND e.enrollment_date <= ?
             GROUP BY s.student_id, s.student_name
             ORDER BY s.student_name ASC"
        );
        $monthlyAttendanceStmt->execute([
            $selectedClassId, $monthStart, $monthEnd,
            $selectedClassId, $monthStart, $monthEnd,
            $selectedClassId, $monthStart, $monthEnd,
            $selectedClassId, $monthStart, $monthEnd,
            $selectedClassId, $monthStart, $monthEnd,
            $selectedClassId, $monthEnd
        ]);
        $monthlyReport = $monthlyAttendanceStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($monthlyReport as &$monthlyStudent) {
            $monthlyStudent['present_count'] = (int)$monthlyStudent['present_count'];
            $monthlyStudent['absent_count'] = (int)$monthlyStudent['absent_count'];
            $monthlyStudent['hold_count'] = (int)$monthlyStudent['hold_count'];
            $monthlyStudent['fee_paid_count'] = (int)$monthlyStudent['fee_paid_count'];
            $monthlyStudent['fee_unpaid_count'] = (int)$monthlyStudent['fee_unpaid_count'];
            $monthlyStudent['total_count'] = $monthlyStudent['present_count'] + $monthlyStudent['absent_count'];
            $monthlyStudent['rate'] = $monthlyStudent['total_count'] > 0
                ? round(($monthlyStudent['present_count'] / $monthlyStudent['total_count']) * 100, 1)
                : 0;
            $monthlySummary['present'] += $monthlyStudent['present_count'];
            $monthlySummary['absent'] += $monthlyStudent['absent_count'];
            $monthlySummary['hold'] += $monthlyStudent['hold_count'];
        }
        unset($monthlyStudent);

        $monthlyTotal = $monthlySummary['present'] + $monthlySummary['absent'];
        $monthlySummary['rate'] = $monthlyTotal > 0
            ? round(($monthlySummary['present'] / $monthlyTotal) * 100, 1)
            : 0;
    }

    // Fee Management: show up to four class sessions for the selected month.
    $feeSessions = [];
    $feeStudents = [];
    $feeStatusMap = [];
    if ($selectedClass) {
        $feeSessionStmt = $pdo->prepare(
            "SELECT MIN(session_id) AS session_id, DATE(session_date) AS session_date
             FROM class_session
             WHERE class_id = ? AND DATE(session_date) BETWEEN ? AND ?
             GROUP BY DATE(session_date)
             ORDER BY DATE(session_date) ASC
             LIMIT 4"
        );
        $feeSessionStmt->execute([$selectedClassId, $monthStart, $monthEnd]);
        $feeSessions = $feeSessionStmt->fetchAll(PDO::FETCH_ASSOC);

        $feeStudentStmt = $pdo->prepare(
            "SELECT DISTINCT s.student_id, s.student_name
             FROM enrollment e
             INNER JOIN student s ON s.student_id = e.student_id
             WHERE e.class_id = ? AND e.status = 'Active' AND e.enrollment_date <= ?
             ORDER BY s.student_name ASC"
        );
        $feeStudentStmt->execute([$selectedClassId, $monthEnd]);
        $feeStudents = $feeStudentStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($feeSessions) {
            $feeSessionIds = array_map('intval', array_column($feeSessions, 'session_id'));
            $feePlaceholders = implode(',', array_fill(0, count($feeSessionIds), '?'));
            $feeStatusStmt = $pdo->prepare(
                "SELECT session_id, student_id, fee_status FROM attendance_fee WHERE session_id IN ($feePlaceholders)"
            );
            $feeStatusStmt->execute($feeSessionIds);
            foreach ($feeStatusStmt->fetchAll(PDO::FETCH_ASSOC) as $feeRecord) {
                $feeStatusMap[(int)$feeRecord['student_id']][(int)$feeRecord['session_id']] = $feeRecord['fee_status'];
            }
        }
    }

    $sessions = [];
    $sessionDateCounts = [];
    $selectedSessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;
    $selectedSession = null;
    $students = [];

    if ($selectedClass) {
        $sessionStmt = $pdo->prepare(
            "SELECT session_id, session_date, topic, group_topic, status
             FROM class_session
             WHERE class_id = ?
             ORDER BY session_date DESC, session_id DESC"
        );
        $sessionStmt->execute([$selectedClassId]);
        $sessions = $sessionStmt->fetchAll(PDO::FETCH_ASSOC);

        $dateGroups = [];
        foreach ($sessions as $session) {
            $dateKey = date('Y-m-d', strtotime($session['session_date']));
            if (!isset($dateGroups[$dateKey])) {
                $dateGroups[$dateKey] = [
                    'session_date' => $dateKey,
                    'session_ids' => [],
                    'canonical_session_id' => (int)$session['session_id'],
                    'group_topic' => trim((string)($session['group_topic'] ?? ''))
                ];
            }
            $dateGroups[$dateKey]['session_ids'][] = (int)$session['session_id'];
            if ($dateGroups[$dateKey]['group_topic'] === '' && trim((string)($session['group_topic'] ?? '')) !== '') {
                $dateGroups[$dateKey]['group_topic'] = trim((string)$session['group_topic']);
            }
            // Use the smallest session ID as the single attendance reference for this date.
            $dateGroups[$dateKey]['canonical_session_id'] = min(
                $dateGroups[$dateKey]['canonical_session_id'],
                (int)$session['session_id']
            );
        }


        // Only dates with saved attendance appear in the separate history dropdown.
        $savedDatesStmt = $pdo->prepare(
            "SELECT DISTINCT DATE(cs.session_date) AS attendance_date
             FROM attendance a
             INNER JOIN class_session cs ON cs.session_id = a.session_id
             WHERE cs.class_id = ?
             ORDER BY attendance_date DESC"
        );
        $savedDatesStmt->execute([$selectedClassId]);
        $savedAttendanceDates = $savedDatesStmt->fetchAll(PDO::FETCH_COLUMN);

        // Resolve the date selected in the Fill Attendance date picker.
        $targetDate = $requestedAttendanceDate;
        if ($targetDate === '' && $selectedSessionId > 0) {
            foreach ($dateGroups as $dateKey => $group) {
                if (in_array($selectedSessionId, $group['session_ids'], true)) {
                    $targetDate = $dateKey;
                    break;
                }
            }
        }

        if ($targetDate !== '') {
            if (isset($dateGroups[$targetDate])) {
                $group = $dateGroups[$targetDate];
                $selectedSessionId = $group['canonical_session_id'];
                $selectedSession = [
                    'session_id' => $group['canonical_session_id'],
                    'session_date' => $targetDate,
                    'session_ids' => $group['session_ids'],
                    'group_topic' => $group['group_topic']
                ];
            } else {
                // A date can be selected before a class_session exists for it.
                $selectedSession = [
                    'session_id' => 0,
                    'session_date' => $targetDate,
                    'session_ids' => [],
                    'group_topic' => ''
                ];
                $selectedSessionId = 0;
            }
        }

        if ($selectedSession) {
            $sessionIds = $selectedSession['session_ids'];
            if ($sessionIds) {
                $placeholders = implode(',', array_fill(0, count($sessionIds), '?'));
                $studentSql = "
                    SELECT s.student_id, s.student_name, s.gender,
                           (SELECT a.session_id FROM attendance a WHERE a.student_id = s.student_id AND a.session_id IN ($placeholders) ORDER BY a.attendance_id DESC LIMIT 1) AS attendance_session_id,
                           (SELECT a.attendance_status FROM attendance a WHERE a.student_id = s.student_id AND a.session_id IN ($placeholders) ORDER BY a.attendance_id DESC LIMIT 1) AS attendance_status,
                           (SELECT a.remark FROM attendance a WHERE a.student_id = s.student_id AND a.session_id IN ($placeholders) ORDER BY a.attendance_id DESC LIMIT 1) AS remark
                    FROM enrollment e INNER JOIN student s ON s.student_id = e.student_id
                    WHERE e.class_id = ? AND e.status = 'Active' AND e.enrollment_date <= ?
                    ORDER BY s.student_name ASC";
                $studentStmt = $pdo->prepare($studentSql);
                $studentStmt->execute(array_merge($sessionIds, $sessionIds, $sessionIds, [$selectedClassId, $selectedSession['session_date']]));
            } else {
                $studentSql = "
                    SELECT s.student_id, s.student_name, s.gender,
                           NULL AS attendance_session_id, NULL AS attendance_status, NULL AS remark
                    FROM enrollment e INNER JOIN student s ON s.student_id = e.student_id
                    WHERE e.class_id = ? AND e.status = 'Active' AND e.enrollment_date <= ?
                    ORDER BY s.student_name ASC";
                $studentStmt = $pdo->prepare($studentSql);
                $studentStmt->execute([$selectedClassId, $selectedSession['session_date']]);
            }
            $students = $studentStmt->fetchAll(PDO::FETCH_ASSOC);

            // Attendance is recorded once per student for the selected class date.
            // Individual exercise/topic assignments are managed separately in Assign to Session.
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_fee_management'])) {
        $postClassId = (int)($_POST['class_id'] ?? 0);
        $postMonth = trim((string)($_POST['month'] ?? ''));
        if (!preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/', $postMonth)) {
            throw new RuntimeException('Please select a valid fee month.');
        }
        $postMonthStart = $postMonth . '-01';
        $postMonthEnd = date('Y-m-t', strtotime($postMonthStart));

        $classCheck = $pdo->prepare("SELECT class_id FROM classes WHERE class_id = ? AND status = 'Active' LIMIT 1");
        $classCheck->execute([$postClassId]);
        if (!$classCheck->fetchColumn()) {
            throw new RuntimeException('Please select a valid active class.');
        }

        $feeSessionCheck = $pdo->prepare(
            "SELECT MIN(session_id) AS session_id
             FROM class_session
             WHERE class_id = ? AND DATE(session_date) BETWEEN ? AND ?
             GROUP BY DATE(session_date)
             ORDER BY DATE(session_date) ASC
             LIMIT 4"
        );
        $feeSessionCheck->execute([$postClassId, $postMonthStart, $postMonthEnd]);
        $validFeeSessionIds = array_map('intval', $feeSessionCheck->fetchAll(PDO::FETCH_COLUMN));
        if (!$validFeeSessionIds) {
            throw new RuntimeException('No class sessions were found for the selected month. Please create the class sessions first.');
        }

        $feeEnrolledStmt = $pdo->prepare(
            "SELECT DISTINCT student_id FROM enrollment
             WHERE class_id = ? AND status = 'Active' AND enrollment_date <= ?"
        );
        $feeEnrolledStmt->execute([$postClassId, $postMonthEnd]);
        $feeEnrolledIds = array_map('intval', $feeEnrolledStmt->fetchAll(PDO::FETCH_COLUMN));

        $saveFeeStmt = $pdo->prepare(
            "INSERT INTO attendance_fee (session_id, student_id, fee_status)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE fee_status = VALUES(fee_status)"
        );
        $postedFees = $_POST['fee'] ?? [];
        $pdo->beginTransaction();
        foreach ($validFeeSessionIds as $feeSessionId) {
            foreach ($feeEnrolledIds as $studentId) {
                $feeStatus = (isset($postedFees[$feeSessionId][$studentId]) && $postedFees[$feeSessionId][$studentId] === 'Paid')
                    ? 'Paid' : 'Unpaid';
                $saveFeeStmt->execute([$feeSessionId, $studentId, $feeStatus]);
            }
        }
        $pdo->commit();

        header('Location: attendance.php?view=fee&class_id=' . $postClassId . '&month=' . urlencode($postMonth) . '&fee_saved=1');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_group_topic'])) {
        $postClassId = (int)($_POST['class_id'] ?? 0);
        $postSessionId = (int)($_POST['session_id'] ?? 0);
        $groupTopic = trim((string)($_POST['group_topic'] ?? ''));

        $topicSessionStmt = $pdo->prepare(
            "SELECT session_date FROM class_session
             WHERE session_id = ? AND class_id = ? LIMIT 1"
        );
        $topicSessionStmt->execute([$postSessionId, $postClassId]);
        $topicDate = $topicSessionStmt->fetchColumn();

        if (!$topicDate) {
            throw new RuntimeException('The selected class session could not be found.');
        }

        // Keep one shared group topic consistent across all session rows on this class date.
        $updateTopicStmt = $pdo->prepare(
            "UPDATE class_session
             SET group_topic = ?
             WHERE class_id = ? AND session_date = ?"
        );
        $updateTopicStmt->execute([
            $groupTopic !== '' ? $groupTopic : null,
            $postClassId,
            $topicDate
        ]);

        header('Location: attendance.php?class_id=' . $postClassId .
               '&session_id=' . $postSessionId . '&group_topic_updated=1');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_session_date'])) {
        $postClassId = (int)($_POST['class_id'] ?? 0);
        $postSessionId = (int)($_POST['session_id'] ?? 0);
        $newDate = trim((string)($_POST['new_session_date'] ?? ''));

        $dateObject = DateTime::createFromFormat('!Y-m-d', $newDate);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $newDate) {
            throw new RuntimeException('Please enter a valid session date.');
        }

        $oldDateStmt = $pdo->prepare(
            "SELECT session_date FROM class_session WHERE session_id = ? AND class_id = ? LIMIT 1"
        );
        $oldDateStmt->execute([$postSessionId, $postClassId]);
        $oldDate = $oldDateStmt->fetchColumn();
        if (!$oldDate) {
            throw new RuntimeException('The selected class session could not be found.');
        }

        // Keep all topics belonging to the selected class date together when its date is corrected.
        $updateDateStmt = $pdo->prepare(
            "UPDATE class_session SET session_date = ? WHERE class_id = ? AND session_date = ?"
        );
        $updateDateStmt->execute([$newDate, $postClassId, $oldDate]);

        $canonicalStmt = $pdo->prepare(
            "SELECT MIN(session_id) FROM class_session WHERE class_id = ? AND session_date = ?"
        );
        $canonicalStmt->execute([$postClassId, $newDate]);
        $newCanonicalId = (int)$canonicalStmt->fetchColumn();

        header('Location: attendance.php?class_id=' . $postClassId .
               '&session_id=' . $newCanonicalId . '&session_updated=1');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {
        $postClassId = (int)($_POST['class_id'] ?? 0);
        $postDate = trim((string)($_POST['attendance_date'] ?? ''));
        $dateObject = DateTime::createFromFormat('!Y-m-d', $postDate);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $postDate) {
            throw new RuntimeException('Please select a valid attendance date.');
        }
        $classCheck = $pdo->prepare("SELECT class_id FROM classes WHERE class_id = ? AND status = 'Active' LIMIT 1");
        $classCheck->execute([$postClassId]);
        if (!$classCheck->fetchColumn()) {
            throw new RuntimeException('Please select a valid active class.');
        }

        $sameDateStmt = $pdo->prepare(
            "SELECT session_id FROM class_session
             WHERE class_id = ? AND session_date = ?
             ORDER BY session_id ASC"
        );
        $sameDateStmt->execute([$postClassId, $postDate]);
        $sameDateSessionIds = array_map('intval', $sameDateStmt->fetchAll(PDO::FETCH_COLUMN));

        $enrolledStmt = $pdo->prepare(
            "SELECT student_id FROM enrollment
             WHERE class_id = ? AND status = 'Active' AND enrollment_date <= ?"
        );
        $enrolledStmt->execute([$postClassId, $postDate]);
        $enrolledIds = array_map('intval', $enrolledStmt->fetchAll(PDO::FETCH_COLUMN));

        $postedStatuses = $_POST['attendance'] ?? [];
        $postedRemarks = $_POST['remark'] ?? [];

        $pdo->beginTransaction();
        // Create a session reference automatically for a newly selected class/date.
        if (!$sameDateSessionIds) {
            $createSessionStmt = $pdo->prepare(
                "INSERT INTO class_session (class_id, session_date, topic, group_topic, status)
                 VALUES (?, ?, NULL, NULL, 'Scheduled')"
            );
            $createSessionStmt->execute([$postClassId, $postDate]);
            $sameDateSessionIds = [(int)$pdo->lastInsertId()];
        }
        $canonicalSessionId = min($sameDateSessionIds);
        $sessionPlaceholders = implode(',', array_fill(0, count($sameDateSessionIds), '?'));
        $deleteOldRows = $pdo->prepare(
            "DELETE FROM attendance WHERE student_id = ? AND session_id IN ($sessionPlaceholders)"
        );
        $saveStmt = $pdo->prepare(
            "INSERT INTO attendance
                (session_id, student_id, admin_id, attendance_status, remark)
             VALUES (?, ?, ?, ?, ?)"
        );
        foreach ($enrolledIds as $studentId) {
            $status = $postedStatuses[$studentId] ?? '';
            if (!in_array($status, $allowedStatuses, true)) {
                continue;
            }

            $remark = trim((string)($postedRemarks[$studentId] ?? ''));

            // Save one attendance row per student using the shared class-date reference.
            // Exercise assignments remain separate and are not stored through attendance.
            $deleteOldRows->execute(array_merge([$studentId], $sameDateSessionIds));
            $saveStmt->execute([
                $canonicalSessionId,
                $studentId,
                $adminId,
                $status,
                $remark !== '' ? $remark : null
            ]);
        }
        $completeSessionStmt = $pdo->prepare(
            "UPDATE class_session SET status = 'Completed' WHERE class_id = ? AND session_date = ?"
        );
        $completeSessionStmt->execute([$postClassId, $postDate]);
        $pdo->commit();

        header('Location: attendance.php?class_id=' . $postClassId .
               '&attendance_date=' . urlencode($postDate) . '&session_id=' . $canonicalSessionId . '&saved=1');
        exit;
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $errorMessage = $e instanceof PDOException
        ? 'Unable to load or save attendance. Please check the database connection and table structure.'
        : $e->getMessage();
}

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Display names consistently in Title Case without changing the database values.
function formatName($value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    if (function_exists('mb_convert_case')) {
        return mb_convert_case(mb_strtolower($value, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    return ucwords(strtolower($value));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance | JAZRO Admin Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--blue:#2878f5;--blue-dark:#1758dc;--navy:#163664;--muted:#7c8eaa;--line:#e4edfa;--bg:#f5f9ff;--green:#159b69;--red:#dc5262;--orange:#d88922;--purple:#8059dc}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--navy);font-family:Inter,Arial,sans-serif;font-size:13px}
a{text-decoration:none}
button,input,select{font:inherit}
.admin-sidebar{position:fixed;inset:0 auto 0 0;z-index:50;display:flex;flex-direction:column;width:245px;padding:24px 15px 17px;border-right:1px solid #e3edfb;background:#fff}
.admin-brand{display:flex;align-items:center;gap:11px;min-height:72px;padding:0 7px 20px;border-bottom:1px solid var(--line)}
.admin-brand img{width:59px;height:59px;object-fit:contain;flex-shrink:0}
.admin-brand span{color:var(--blue);font-size:10px;font-weight:800;letter-spacing:1.6px}
.nav-caption{margin:26px 10px 12px;color:#91a2bb;font-size:9px;font-weight:800;letter-spacing:1.6px}
.admin-nav{display:grid;gap:6px}
.admin-nav a,.logout-link{display:flex;align-items:center;gap:12px;min-height:43px;padding:11px 13px;border-radius:10px;color:#60738f;font-size:12px;font-weight:600;transition:.2s}
.admin-nav a:hover,.logout-link:hover{background:#f0f6ff;color:var(--blue)}
.admin-nav a.active{background:#e8f2ff;color:var(--blue);box-shadow:inset 3px 0 var(--blue)}
.nav-icon{display:grid;width:23px;height:23px;place-items:center;border-radius:7px;background:#f0f6ff;font-size:14px}
.sidebar-bottom{margin-top:auto;padding-top:15px;border-top:1px solid var(--line)}
.sidebar-bottom small{display:block;padding:14px 12px 0;color:#9aaac0;font-size:9px}
.main{margin-left:245px;min-height:100vh;display:flex;flex-direction:column}
.topbar{position:sticky;top:0;z-index:40;min-height:72px;padding:12px 30px;background:rgba(255,255,255,.97);border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:15px}
.top-title strong{display:block;font-size:15px}.top-title small{display:block;margin-top:4px;color:var(--muted);font-size:10px}
.top-right{display:flex;align-items:center;gap:18px}
.bell{position:relative;width:37px;height:37px;border:1px solid var(--line);border-radius:11px;background:#fff;color:#71829e;font-size:17px;cursor:pointer}
.dot{position:absolute;width:7px;height:7px;background:#f15d75;border-radius:50%;top:7px;right:7px;border:1px solid #fff}
.avatar{width:39px;height:39px;border-radius:50%;display:grid;place-items:center;background:linear-gradient(145deg,#55baff,#2870f4);color:#fff;font-weight:800}
.account strong{display:block;font-size:11px}.account small{display:block;margin-top:4px;color:var(--muted);font-size:10px}
.mobile-menu{display:none;width:38px;height:38px;border:1px solid var(--line);border-radius:10px;background:#fff;color:var(--blue)}
.content{width:100%;max-width:1700px;margin:0 auto;padding:24px 30px 35px}
.intro{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;flex-wrap:wrap;margin-bottom:19px}
.eyebrow{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;margin:0 0 9px;border-radius:24px;background:rgba(255,255,255,.82);color:var(--blue);font-size:9px;font-weight:800;letter-spacing:1.6px}
.intro h1{margin:0;font-size:32px;line-height:1.2;letter-spacing:-.8px;color:var(--navy);font-weight:800}
.intro p{margin:8px 0 0;color:var(--muted);font-size:14px;line-height:1.7}
.panel{padding:22px;border:1px solid var(--line);border-radius:15px;background:#fff;box-shadow:0 5px 18px #25569908}
.filters{display:grid;grid-template-columns:1fr 1fr auto;gap:13px;align-items:end}
.form-group{display:flex;flex-direction:column;gap:8px}.form-group label{font-size:11px;font-weight:700;color:#425976}
.form-control{width:100%;height:43px;padding:0 12px;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--navy);outline:none;font-size:11px}
.form-control:focus{border-color:#8db6ff;box-shadow:0 0 0 3px #2878f510}
.primary{height:43px;padding:0 17px;border:0;border-radius:9px;background:var(--blue);color:#fff;font-size:11px;font-weight:700;cursor:pointer}
.primary:hover{background:var(--blue-dark)}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin:20px 0}
.stat{--stat-color:#5578a8;position:relative;display:flex;align-items:center;gap:18px;min-height:116px;padding:21px 23px;border:1px solid #e8edf4;border-radius:14px;background:linear-gradient(145deg,#fff 0%,#fcfdff 100%);box-shadow:0 3px 12px rgba(29,55,90,.035);transition:border-color .2s ease,box-shadow .2s ease}
.stat:hover{border-color:#d8e2ef;box-shadow:0 8px 22px rgba(29,55,90,.07)}
.stat-icon{display:grid;place-items:center;flex:0 0 43px;width:43px;height:43px;border:1px solid color-mix(in srgb,var(--stat-color) 18%,white);border-radius:12px;background:color-mix(in srgb,var(--stat-color) 7%,white);color:var(--stat-color);font-size:18px;font-weight:700}
.stat-info{min-width:0}
.stat-label{display:block;margin-bottom:8px;color:#8290a4;font-size:10px;font-weight:700;letter-spacing:1.05px;text-transform:uppercase}
.stat-bottom{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap}
.stat strong{display:block;color:#203957;font-size:31px;line-height:1;letter-spacing:-.8px;font-weight:700;font-variant-numeric:tabular-nums}
.stat-note{color:#98a4b5;font-size:10px;font-weight:500}
.stat.enrolled{--stat-color:#6283b5}
.stat.present{--stat-color:#4b9b7b}
.stat.absent{--stat-color:#c87980}
.stat.hold{--stat-color:#d88922}
.table-wrap{overflow-x:auto;margin-top:18px}
.table-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:13px}
.table-head h2{margin:0;font-size:15px}.table-head p{margin:5px 0 0;color:var(--muted);font-size:10px}
table{width:100%;border-collapse:collapse;min-width:680px}
th{padding:12px 13px;text-align:left;background:#f5f9ff;color:#71839d;font-size:10px;font-weight:700}
td{padding:12px 13px;border-bottom:1px solid #edf2fa;font-size:11px;vertical-align:middle}
tbody tr:hover{background:#fbfdff}
.student-name{font-weight:700;color:var(--navy)}.student-id{display:block;margin-top:4px;color:var(--muted);font-size:9px}
.session-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-top:7px}
.session-topic{color:#60738f;font-size:10px;font-weight:600}
.session-state{display:inline-flex;align-items:center;padding:4px 8px;border-radius:20px;font-size:9px;font-weight:700}
.session-state.completed{background:#e8f8f0;color:#147b53}
.session-state.scheduled{background:#fff5e5;color:#a96812}
.session-state.other{background:#eef3fa;color:#647791}

.status-select{min-width:125px;height:36px;padding:0 9px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--navy);font-size:10px;font-weight:700;cursor:pointer;transition:background .15s,border-color .15s}
.status-select.status-present{background:#e8f8f0;border-color:#b9e8d0;color:#147b53}
.status-select.status-absent{background:#fff0f1;border-color:#f4c4ca;color:#b83d4d}
.status-select.status-hold{background:#fff5e5;border-color:#f2d39c;color:#a96812}
.remark-input{width:100%;min-width:150px;height:36px;padding:0 9px;border:1px solid var(--line);border-radius:8px;font-size:10px}
.notice{padding:12px 14px;border-radius:10px;margin-bottom:14px;font-size:11px}
.notice.success{background:#e8f8f0;color:#147b53}.notice.error{background:#fff0f1;color:#b83d4d}
.empty{padding:35px 15px;text-align:center;color:var(--muted);font-size:11px}

 .table-actions{display:flex;justify-content:flex-end;margin-top:16px}
.date-edit-form{display:flex;align-items:end;gap:9px;flex-wrap:wrap;margin-top:13px}
.date-edit-form label{width:100%;color:#71839d;font-size:10px;font-weight:700}
.date-edit-form .form-control{width:175px;height:37px}
.date-edit-form .primary{height:37px}
.group-topic-form{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;align-items:end}
.group-topic-form .table-actions{margin-top:0}
.group-topic-form .primary{min-width:155px}
@media(max-width:600px){.group-topic-form{grid-template-columns:1fr}.group-topic-form .table-actions{justify-content:stretch}.group-topic-form .primary{width:100%}}
.backdrop{display:none}
@media(max-width:900px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:1fr 1fr}.filters .primary{grid-column:1/-1}}
@media(max-width:760px){.admin-sidebar{width:245px;height:100dvh;transform:translateX(-105%);box-shadow:12px 0 35px #1941781a;transition:transform .2s}.admin-sidebar.open{transform:translateX(0)}.backdrop{position:fixed;inset:0;z-index:45;display:block;background:#142d5040;opacity:0;pointer-events:none}.backdrop.show{opacity:1;pointer-events:auto}.main{margin-left:0}.mobile-menu{display:grid;place-items:center;flex-shrink:0}.topbar{min-height:62px;padding:10px 15px}.top-title{flex:1}.account{display:none}.content{padding:20px 15px}.intro h1{font-size:23px}}
@media(max-width:480px){.filters{grid-template-columns:1fr}.filters .primary{grid-column:auto}.stats{gap:8px}.stat{padding:12px}}

/* Attendance page visual refresh */
.panel{border:1px solid #e2ebf8;border-radius:17px;box-shadow:0 8px 24px rgba(35,91,158,.055)}
.filters{gap:16px}
.form-group label{color:#3f5b7e;font-size:11px}
.form-control{border-color:#dce7f5;border-radius:10px;background:#fbfdff}
.form-control:focus{background:#fff;border-color:#72a7ff;box-shadow:0 0 0 3px rgba(40,120,245,.10)}
.primary{border-radius:10px;box-shadow:0 5px 12px rgba(40,120,245,.16);transition:background .18s,transform .18s}
.primary:hover{transform:translateY(-1px)}
.stats{gap:17px;margin:20px 0}
.stat{min-height:124px;padding:22px 23px;border:1px solid #e1eaf7;border-radius:16px;background:#fff;box-shadow:0 6px 18px rgba(30,69,119,.055)}
.stat.enrolled{--stat-color:#2878f5;background:linear-gradient(135deg,#fff 55%,#f0f6ff)}
.stat.present{--stat-color:#159b69;background:linear-gradient(135deg,#fff 55%,#effaf5)}
.stat.absent{--stat-color:#e05260;background:linear-gradient(135deg,#fff 55%,#fff3f4)}
.stat-icon{width:48px;height:48px;flex-basis:48px;border:0;border-radius:14px;background:color-mix(in srgb,var(--stat-color) 12%,white);color:var(--stat-color);font-size:20px}
.stat-label{color:#7185a2;font-size:10px;letter-spacing:.8px}
.stat strong{color:#173b6b;font-size:33px}
.stat-note{color:#7f91aa;font-size:10px}
.table-head{margin-bottom:17px}
.table-head h2{color:#173b6b;font-size:16px}
table{border-spacing:0}
th{padding:14px 14px;background:#f2f7ff;color:#6c82a1;font-size:9px;letter-spacing:.65px;text-transform:uppercase}
td{padding:14px;border-bottom:1px solid #edf2fa}
tbody tr:hover{background:#f8fbff}
.status-select{border-radius:9px}
.remark-input{border-color:#e0e9f5;border-radius:9px;outline:none}
.remark-input:focus{border-color:#8db6ff;box-shadow:0 0 0 3px rgba(40,120,245,.08)}
.date-edit-form{padding:13px 14px;border:1px solid #e5eefb;border-radius:12px;background:#f8fbff}
.date-edit-form label{color:#617997}
.session-meta{margin-top:9px}
.session-topic{font-weight:700;color:#36577f}
.notice.success,.notice.error{border:1px solid transparent;border-radius:11px}
@media(max-width:480px){.stat{min-height:105px;padding:13px}.stat-icon{width:38px;height:38px;flex-basis:38px}.stat strong{font-size:27px}}
.monthly-panel{margin-top:22px}
.monthly-filter{display:grid;grid-template-columns:minmax(180px,1fr) minmax(180px,1fr) auto;gap:13px;align-items:end;max-width:850px;margin-bottom:20px}
.monthly-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:13px;margin:18px 0}
.monthly-stat{padding:17px 18px;border:1px solid #e5edf8;border-radius:13px;background:#fbfdff}
.monthly-stat span{display:block;color:#7185a2;font-size:9px;font-weight:800;letter-spacing:.7px;text-transform:uppercase}
.monthly-stat strong{display:block;margin-top:9px;color:#173b6b;font-size:25px;font-weight:800}
.monthly-stat.present strong{color:#159b69}.monthly-stat.absent strong{color:#dc5262}.monthly-stat.rate strong{color:#8059dc}
.monthly-table{min-width:620px}
.rate-pill{display:inline-flex;padding:5px 9px;border-radius:20px;background:#e8f2ff;color:#2878f5;font-size:10px;font-weight:800}
.rate-pill.high{background:#e8f8f0;color:#147b53}.rate-pill.low{background:#fff0f1;color:#b83d4d}
.monthly-empty{padding:22px;text-align:center;color:var(--muted);font-size:11px}
@media(max-width:900px){.monthly-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.monthly-filter{grid-template-columns:1fr}.monthly-filter .primary{width:100%}}

/* Switch between daily attendance entry and monthly report */
.view-switcher{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 18px}
.view-tab{display:inline-flex;align-items:center;gap:8px;min-height:42px;padding:0 18px;border:1px solid #dce7f5;border-radius:10px;background:#fff;color:#60738f;font-size:11px;font-weight:700;cursor:pointer;transition:.18s}
.view-tab:hover{border-color:#9fc2ff;color:var(--blue);background:#f7faff}
.view-tab.active{border-color:var(--blue);background:#eaf2ff;color:var(--blue);box-shadow:0 4px 12px rgba(40,120,245,.10)}
.attendance-view[hidden]{display:none!important}
/* TOPBAR — matched to Students page */
.admin-topbar{position:sticky;top:0;z-index:50;height:72px;padding:0 30px;background:rgba(255,255,255,.96);border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;backdrop-filter:blur(12px)}
.topbar-left{display:flex;align-items:center;gap:12px;min-width:0}
.topbar-page{display:flex;flex-direction:column;gap:4px;color:var(--navy);font-size:16px;line-height:1.2;font-weight:800}
.topbar-page span{color:var(--muted);font-size:10px;line-height:1.4;font-weight:400}
.topbar-right{display:flex;align-items:center;gap:13px}
.admin-profile{display:flex;align-items:center;gap:10px}
.admin-avatar{width:39px;height:39px;border-radius:50%;background:linear-gradient(145deg,#55baff,#2870f4);color:#fff;display:grid;place-items:center;font-weight:800;font-size:13px;flex-shrink:0}
.admin-name{display:block;font-size:11px;font-weight:700}
.admin-role{display:block;font-size:10px;color:var(--muted);margin-top:4px}
.icon-button{position:relative;width:39px;height:39px;border:1px solid var(--line);border-radius:12px;background:#fff;color:var(--blue);font-size:17px;cursor:pointer}
.notification-dot{position:absolute;width:7px;height:7px;background:#ff8292;border-radius:50%;top:7px;right:7px;border:1px solid #fff}


/* Header matched to Classes page */
.content { padding: 24px 30px; }
.intro {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 19px;
}
.eyebrow {
    margin: 0 0 9px;
    color: var(--blue);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.6px;
}
.intro h1 {
    margin: 0;
    font-size: 27px;
    letter-spacing: -.8px;
    color: var(--navy);
}
.intro p {
    margin: 8px 0 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}
@media(max-width:760px) {
    .content { padding: 20px 15px; }
    .intro h1 { font-size: 23px; }
}


/* Three Attendance views */
.view-switcher{gap:10px}
.view-tab{min-width:170px;justify-content:center}
@media(max-width:600px){.view-tab{flex:1;min-width:145px;padding:0 12px}}
/* Fee Management tab */
.fee-management-table{min-width:650px}
.fee-session-heading{min-width:105px;text-align:center}
.fee-session-heading span,.fee-session-heading small{display:block}
.fee-session-heading small{margin-top:5px;color:#8a9bb3;font-size:9px;font-weight:600}
.fee-management-cell{text-align:center}
.fee-checkbox-card{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-width:78px;padding:8px 10px;border:1px solid #f0d6a8;border-radius:9px;background:#fff9ef;color:#a96812;font-size:10px;font-weight:700;cursor:pointer}
.fee-checkbox-card input{width:16px;height:16px;margin:0;accent-color:#159b69;cursor:pointer}
.fee-checkbox-card:has(input:checked){border-color:#b9e8d0;background:#e8f8f0;color:#147b53}
.fee-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:17px}
.fee-session-note{color:#7c8eaa;font-size:10px;font-weight:600}
.fee-row-select{margin-top:8px;padding:5px 10px;border:1px solid #cfe0fb;border-radius:7px;background:#f2f7ff;color:#2878f5;font-size:9px;font-weight:700;cursor:pointer}
.fee-row-select:hover{background:#e7f0ff;border-color:#9fc2ff}

</style>
</head>
<body>
<aside class="admin-sidebar" id="sidebar">
  <a class="admin-brand" href="dashboard.php"><img src="assets/images/jazro-logo.png" alt="JAZRO Robotic Academy"><span>ADMIN PORTAL</span></a>
  <p class="nav-caption">MAIN MENU</p>
  <?php include __DIR__ . '/learning_activities_menu.php'; ?>
  <div class="sidebar-bottom"><a href="index.php" class="logout-link"><span class="nav-icon">↪</span>Log Out</a><small>JAZRO ROBOTIC ACADEMY · 2026</small></div>
</aside>
<div class="backdrop" id="backdrop"></div>
<main class="main">
<header class="admin-topbar">
  <div class="topbar-left">
    <button class="mobile-menu" id="mobileMenu" aria-label="Open menu">☰</button>
    <div class="topbar-page">
      Attendance Management
      <span>Manage student attendance by class session</span>
    </div>
  </div>
  <div class="topbar-right">
    <button class="icon-button" id="notifications" type="button" aria-label="Notifications">♧<span class="notification-dot"></span></button>
    <div class="admin-profile">
      <div class="admin-avatar">A</div>
      <div>
        <div class="admin-name">Admin</div>
        <div class="admin-role">Administrator</div>
      </div>
    </div>
  </div>
</header>
<section class="content">
  <div class="intro"><div><div class="eyebrow">ACADEMIC MANAGEMENT</div><h1>Attendance</h1><p>Select a class and date to view or update student attendance.</p></div></div>

  <?php if ($successMessage): ?><div class="notice success"><?= h($successMessage) ?></div><?php endif; ?>
  <?php if ($errorMessage): ?><div class="notice error"><?= h($errorMessage) ?></div><?php endif; ?>

  <div class="view-switcher" role="tablist" aria-label="Attendance views">
    <button type="button" class="view-tab <?= $activeView === 'daily' ? 'active' : '' ?>" id="dailyViewTab" role="tab" aria-selected="<?= $activeView === 'daily' ? 'true' : 'false' ?>" aria-controls="dailyAttendanceView">📋 Daily Attendance</button>
    <button type="button" class="view-tab <?= $activeView === 'fee' ? 'active' : '' ?>" id="feeViewTab" role="tab" aria-selected="<?= $activeView === 'fee' ? 'true' : 'false' ?>" aria-controls="feeManagementView">💰 Fee Management</button>
    <button type="button" class="view-tab <?= $activeView === 'monthly' ? 'active' : '' ?>" id="monthlyViewTab" role="tab" aria-selected="<?= $activeView === 'monthly' ? 'true' : 'false' ?>" aria-controls="monthlyAttendanceView">📊 Monthly Overview</button>
  </div>

  <div id="dailyAttendanceView" class="attendance-view" <?= $activeView === 'daily' ? '' : 'hidden' ?>>
  <section class="panel">
    <form method="get" class="filters" id="filterForm">
      <input type="hidden" name="view" value="daily">
      <input type="hidden" name="month" value="<?= h($monthlyMonth) ?>">
      <div class="form-group"><label for="class_id">Select Class</label>
        <select class="form-control" name="class_id" id="class_id" required>
          <option value="">Choose class</option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int)$class['class_id'] ?>" <?= $selectedClassId === (int)$class['class_id'] ? 'selected' : '' ?>>
              <?= h($class['class_code'] . ' - ' . $class['class_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label for="attendance_date">Fill Attendance Date</label>
        <input class="form-control" type="date" name="attendance_date" id="attendance_date"
               value="<?= h($selectedSession['session_date'] ?? $requestedAttendanceDate) ?>" required>
      </div>
      <button type="submit" class="primary">Load Students</button>
    </form>
    <form method="get" class="filters" style="margin-top:14px;grid-template-columns:1fr auto" id="savedAttendanceForm">
      <input type="hidden" name="view" value="daily">
      <input type="hidden" name="class_id" value="<?= (int)$selectedClassId ?>">
      <input type="hidden" name="month" value="<?= h($monthlyMonth) ?>">
      <div class="form-group">
        <label for="saved_attendance_date">View Saved Attendance</label>
        <select class="form-control" name="attendance_date" id="saved_attendance_date" <?= !$savedAttendanceDates ? 'disabled' : '' ?>>
          <?php if (!$savedAttendanceDates): ?><option value="">No saved attendance dates</option>
          <?php else: ?>
            <option value="">Select a saved date</option>
            <?php foreach ($savedAttendanceDates as $savedDate): ?>
              <option value="<?= h($savedDate) ?>" <?= (($selectedSession['session_date'] ?? '') === $savedDate) ? 'selected' : '' ?>><?= h(date('d M Y (l)', strtotime($savedDate))) ?></option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </div>
      <button type="submit" class="primary" <?= !$savedAttendanceDates ? 'disabled' : '' ?>>View Saved</button>
    </form>
  </section>

  <?php if ($selectedClass && $selectedSession): ?>
    <?php
      $presentCount = $absentCount = $holdCount = 0;
      foreach ($students as $student) {
          if (($student['attendance_status'] ?? '') === 'Present') {
              $presentCount++;
          } elseif (($student['attendance_status'] ?? '') === 'Absent') {
              $absentCount++;
          } elseif (($student['attendance_status'] ?? '') === 'Hold') {
              $holdCount++;
          }
      }
      $enrolledCount = count($students);
      $presentPercent = $enrolledCount > 0 ? round(($presentCount / $enrolledCount) * 100) : 0;
      $absentPercent = $enrolledCount > 0 ? round(($absentCount / $enrolledCount) * 100) : 0;
    ?>
    <div class="stats">
      <div class="stat enrolled">
        <div class="stat-icon">♧</div>
        <div class="stat-info">
          <span class="stat-label">Enrolled Students</span>
          <div class="stat-bottom"><strong><?= $enrolledCount ?></strong><span class="stat-note">Total registered</span></div>
        </div>
      </div>
      <div class="stat present">
        <div class="stat-icon">✓</div>
        <div class="stat-info">
          <span class="stat-label">Present</span>
          <div class="stat-bottom"><strong><?= $presentCount ?></strong><span class="stat-note"><?= $presentPercent ?>% attendance</span></div>
        </div>
      </div>
      <div class="stat absent">
        <div class="stat-icon">−</div>
        <div class="stat-info">
          <span class="stat-label">Absent</span>
          <div class="stat-bottom"><strong><?= $absentCount ?></strong><span class="stat-note"><?= $absentPercent ?>% of class</span></div>
        </div>
      </div>
      <div class="stat hold">
        <div class="stat-icon">Ⅱ</div>
        <div class="stat-info">
          <span class="stat-label">Hold</span>
          <div class="stat-bottom"><strong><?= $holdCount ?></strong><span class="stat-note">On hold</span></div>
        </div>
      </div>
    </div>

    <?php if ((int)$selectedSessionId > 0): ?>
    <section class="panel" style="margin-top:18px">
      <div class="table-head">
        <div>
          <h2>Class Session Topic</h2>
          <p>This topic is shared by all students attending this class session.</p>
        </div>
      </div>
      <form method="post" class="group-topic-form">
        <input type="hidden" name="class_id" value="<?= (int)$selectedClassId ?>">
        <input type="hidden" name="session_id" value="<?= (int)$selectedSessionId ?>">
        <div class="form-group">
          <label for="group_topic">Group Topic</label>
          <input
            class="form-control"
            type="text"
            id="group_topic"
            name="group_topic"
            maxlength="255"
            value="<?= h($selectedSession['group_topic'] ?? '') ?>"
            placeholder="Enter the topic taught to the whole class"
          >
        </div>
        <div class="table-actions">
          <button type="submit" name="update_group_topic" value="1" class="primary">Save Group Topic</button>
        </div>
      </form>
    </section>
    <?php endif; ?>

    <form method="post" class="panel" id="attendanceForm">
      <input type="hidden" name="class_id" value="<?= (int)$selectedClassId ?>">
      <input type="hidden" name="attendance_date" value="<?= h($selectedSession['session_date']) ?>">
      <div class="table-head">
        <div>
            <h2><?= h($selectedClass['class_name']) ?></h2>
            <?php
              $sessionStatusStmt = $pdo->prepare(
                  "SELECT
                      CASE
                          WHEN SUM(status = 'Scheduled') > 0 THEN 'Scheduled'
                          WHEN SUM(status = 'Completed') > 0 THEN 'Completed'
                          WHEN SUM(status = 'Cancelled') = COUNT(*) THEN 'Cancelled'
                          ELSE 'Status not set'
                      END
                   FROM class_session
                   WHERE class_id = ? AND session_date = ?"
              );
              $sessionStatusStmt->execute([$selectedClassId, $selectedSession['session_date']]);
              $sessionStatusLabel = $sessionStatusStmt->fetchColumn() ?: 'Status not set';
              $sessionStatus = strtolower($sessionStatusLabel);
              $sessionStatusClass = $sessionStatus === 'completed' ? 'completed' : ($sessionStatus === 'scheduled' ? 'scheduled' : 'other');
            ?>
            <div class="session-meta">
              <span class="session-topic"><?= h(date('d F Y', strtotime($selectedSession['session_date']))) ?></span>
              <span class="session-state <?= h($sessionStatusClass) ?>"><?= h($sessionStatusLabel) ?></span>
            </div>

          </div>
        <span class="notice" style="margin:0;background:#eaf2ff;color:#2871e4"><?= count($students) ?> students</span>
      </div>
      <?php if ($students): ?>
      <div class="table-wrap">
        <table>
          <thead><tr><th style="width:45%">Student</th><th style="width:25%">Attendance Status</th><th style="width:30%">Remark</th></tr></thead>
          <tbody>
          <?php foreach ($students as $student): ?>
            <tr>
              <td><span class="student-name"><?= h(formatName($student['student_name'])) ?></span><span class="student-id">Student ID: <?= (int)$student['student_id'] ?></span></td>
              <td>
                <select class="status-select" name="attendance[<?= (int)$student['student_id'] ?>]" required>
                  <option value="">Select status</option>
                  <?php foreach ($allowedStatuses as $status): ?>
                    <option value="<?= h($status) ?>" <?= ($student['attendance_status'] ?? '') === $status ? 'selected' : '' ?>><?= h($status) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input class="remark-input" type="text" name="remark[<?= (int)$student['student_id'] ?>]" value="<?= h($student['remark'] ?? '') ?>" placeholder="Add remark"></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="table-actions" style="justify-content:space-between;gap:10px;flex-wrap:wrap">
        <button type="button" class="primary" id="markAllPresent" style="background:#e8f2ff;color:#2878f5">Mark All Present</button>
        <button type="submit" name="save_attendance" value="1" class="primary">Save Attendance</button>
      </div>
      <?php else: ?>
        <div class="empty">No active enrolled students found for this class.</div>
      <?php endif; ?>
    </form>

  <?php elseif ($selectedClass): ?>
    <div class="panel empty" style="margin-top:18px">Choose a date above to load students and fill attendance.</div>
  <?php else: ?>
    <div class="panel empty" style="margin-top:18px">No active classes are available.</div>
  <?php endif; ?>
  </div><!-- /dailyAttendanceView -->

  <div id="monthlyAttendanceView" class="attendance-view" <?= $activeView === 'monthly' ? '' : 'hidden' ?>>
  <!-- Monthly overview is an additional feature; the daily class-date selector above remains unchanged. -->
  <section class="panel monthly-panel" id="monthlyAttendance">
    <div class="table-head">
      <div>
        <h2>Monthly Attendance Overview</h2>
        <p>View the overall attendance for the selected class and month.</p>
      </div>
      <?php if ($selectedClass): ?>
        <span class="notice" style="margin:0;background:#eaf2ff;color:#2871e4"><?= h($selectedClass['class_code'] . ' - ' . $selectedClass['class_name']) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($selectedClass): ?>
      <form method="get" class="monthly-filter">
        <input type="hidden" name="view" value="monthly">
        <?php if ($selectedSessionId): ?><input type="hidden" name="session_id" value="<?= (int)$selectedSessionId ?>"><?php endif; ?>
        <div class="form-group">
          <label for="monthly_class_id">Select Class</label>
          <select class="form-control" id="monthly_class_id" name="class_id" required>
            <?php foreach ($classes as $class): ?>
              <option value="<?= (int)$class['class_id'] ?>" <?= $selectedClassId === (int)$class['class_id'] ? 'selected' : '' ?>><?= h($class['class_code'] . ' - ' . $class['class_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="monthly_month">Select Month</label>
          <input class="form-control" type="month" id="monthly_month" name="month" value="<?= h($monthlyMonth) ?>" required>
        </div>
        <button type="submit" class="primary">View Monthly Report</button>
      </form>
      <div class="monthly-stats">
        <div class="monthly-stat"><span>Sessions Held</span><strong><?= (int)$monthlySummary['sessions'] ?></strong></div>
        <div class="monthly-stat present"><span>Present Records</span><strong><?= (int)$monthlySummary['present'] ?></strong></div>
        <div class="monthly-stat absent"><span>Absent Records</span><strong><?= (int)$monthlySummary['absent'] ?></strong></div>
        <div class="monthly-stat"><span>Hold Records</span><strong><?= (int)$monthlySummary['hold'] ?></strong></div>
        <div class="monthly-stat rate"><span>Overall Attendance</span><strong><?= number_format((float)$monthlySummary['rate'], 1) ?>%</strong></div>
      </div>
      <div class="table-head" style="margin-top:22px">
        <div>
          <h2>Student Attendance Details</h2>
          <p><?= h(date('F Y', strtotime($monthStart))) ?> · <?= count($monthlyReport) ?> students</p>
        </div>
      </div>
      <?php if ($monthlyReport): ?>
        <div class="table-wrap">
          <table class="monthly-table">
            <thead><tr><th>Student</th><th>Present</th><th>Absent</th><th>Hold</th><th title="Number of finalized attendance records (Present + Absent; Hold is excluded)">Total Recorded</th><th>Fee Paid</th><th>Fee Unpaid</th><th>Attendance Rate</th></tr></thead>
            <tbody>
              <?php foreach ($monthlyReport as $monthlyStudent): ?>
                <?php $rateClass = $monthlyStudent['total_count'] === 0 ? '' : ($monthlyStudent['rate'] >= 80 ? 'high' : 'low'); ?>
                <tr>
                  <td><span class="student-name"><?= h(formatName($monthlyStudent['student_name'])) ?></span><span class="student-id">Student ID: <?= (int)$monthlyStudent['student_id'] ?></span></td>
                  <td><?= (int)$monthlyStudent['present_count'] ?></td>
                  <td><?= (int)$monthlyStudent['absent_count'] ?></td>
                  <td><?= (int)$monthlyStudent['hold_count'] ?></td>
                  <td><?= (int)$monthlyStudent['total_count'] ?></td>
                  <td><span class="rate-pill high"><?= (int)$monthlyStudent['fee_paid_count'] ?></span></td>
                  <td><span class="rate-pill low"><?= (int)$monthlyStudent['fee_unpaid_count'] ?></span></td>
                  <td><span class="rate-pill <?= h($rateClass) ?>"><?= number_format((float)$monthlyStudent['rate'], 1) ?>%</span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="monthly-empty">No students or attendance records found for this class and month.</div>
      <?php endif; ?>
    <?php else: ?>
      <div class="monthly-empty">No active classes are available.</div>
    <?php endif; ?>
  </section>

  </div><!-- /monthlyAttendanceView -->

  <div id="feeManagementView" class="attendance-view" <?= $activeView === 'fee' ? '' : 'hidden' ?>>
    <section class="panel monthly-panel">
      <div class="table-head">
        <div>
          <h2>Fee Management</h2>
          <p>Tick the four monthly class sessions once each student's fee has been paid.</p>
        </div>
        <?php if ($selectedClass): ?>
          <span class="notice" style="margin:0;background:#eaf2ff;color:#2871e4"><?= h($selectedClass['class_code'] . ' - ' . $selectedClass['class_name']) ?></span>
        <?php endif; ?>
      </div>
      <form method="get" class="monthly-filter" id="feeFilterForm">
        <input type="hidden" name="view" value="fee">
        <div class="form-group">
          <label for="fee_class_id">Select Class</label>
          <select class="form-control" id="fee_class_id" name="class_id" required>
            <?php foreach ($classes as $class): ?>
              <option value="<?= (int)$class['class_id'] ?>" <?= $selectedClassId === (int)$class['class_id'] ? 'selected' : '' ?>><?= h($class['class_code'] . ' - ' . $class['class_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="fee_month">Select Month</label>
          <input class="form-control" type="month" id="fee_month" name="month" value="<?= h($monthlyMonth) ?>" required>
        </div>
        <button type="submit" class="primary">Load Fee Records</button>
      </form>

      <?php if (!$selectedClass): ?>
        <div class="monthly-empty">No active classes are available.</div>
      <?php elseif (!$feeSessions): ?>
        <div class="monthly-empty">No class sessions found for this month. Create the class sessions first, then fee checkboxes will appear here.</div>
      <?php elseif (!$feeStudents): ?>
        <div class="monthly-empty">No active enrolled students found for this class and month.</div>
      <?php else: ?>
        <form method="post" id="feeManagementForm">
          <input type="hidden" name="class_id" value="<?= (int)$selectedClassId ?>">
          <input type="hidden" name="month" value="<?= h($monthlyMonth) ?>">
          <div class="table-wrap">
            <table class="fee-management-table">
              <thead>
                <tr>
                  <th style="min-width:260px">Student</th>
                  <?php foreach ($feeSessions as $index => $feeSession): ?>
                    <th class="fee-session-heading"><span>Class <?= $index + 1 ?></span><small><?= h(date('d M', strtotime($feeSession['session_date']))) ?></small></th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($feeStudents as $feeStudent): ?>
                  <tr>
                    <td>
                      <span class="student-name"><?= h(formatName($feeStudent['student_name'])) ?></span>
                      <span class="student-id">Student ID: <?= (int)$feeStudent['student_id'] ?></span>
                      <button type="button" class="fee-row-select" aria-label="Select all fee sessions for <?= h($feeStudent['student_name']) ?>">Select All</button>
                    </td>
                    <?php foreach ($feeSessions as $feeSession): ?>
                      <?php
                        $feeSessionId = (int)$feeSession['session_id'];
                        $feeStudentId = (int)$feeStudent['student_id'];
                        $isPaid = ($feeStatusMap[$feeStudentId][$feeSessionId] ?? 'Unpaid') === 'Paid';
                      ?>
                      <td class="fee-management-cell">
                        <label class="fee-checkbox-card">
                          <input type="checkbox" name="fee[<?= $feeSessionId ?>][<?= $feeStudentId ?>]" value="Paid" <?= $isPaid ? 'checked' : '' ?>>
                          <span><?= $isPaid ? 'Paid' : 'Unpaid' ?></span>
                        </label>
                      </td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="fee-footer">
            <span class="fee-session-note">Showing <?= count($feeSessions) ?> of 4 monthly class sessions</span>
            <button type="submit" name="save_fee_management" value="1" class="primary">Save Fee Records</button>
          </div>
        </form>
      <?php endif; ?>
    </section>
  </div><!-- /feeManagementView -->
</section>
</main>
<script>
const classSelect=document.getElementById('class_id');
const sessionSelect=document.getElementById('session_id');
function updateAttendanceStatusColor(select){
  select.classList.remove('status-present','status-absent','status-hold');
  const statusClass = {
    Present: 'status-present',
    Absent: 'status-absent',
    Hold: 'status-hold',
  }[select.value];
  if(statusClass) select.classList.add(statusClass);
}
document.querySelectorAll('select[name^="attendance["]').forEach(select=>{
  updateAttendanceStatusColor(select);
  select.addEventListener('change',()=>updateAttendanceStatusColor(select));
});
document.querySelectorAll('.fee-checkbox-card input[type="checkbox"]').forEach(checkbox=>{
  checkbox.addEventListener('change',()=>{
    const label=checkbox.closest('.fee-checkbox-card');
    const text=label?.querySelector('span');
    if(text) text.textContent=checkbox.checked ? 'Paid' : 'Unpaid';
  });
});
document.querySelectorAll('.fee-row-select').forEach(button=>{
  button.addEventListener('click',()=>{
    const row=button.closest('tr');
    row?.querySelectorAll('.fee-checkbox-card input[type="checkbox"]').forEach(checkbox=>{
      checkbox.checked=true;
      const statusText=checkbox.closest('.fee-checkbox-card')?.querySelector('span');
      if(statusText) statusText.textContent='Paid';
    });
  });
});
document.getElementById('markAllPresent')?.addEventListener('click',()=>{
  document.querySelectorAll('select[name^="attendance["]').forEach(select=>{
    select.value='Present';
    updateAttendanceStatusColor(select);
  });
});
classSelect?.addEventListener('change',()=>{const url=new URL(window.location.href);url.searchParams.set('class_id',classSelect.value);url.searchParams.delete('session_id');url.searchParams.delete('attendance_date');window.location.href=url.toString();});
const dailyView=document.getElementById('dailyAttendanceView');
const monthlyView=document.getElementById('monthlyAttendanceView');
const dailyTab=document.getElementById('dailyViewTab');
const monthlyTab=document.getElementById('monthlyViewTab');
const feeView=document.getElementById('feeManagementView');
const feeTab=document.getElementById('feeViewTab');
function showAttendanceView(view){
  const showDaily=view==='daily';
  const showMonthly=view==='monthly';
  if(dailyView) dailyView.hidden=!showDaily;
  if(monthlyView) monthlyView.hidden=!showMonthly;
  if(feeView) feeView.hidden=view!=='fee';
  [[dailyTab,showDaily],[monthlyTab,showMonthly],[feeTab,view==='fee']].forEach(([tab,isActive])=>{
    tab?.classList.toggle('active',isActive);
    tab?.setAttribute('aria-selected',isActive?'true':'false');
  });
}
dailyTab?.addEventListener('click',()=>showAttendanceView('daily'));
monthlyTab?.addEventListener('click',()=>showAttendanceView('monthly'));
feeTab?.addEventListener('click',()=>showAttendanceView('fee'));
document.getElementById('mobileMenu')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.toggle('open');document.getElementById('backdrop').classList.toggle('show');});
document.getElementById('backdrop')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('backdrop').classList.remove('show');});
</script>
</body>
</html>
