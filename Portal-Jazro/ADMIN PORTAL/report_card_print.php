<?php
require_once __DIR__ . '/db.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$role = strtoupper((string)($_SESSION['role'] ?? ''));
if (empty($_SESSION['user_id']) || !in_array($role, ['ADMIN', 'ADMINISTRATOR'], true)) {
    http_response_code(403);
    exit('Access denied. Please log in as an administrator.');
}

function e($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
$id = (int)($_GET['id'] ?? 0);
if ($id < 1) { http_response_code(400); exit('Invalid report card ID.'); }

$stmt = $pdo->prepare("SELECT r.*, s.student_name, c.class_code, c.class_name FROM report_card r INNER JOIN student s ON s.student_id=r.student_id INNER JOIN classes c ON c.class_id=r.class_id WHERE r.reportcard_id=? LIMIT 1");
$stmt->execute([$id]);
$report = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$report) { http_response_code(404); exit('Report card not found.'); }

$itemStmt = $pdo->prepare("SELECT topic_name, item_type, achievement_score FROM report_card_topic WHERE reportcard_id=? ORDER BY report_topic_id ASC");
$itemStmt->execute([$id]);
$items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
$topics = array_values(array_filter($items, fn($x) => ($x['item_type'] ?? 'TOPIC') === 'TOPIC'));
$softSkills = array_values(array_filter($items, fn($x) => ($x['item_type'] ?? '') === 'SOFT_SKILL'));
$reportDate = !empty($report['report_date']) ? date('M j, Y', strtotime($report['report_date'])) : date('M j, Y');
// Derive the programme/level printed on the report card from this class's
// recorded session topics for the report's academic year.
$topicStmt = $pdo->prepare(
    "SELECT topic, group_topic
     FROM class_session
     WHERE class_id = ? AND YEAR(session_date) = ?
       AND status <> 'Cancelled'
       AND (topic IS NOT NULL AND TRIM(topic) <> '' OR group_topic IS NOT NULL AND TRIM(group_topic) <> '')
     ORDER BY session_date DESC"
);
$topicStmt->execute([(int)$report['class_id'], (int)$report['academic_year']]);
$sessionLabels = [];
foreach ($topicStmt->fetchAll(PDO::FETCH_ASSOC) as $sessionRow) {
    $sessionLabel = trim((string)($sessionRow['topic'] ?? ''));
    if ($sessionLabel === '') $sessionLabel = trim((string)($sessionRow['group_topic'] ?? ''));
    if ($sessionLabel !== '') $sessionLabels[] = strtoupper($sessionLabel);
}
$level = $report['academic_term'] ?: 'Robotic Class';
$programHeading = 'MBOT ROBOTIC CLASS';
$isStage1Level3Combined = (bool)preg_match('/STAGE\s*1\s*LEVEL\s*3/i', (string)$level);
if ($isStage1Level3Combined) {
    // One Stage 1 Level 3 report card combines Drone, Space, AI and IoT topics.
    $programHeading = 'ARTIFICIAL INTELLIGENCE';
    $level = 'STAGE 1 LEVEL 3';
}
if (stripos($level, 'ai') !== false || stripos($level, 'artificial intelligence') !== false) {
    $programHeading = 'ARTIFICIAL INTELLIGENCE';
    $level = 'STAGE 1 LEVEL 3';
} elseif (stripos($level, 'iot') !== false || stripos($level, 'internet of things') !== false) {
    $programHeading = 'INTERNET OF THINGS';
    $level = 'STAGE 1 LEVEL 3';
} elseif (stripos($level, 'space') !== false) {
    $programHeading = 'SPACE ROBOTICS';
    $level = 'STAGE 1 LEVEL 3';
} elseif (stripos($level, 'drone') !== false) {
    $programHeading = 'DRONE CLASS';
    // Drone report-card samples do not print a Stage or Stage Level.
    $level = preg_replace('/^DRONE\s*/i', '', $level);
    if (trim($level) === '') $level = 'INTERMEDIATE';
} elseif (stripos($level, 'jazrobot') !== false || stripos($level, 'jaz robot') !== false) {
    $programHeading = 'JAZROBOT CLASS 1-13';
}
if ($sessionLabels && !$isStage1Level3Combined) {
    $programNames = ['JTC', 'JAZROBOT', 'JAZ ROBOT', 'JUNIOR', 'IM1', 'IM2', 'ADVANCE', 'DRONE', 'ARTIFICIAL INTELLIGENCE', 'INTRO TO AI', 'IOT', 'SPACE'];
    $detectedPrograms = [];
    $detectedLevels = [];
    foreach ($sessionLabels as $sessionLabel) {
        foreach ($programNames as $programName) {
            if (preg_match('/(?<![A-Z0-9])' . preg_quote($programName, '/') . '(?![A-Z0-9])/', $sessionLabel)) {
                $detectedPrograms[$programName] = true;
            }
        }
        if (preg_match_all('/\b(?:LEVEL|L)\s*([0-9]+)\b/i', $sessionLabel, $matches)) {
            foreach ($matches[1] as $number) $detectedLevels[(string)(int)$number] = true;
        }
    }
    if (isset($detectedPrograms['ARTIFICIAL INTELLIGENCE']) || isset($detectedPrograms['INTRO TO AI'])) {
        $programHeading = 'ARTIFICIAL INTELLIGENCE';
        $level = 'STAGE 1 LEVEL 3';
    } elseif (isset($detectedPrograms['IOT'])) {
        $programHeading = 'INTERNET OF THINGS';
        $level = 'STAGE 1 LEVEL 3';
    } elseif (isset($detectedPrograms['SPACE'])) {
        $programHeading = 'SPACE ROBOTICS';
        $level = 'STAGE 1 LEVEL 3';
    } elseif (isset($detectedPrograms['DRONE'])) {
        $programHeading = 'DRONE CLASS';
        // Keep the programme descriptor (e.g. Intermediate) only; no Stage/Level line.
        if (stripos($level, 'drone') !== false) $level = trim(preg_replace('/^DRONE\s*/i', '', $level));
        if ($level === '') $level = 'INTERMEDIATE';
    } elseif (isset($detectedPrograms['JAZROBOT']) || isset($detectedPrograms['JAZ ROBOT'])) {
        $programHeading = 'JAZROBOT CLASS 1-13';
        $level = 'STAGE 1 LEVEL 2';
    } elseif ($detectedPrograms || $detectedLevels) {
        $programLabel = implode(' / ', array_keys($detectedPrograms));
        $levelLabel = $detectedLevels ? 'LEVEL ' . implode(', ', array_keys($detectedLevels)) : '';
        $derivedLabel = trim($programLabel . ' ' . $levelLabel);
        if ($derivedLabel !== '') $level = $derivedLabel;
    }
}
$overall = (float)$report['overall_score'];
$grade = $report['grade'] ?: ($overall >= 80 ? 'A' : ($overall >= 60 ? 'B' : ($overall >= 30 ? 'C' : 'D')));
function stars($score): string { $n = max(0, min(5, (int)round((float)$score))); return str_repeat('★', $n) . str_repeat('☆', 5-$n); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Report Card - <?= e($report['student_name']) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#edf2f8;color:#172f53;font-family:Arial,Helvetica,sans-serif}.toolbar{max-width:210mm;margin:18px auto 10px;display:flex;justify-content:flex-end;gap:10px}.toolbar button{border:0;border-radius:8px;padding:11px 16px;background:#1765c5;color:#fff;font-weight:700;cursor:pointer}.toolbar a{padding:11px 16px;border:1px solid #cbd8e8;border-radius:8px;background:#fff;color:#315276;text-decoration:none;font-size:13px}.sheet{width:210mm;min-height:297mm;margin:0 auto 24px;padding:12mm;background:#fff;box-shadow:0 8px 35px #16366418}.report-head{display:grid;grid-template-columns:1fr 42mm;min-height:30mm;border:1px solid #b8c9df}.brand{background:#06285f;color:#fff;padding:13px 16px;display:flex;align-items:center;gap:14px}.logo{width:48px;height:48px;border:2px solid #8bd5ff;border-radius:12px;display:grid;place-items:center;font-size:12px;font-weight:900;letter-spacing:1px}.brand-title{text-align:center;flex:1;font-weight:800;line-height:1.45;font-size:16px;letter-spacing:.3px}.datebox{display:flex;align-items:center;justify-content:center;background:#e8edf4;color:#263c5b;font-weight:700;font-size:13px;padding:8px;text-align:center}.student-summary{display:grid;grid-template-columns:1.7fr 1fr 1.15fr;gap:12px;margin:16px 0 12px}.summary-cell{border:1px solid #9bb5d5;min-height:26mm}.summary-label{background:#0874bd;color:#fff;font-size:10px;font-weight:700;padding:5px 8px;letter-spacing:.5px}.summary-value{padding:9px 8px;text-align:center;font-size:15px;font-weight:800;min-height:16mm;display:flex;align-items:center;justify-content:center}.score-summary{display:grid;grid-template-columns:1fr 1fr;border-top:1px solid #9bb5d5}.score-summary div{padding:5px;text-align:center}.score-summary div+div{border-left:1px solid #9bb5d5}.score-summary strong{font-size:18px}.attendance{display:flex;align-items:center;gap:10px;border:1px solid #9bb5d5;width:48%;margin-bottom:13px}.attendance .summary-label{min-width:50%;height:100%;display:flex;align-items:center}.attendance strong{font-size:17px;padding:5px}.section-label{margin:13px 0 0;background:#f07b2d;color:#fff;font-size:10px;font-weight:800;padding:6px 9px;letter-spacing:.4px}table{width:100%;border-collapse:collapse;font-size:10px}th{background:#f07b2d;color:#fff;text-align:left;padding:6px 7px;font-weight:700}td{border:1px solid #e8a16e;padding:6px 7px;line-height:1.3}td.num{width:10mm;text-align:center}td.rating{width:34mm;text-align:center;color:#e8792d;font-size:14px;letter-spacing:1px;white-space:nowrap}.average-row td{font-weight:800;background:#fff8f2}.section-blue{margin-top:13px;background:#0874bd;color:#fff;padding:6px 9px;font-size:10px;font-weight:800}.soft-table th{background:#f07b2d}.portal-comment{display:grid;grid-template-columns:32mm 1fr;gap:12px;margin-top:12px}.portal-box,.comment-box{border:1px solid #8daed2;min-height:35mm}.portal-box .summary-value{font-size:20px}.comment-box p{margin:0;padding:12px;font-size:11px;line-height:1.5;min-height:25mm}.thanks{text-align:center;margin-top:20px;font-weight:800;font-size:10px;letter-spacing:.6px}.page-two{page-break-before:always;padding-top:20mm}.page-two h2{text-align:center;font-size:16px;margin:0 0 15px}.reference-table{width:75%;margin:0 auto 24px;font-size:12px}.reference-table th{background:#e8f0fa;color:#173963;text-align:center}.reference-table td{text-align:center;border:1px solid #aabbd0;padding:9px}.reference-note{text-align:center;color:#61748f;font-size:10px;margin-top:25px}
@page{size:A4;margin:0}@media print{body{background:#fff}.toolbar{display:none}.sheet{margin:0;width:210mm;min-height:297mm;box-shadow:none;page-break-after:always}.sheet:last-child{page-break-after:auto}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
@media screen and (max-width:800px){.sheet{width:100%;min-height:0;padding:18px}.toolbar{padding:0 15px}.student-summary{grid-template-columns:1fr}.attendance{width:100%}.portal-comment{grid-template-columns:1fr}}
</style></head>
<body>
<div class="toolbar"><a href="student_achievements.php?tab=reports">← Back</a><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="sheet">
  <header class="report-head"><div class="brand"><div class="logo">JAZRO</div><div class="brand-title">REPORT CARD<br><?= e($programHeading) ?><br><?= e(strtoupper($level)) ?></div></div><div class="datebox"><?= e($reportDate) ?></div></header>
  <section class="student-summary">
    <div class="summary-cell"><div class="summary-label">NAME</div><div class="summary-value"><?= e($report['student_name']) ?></div></div>
    <div class="summary-cell"><div class="summary-label">GROUP</div><div class="summary-value"><?= e($report['class_code']) ?></div></div>
    <div class="summary-cell"><div class="summary-label">OVERALL SCORE</div><div class="score-summary"><div><strong><?= e($grade) ?></strong></div><div><strong><?= number_format($overall, 0) ?>%</strong></div></div></div>
  </section>
  <div class="attendance"><div class="summary-label">CLASS ATTENDANCE</div><strong><?= number_format((float)$report['attendance_score'], 0) ?>%</strong></div>
  <div class="section-label">CLASS TOPICS</div>
  <table><thead><tr><th style="width:10mm">CLASS</th><th>TOPICS</th><th style="width:34mm;text-align:center">ACHIEVEMENT</th></tr></thead><tbody>
  <?php foreach ($topics as $i=>$item): ?><tr><td class="num"><?= $i+1 ?></td><td><?= e($item['topic_name']) ?></td><td class="rating"><?= stars($item['achievement_score']) ?></td></tr><?php endforeach; ?>
  <?php if (!$topics): ?><tr><td colspan="3" style="text-align:center;color:#71839d">No class topics recorded.</td></tr><?php endif; ?>
  <tr class="average-row"><td colspan="2" style="text-align:right">Average Achievement in Class</td><td class="rating"><?= stars(round(((float)$report['skills_score'])/20)) ?></td></tr>
  </tbody></table>
  <div class="section-blue">SOFT SKILLS</div>
  <table class="soft-table"><thead><tr><th style="width:12mm">NO</th><th>ASSESSMENT DESCRIPTIONS</th><th style="width:34mm;text-align:center">SCORE</th></tr></thead><tbody>
  <?php foreach ($softSkills as $i=>$item): ?><tr><td class="num"><?= $i+1 ?></td><td><?= e($item['topic_name']) ?></td><td class="rating"><?= stars($item['achievement_score']) ?></td></tr><?php endforeach; ?>
  <?php if (!$softSkills): ?><tr><td colspan="3" style="text-align:center;color:#71839d">No soft skills recorded.</td></tr><?php endif; ?>
  <tr class="average-row"><td colspan="2" style="text-align:right">Average Achievement in Soft Skills</td><td class="rating"><?= stars(round(((float)$report['softskills_score'])/20)) ?></td></tr>
  </tbody></table>
  <div class="portal-comment"><div class="portal-box"><div class="summary-label">PORTAL ASSESSMENT</div><div class="summary-value"><?= number_format((float)$report['portal_assessment_score'],0) ?>%</div></div><div class="comment-box"><div class="summary-label">TEACHER'S COMMENT</div><p><?= nl2br(e($report['comment'] ?: '—')) ?></p></div></div>
  <div class="thanks">THANK YOU FOR YOUR SUPPORT!</div>
</div>
<div class="sheet page-two">
  <h2>REPORT CARD<br><?= e(strtoupper($level)) ?></h2>
  <table class="reference-table"><thead><tr><th colspan="2">Score Weightage</th></tr><tr><th>Item</th><th>Percentage</th></tr></thead><tbody><tr><td>Class Attendance</td><td>10%</td></tr><tr><td>Skills in Class</td><td>30%</td></tr><tr><td>Soft Skills Assessment</td><td>10%</td></tr><tr><td>Portal Assessment</td><td>50%</td></tr></tbody></table>
  <table class="reference-table"><thead><tr><th colspan="2">Grading</th></tr><tr><th>Range</th><th>Grade</th></tr></thead><tbody><tr><td>80 – 100</td><td>A</td></tr><tr><td>60 – 79</td><td>B</td></tr><tr><td>30 – 59</td><td>C</td></tr><tr><td>0 – 29</td><td>D</td></tr></tbody></table>
  <p class="reference-note">Generated by JAZRO Admin Portal · <?= e($reportDate) ?></p>
</div>
</body></html>
