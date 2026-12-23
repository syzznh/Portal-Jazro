<?php
declare(strict_types=1);
session_start();

/*
 * JAZRO Parent Portal — Standalone Report Card Viewer
 * This file contains its own PHP, HTML, CSS and JavaScript.
 * Place this file in the same folder as achievements.html.
 */

// Parent authentication
if (
    empty($_SESSION['logged_in']) ||
    $_SESSION['logged_in'] !== true ||
    ($_SESSION['role'] ?? '') !== 'PARENT' ||
    empty($_SESSION['parent_id'])
) {
    header('Location: ../index.html');
    exit;
}

// This page is placed one folder below the parent portal root.
require_once __DIR__ . '/../config/db.php';

$parentId = (int) $_SESSION['parent_id'];
$studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT) ?: 0;
$reportcardId = filter_input(INPUT_GET, 'reportcard_id', FILTER_VALIDATE_INT) ?: 0;

if ($studentId < 1 || $reportcardId < 1) {
    http_response_code(400);
    $pageError = 'The selected report card could not be identified. Please return to Achievements and select a report card again.';
} else {
    $pageError = '';
}

$studentName = '';
$report = null;
$topics = [];
$softSkills = [];

if ($pageError === '') {
    // Confirm that the selected student belongs to the logged-in parent.
    $studentQuery = $conn->prepare(
        'SELECT student_id, student_name
         FROM student
         WHERE student_id = ? AND parent_id = ?
         LIMIT 1'
    );
    $studentQuery->bind_param('ii', $studentId, $parentId);
    $studentQuery->execute();
    $student = $studentQuery->get_result()->fetch_assoc();
    $studentQuery->close();

    if (!$student) {
        http_response_code(403);
        $pageError = 'You do not have permission to view this student report card.';
    } else {
        $studentName = trim((string) $student['student_name']);

        // Only published report cards belonging to this student's parent are accessible.
        $reportQuery = $conn->prepare(
            "SELECT rc.reportcard_id, rc.student_id, rc.class_id,
                    rc.academic_term, rc.academic_year, rc.attendance_score,
                    rc.skills_score, rc.softskills_score, rc.portal_assessment_score,
                    rc.overall_score, rc.grade, rc.report_date, rc.comment,
                    c.class_code, c.class_name, c.class_type
             FROM report_card rc
             INNER JOIN classes c ON c.class_id = rc.class_id
             INNER JOIN student s ON s.student_id = rc.student_id
             WHERE rc.reportcard_id = ?
               AND rc.student_id = ?
               AND s.parent_id = ?
               AND rc.publication_status = 'PUBLISHED'
             LIMIT 1"
        );
        $reportQuery->bind_param('iii', $reportcardId, $studentId, $parentId);
        $reportQuery->execute();
        $report = $reportQuery->get_result()->fetch_assoc();
        $reportQuery->close();

        if (!$report) {
            http_response_code(404);
            $pageError = 'This report card is not available or has not been published by JAZRO Admin.';
        } else {
            $topicQuery = $conn->prepare(
                "SELECT topic_name, item_type, achievement_score
                 FROM report_card_topic
                 WHERE reportcard_id = ?
                   AND item_type IN ('TOPIC', 'SOFT_SKILL')
                 ORDER BY report_topic_id ASC"
            );
            $topicQuery->bind_param('i', $reportcardId);
            $topicQuery->execute();
            $topicResult = $topicQuery->get_result();

            while ($item = $topicResult->fetch_assoc()) {
                $entry = [
                    'name' => (string) $item['topic_name'],
                    'score' => $item['achievement_score'] === null
                        ? null
                        : (float) $item['achievement_score']
                ];

                if ($item['item_type'] === 'SOFT_SKILL') {
                    $softSkills[] = $entry;
                } else {
                    $topics[] = $entry;
                }
            }
            $topicQuery->close();
        }
    }
}

function h(mixed $value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function displayValue(mixed $value, string $suffix = ''): string {
    return ($value === null || $value === '') ? '—' : h($value) . $suffix;
}

function reportDate(mixed $value): string {
    if (!$value) return '—';
    try {
        return (new DateTime((string) $value))->format('d M Y');
    } catch (Throwable $e) {
        return h($value);
    }
}

function stars(mixed $value): string {
    if ($value === null || $value === '' || !is_numeric($value)) return '—';
    $raw = (float) $value;
    $normalized = $raw > 5 ? $raw / 20 : $raw;
    $count = max(0, min(5, (int) round($normalized)));
    return str_repeat('★', $count) . str_repeat('☆', 5 - $count);
}

$overallScore = $report && $report['overall_score'] !== null
    ? number_format((float) $report['overall_score'], 1) . '%'
    : '—';
$attendanceScore = $report && $report['attendance_score'] !== null
    ? number_format((float) $report['attendance_score'], 1) . '%'
    : '—';
$portalScore = $report && $report['portal_assessment_score'] !== null
    ? number_format((float) $report['portal_assessment_score'], 1) . '%'
    : '—';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#09275f">
    <title><?= $report ? h($studentName) . ' — Report Card | JAZRO Parent Portal' : 'Report Card | JAZRO Parent Portal' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy: #09275f;
            --blue: #0879bf;
            --orange: #f07832;
            --ink: #17233f;
            --muted: #6c7b92;
            --line: #d8e1ed;
            --page: #f4f7fc;
        }
        * { box-sizing: border-box; }
        html { min-height: 100%; }
        body {
            margin: 0;
            min-height: 100vh;
            background:
                radial-gradient(circle at 92% 3%, rgba(92,174,232,.12), transparent 24rem),
                linear-gradient(180deg, #f8fbff 0%, var(--page) 100%);
            color: var(--ink);
            font-family: Nunito, Arial, sans-serif;
        }
        button { font: inherit; }
        .page-shell { width: min(1180px, calc(100% - 44px)); margin: 0 auto; padding: 24px 0 34px; }
        .page-toolbar {
            display: flex; align-items: center; justify-content: space-between;
            gap: 14px; margin-bottom: 18px;
        }
        .back-button, .print-button {
            display: inline-flex; align-items: center; justify-content: center; gap: 9px;
            min-height: 42px; padding: 10px 16px; border-radius: 11px;
            font-size: 13px; font-weight: 900; text-decoration: none; cursor: pointer;
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
        }
        .back-button { border: 1px solid #d5e1f0; background: #fff; color: #24436f; }
        .print-button {
            border: 0; color: #fff; background: linear-gradient(110deg, #1014a8, #1768c2);
            box-shadow: 0 7px 16px rgba(16,20,168,.16);
        }
        .report-actions { display: flex; align-items: center; justify-content: flex-end; gap: 9px; }
        .print-action { background: linear-gradient(110deg, #52647f, #34445e); box-shadow: 0 7px 16px rgba(52,68,94,.14); }
        .download-action { background: linear-gradient(110deg, #1014a8, #1768c2); }
        .print-button:disabled { opacity: .65; cursor: wait; transform: none; }
        .back-button:hover, .print-button:hover { transform: translateY(-1px); }
        .page-heading { margin: 0 0 13px; }
        .page-heading span {
            display: block; margin-bottom: 4px; color: #6d83a5;
            font-size: 10px; font-weight: 900; letter-spacing: 1.5px;
        }
        .page-heading h1 { margin: 0; color: #142c60; font-size: 25px; font-weight: 900; }
        .page-heading p { margin: 3px 0 0; color: var(--muted); font-size: 12px; font-weight: 700; }
        .report-frame {
            padding: 18px; border: 1px solid #e0e7f1; border-radius: 18px;
            background: rgba(255,255,255,.78); box-shadow: 0 12px 32px rgba(13,39,95,.07);
        }
        .jazro-report {
            width: 100%; max-width: 1040px; margin: 0 auto; padding: 22px 24px 18px;
            background: #fff; border: 1px solid #d8deea; color: var(--ink);
            font-family: Arial, Helvetica, sans-serif; font-weight: 700;
            box-shadow: 0 10px 28px rgba(13,39,95,.08);
            print-color-adjust: exact; -webkit-print-color-adjust: exact;
        }
        .report-banner {
            display: grid; grid-template-columns: 135px minmax(0,1fr) 160px;
            align-items: center; gap: 18px; min-height: 116px; padding: 12px 18px;
            background: var(--navy); color: #fff;
        }
        .report-brand-mark { display: flex; align-items: center; justify-content: center; min-width: 0; }
        .report-brand-mark img { display: block; width: 92px; height: 92px; max-width: 100%; object-fit: contain; }
        .report-banner-title { text-align: center; min-width: 0; }
        .report-banner-title h2 { margin: 0 0 5px; color: #fff; font-size: clamp(22px,2.8vw,31px); line-height: 1.1; font-weight: 900; letter-spacing: .5px; }
        .report-banner-title p { margin: 4px 0; color: #fff; font-size: clamp(15px,1.9vw,21px); line-height: 1.2; font-weight: 900; text-transform: uppercase; }
        .report-banner-right { align-self: stretch; display: flex; flex-direction: column; align-items: stretch; justify-content: space-between; gap: 8px; min-width: 0; }
        .report-mdec-logo { display: block; width: 100%; height: 53px; object-fit: contain; object-position: center; }
        .report-date { min-height: 42px; display: grid; place-items: center; padding: 8px 6px; background: #e9edf3; color: #1c2a46; text-align: center; font-size: 14px; font-weight: 900; }
        .report-meta-grid { display: grid; grid-template-columns: 1.5fr 1fr 1fr; gap: 12px; margin: 17px 0 10px; }
        .report-meta-box { min-width: 0; border: 1px solid #91aaca; display: flex; flex-direction: column; min-height: 72px; }
        .report-meta-box>span, .report-portal-score>span, .report-teacher-comment>span {
            display: block; background: var(--blue); color: #fff; padding: 7px 10px;
            font-size: 12px; font-weight: 900; letter-spacing: .2px;
        }
        .report-meta-box>strong { display: flex; align-items: center; justify-content: center; flex: 1; padding: 9px 10px; text-align: center; font-size: 15px; line-height: 1.25; font-weight: 900; color: var(--ink); overflow-wrap: anywhere; }
        .report-overall-box .overall-score-content { display: grid; grid-template-columns: 54px minmax(0,1fr); align-items: center; gap: 12px; flex: 1; padding: 9px 12px; }
        .overall-score-content strong { display: grid; place-items: center; min-height: 43px; padding: 4px 8px; background: var(--blue); color: #fff; font-size: 25px; font-weight: 900; }
        .overall-score-content b { display: block; text-align: center; color: var(--ink); font-size: clamp(22px,2.4vw,29px); font-weight: 900; line-height: 1.1; }
        .report-attendance { display: flex; align-items: center; justify-content: space-between; width: min(390px,48%); min-height: 39px; margin: 0 0 11px; border: 1px solid #91aaca; font-size: 12px; }
        .report-attendance strong { padding: 10px 12px; background: var(--blue); color: #fff; font-size: 11px; font-weight: 900; }
        .report-attendance span { padding: 8px 13px; font-weight: 900; font-size: 14px; color: var(--ink); }
        .report-table-wrap { width: 100%; overflow: visible; }
        .jazro-report-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 12px; font-weight: 700; }
        .jazro-report-table th { padding: 8px 10px; background: var(--orange); color: #fff; text-align: left; font-size: 11px; font-weight: 900; letter-spacing: .2px; }
        .jazro-report-table th:first-child, .jazro-report-table td:first-child { width: 8%; text-align: center; }
        .jazro-report-table th:last-child, .jazro-report-table td:last-child { width: 23%; text-align: center; }
        .jazro-report-table td { padding: 7px 10px; border: 1px solid #e6a06e; color: #202a3b; vertical-align: middle; line-height: 1.35; font-weight: 700; overflow-wrap: anywhere; }
        .achievement-stars { display: inline-block; white-space: nowrap; color: #ed8736; font-family: Arial,sans-serif; font-size: 18px; font-weight: 900; letter-spacing: 1px; line-height: 1; }
        .report-average { display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 8px 0 10px; text-align: right; font-size: 12px; font-weight: 900; color: var(--ink); }
        .report-average strong { display: inline-flex; align-items: center; justify-content: center; min-width: 23%; padding: 6px 9px; border: 1px solid #e6a06e; color: #ed8736; font-size: 18px; font-weight: 900; letter-spacing: 1px; white-space: nowrap; }
        .report-soft-heading { margin: 9px 0 5px; }
        .report-soft-title { display: inline-block; padding: 7px 18px; background: var(--blue); color: #fff; font-size: 11px; font-weight: 900; letter-spacing: .2px; }
        .soft-table th { background: #ed8736; }
        .report-bottom-grid { display: grid; grid-template-columns: 22% minmax(0,1fr); gap: 13px; margin-top: 16px; }
        .report-portal-score, .report-teacher-comment { min-width: 0; min-height: 86px; border: 1px solid #91aaca; display: flex; flex-direction: column; }
        .report-portal-score strong { display: grid; place-items: center; flex: 1; padding: 10px 5px; font-size: 27px; font-weight: 900; color: var(--ink); }
        .report-teacher-comment p { flex: 1; display: flex; align-items: center; justify-content: center; margin: 0; padding: 12px 15px; text-align: center; font-size: 12px; line-height: 1.5; font-weight: 800; color: var(--ink); overflow-wrap: anywhere; }
        .report-thanks { margin-top: 17px; text-align: center; font-size: 11px; font-weight: 900; letter-spacing: .25px; color: var(--ink); }
        .report-empty-row { text-align: center !important; color: #69758a !important; font-style: italic; font-weight: 700 !important; }
        .error-card { max-width: 700px; margin: 70px auto; padding: 28px; border: 1px solid #dce6f4; border-radius: 18px; background: #fff; text-align: center; box-shadow: 0 12px 30px rgba(13,39,95,.07); }
        .error-card h2 { margin: 0 0 8px; color: #183366; font-size: 20px; }
        .error-card p { margin: 0 0 18px; color: #63748f; font-size: 13px; line-height: 1.7; }
        .error-card a { display: inline-flex; padding: 10px 15px; border-radius: 9px; background: #125cba; color: #fff; text-decoration: none; font-weight: 900; }

        /* More compact on-screen report layout */
        .page-shell { width: min(1120px, calc(100% - 32px)); padding: 16px 0 22px; }
        .page-toolbar { margin-bottom: 12px; }
        .page-heading { margin-bottom: 9px; }
        .page-heading h1 { font-size: 22px; }
        .report-frame { padding: 12px; border-radius: 15px; }
        .jazro-report { max-width: 1000px; padding: 16px 18px 13px; }
        .report-banner { min-height: 94px; grid-template-columns: 112px minmax(0,1fr) 136px; gap: 13px; padding: 9px 14px; }
        .report-brand-mark img { width: 76px; height: 76px; }
        .report-banner-title h2 { font-size: clamp(20px, 2.3vw, 27px); }
        .report-banner-title p { font-size: clamp(13px, 1.5vw, 18px); }
        .report-mdec-logo { height: 43px; }
        .report-date { min-height: 34px; padding: 6px; font-size: 12px; }
        .report-meta-grid { gap: 9px; margin: 12px 0 8px; }
        .report-meta-box { min-height: 60px; }
        .report-meta-box>span, .report-portal-score>span, .report-teacher-comment>span { padding: 5px 8px; font-size: 10px; }
        .report-meta-box>strong { padding: 7px 8px; font-size: 13px; }
        .report-overall-box .overall-score-content { grid-template-columns: 46px minmax(0,1fr); gap: 8px; padding: 6px 9px; }
        .overall-score-content strong { min-height: 36px; font-size: 21px; }
        .overall-score-content b { font-size: 23px; }
        .report-attendance { min-height: 33px; margin-bottom: 8px; font-size: 11px; }
        .report-attendance strong { padding: 8px 10px; font-size: 10px; }
        .report-attendance span { padding: 6px 10px; font-size: 12px; }
        .jazro-report-table { font-size: 11px; }
        .jazro-report-table th { padding: 6px 8px; font-size: 10px; }
        .jazro-report-table td { padding: 5px 8px; line-height: 1.25; }
        .achievement-stars { font-size: 16px; }
        .report-average { padding: 6px 0 7px; font-size: 11px; }
        .report-average strong { padding: 4px 7px; font-size: 16px; }
        .report-soft-heading { margin: 6px 0 4px; }
        .report-soft-title { padding: 5px 14px; font-size: 10px; }
        .report-bottom-grid { gap: 10px; margin-top: 10px; }
        .report-portal-score, .report-teacher-comment { min-height: 68px; }
        .report-portal-score strong { padding: 7px 4px; font-size: 23px; }
        .report-teacher-comment p { padding: 8px 11px; font-size: 11px; line-height: 1.35; }
        .report-thanks { margin-top: 10px; font-size: 10px; }
        /* Premium on-screen viewer styling. These rules intentionally do not
           target .pdf-export or the print stylesheet. */
        body {
            background:
                radial-gradient(ellipse at 12% 0%, rgba(74, 144, 226, .13), transparent 34rem),
                radial-gradient(ellipse at 92% 18%, rgba(120, 160, 220, .10), transparent 30rem),
                #f3f6fb;
        }
        .page-shell {
            width: min(1080px, calc(100% - 44px));
            padding: 22px 0 30px;
        }
        .viewer-topbar {
            margin-bottom: 15px;
            padding: 17px 20px 15px;
            border: 1px solid rgba(214, 225, 240, .95);
            border-radius: 17px;
            background: rgba(255, 255, 255, .88);
            box-shadow: 0 9px 28px rgba(24, 52, 96, .055);
            backdrop-filter: blur(10px);
        }
        .page-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin: 0 0 13px;
        }
        .back-button, .print-button {
            min-height: 39px;
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: .1px;
        }
        .back-button {
            border: 1px solid #dce5f1;
            background: #f8faff;
            color: #29446d;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.9);
        }
        .back-button:hover {
            background: #eef4fc;
            border-color: #c7d7eb;
        }
        .report-actions { gap: 8px; }
        .print-button {
            gap: 8px;
            border-radius: 10px;
            transition: transform .18s ease, box-shadow .18s ease, filter .18s ease;
        }
        .print-button span {
            display: inline-grid;
            place-items: center;
            width: 17px;
            height: 17px;
            font-size: 15px;
            line-height: 1;
        }
        .print-action {
            color: #29446d;
            border: 1px solid #d8e2ef;
            background: linear-gradient(180deg, #ffffff, #f1f5fb);
            box-shadow: 0 3px 8px rgba(29, 55, 92, .06);
        }
        .download-action {
            color: #fff;
            border: 1px solid #1456a8;
            background: linear-gradient(120deg, #0d367d 0%, #147ac0 100%);
            box-shadow: 0 5px 13px rgba(17, 83, 157, .19);
        }
        .print-button:hover {
            transform: translateY(-1px);
            filter: brightness(1.035);
        }
        .print-action:hover { box-shadow: 0 6px 13px rgba(29,55,92,.11); }
        .download-action:hover { box-shadow: 0 8px 17px rgba(17,83,157,.25); }
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin: 0;
        }
        .page-heading .heading-eyebrow {
            margin: 0 0 4px;
            color: #6680a5;
            font-size: 9px;
            font-weight: 900;
            letter-spacing: 1.35px;
        }
        .page-heading h1 {
            color: #102d63;
            font-size: 23px;
            line-height: 1.2;
            letter-spacing: -.35px;
        }
        .page-heading p {
            margin-top: 4px;
            color: #71819a;
            font-size: 11px;
            font-weight: 800;
        }
        .heading-separator { padding: 0 4px; color: #a8b5c7; }
        .heading-mark {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 8px 12px;
            border: 1px solid #e0e8f3;
            border-radius: 10px;
            background: #f8faff;
            color: #7185a3;
            font-size: 8px;
            font-weight: 900;
            line-height: 1.45;
            letter-spacing: .8px;
        }
        .mark-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #24a477;
            box-shadow: 0 0 0 4px rgba(36,164,119,.12);
        }
        .report-frame {
            width: min(900px, 100%);
            margin: 0 auto;
            padding: 13px;
            border: 1px solid #e0e7f1;
            border-radius: 16px;
            background: rgba(255,255,255,.82);
            box-shadow: 0 13px 34px rgba(20, 47, 91, .075);
        }
        .jazro-report {
            max-width: 850px;
            padding: 14px 16px 12px;
            border: 1px solid #e0e6ef;
            border-radius: 5px;
            box-shadow: 0 3px 12px rgba(16, 42, 82, .055);
        }
        .report-banner {
            min-height: 82px;
            grid-template-columns: 96px minmax(0,1fr) 118px;
            gap: 10px;
            padding: 8px 12px;
        }
        .report-brand-mark img { width: 66px; height: 66px; }
        .report-banner-title h2 { font-size: 22px; }
        .report-banner-title p { font-size: 14px; }
        .report-mdec-logo { height: 37px; }
        .report-date { min-height: 30px; padding: 5px; font-size: 10px; }
        .report-meta-grid { gap: 8px; margin: 10px 0 7px; }
        .report-meta-box { min-height: 54px; }
        .report-meta-box > span { padding: 4px 7px; font-size: 9px; }
        .report-meta-box > strong { padding: 6px 7px; font-size: 11px; }
        .report-overall-box .overall-score-content {
            grid-template-columns: 38px minmax(0,1fr);
            gap: 7px;
            padding: 5px 7px;
        }
        .overall-score-content strong { min-height: 31px; font-size: 18px; }
        .overall-score-content b { font-size: 20px; }
        .report-attendance { min-height: 29px; margin-bottom: 7px; }
        .report-attendance strong { padding: 7px 9px; font-size: 9px; }
        .report-attendance span { padding: 5px 9px; font-size: 11px; }
        .jazro-report-table { font-size: 10px; }
        .jazro-report-table th { padding: 5px 7px; font-size: 9px; }
        .jazro-report-table td { padding: 4px 7px; line-height: 1.2; }
        .achievement-stars { font-size: 14px; letter-spacing: .3px; }
        .report-average { padding: 5px 0 6px; font-size: 10px; }
        .report-average strong { padding: 3px 6px; font-size: 14px; }
        .report-soft-heading { margin: 5px 0 3px; }
        .report-soft-title { padding: 4px 12px; font-size: 9px; }
        .report-bottom-grid { gap: 8px; margin-top: 8px; }
        .report-portal-score, .report-teacher-comment { min-height: 58px; }
        .report-portal-score > span, .report-teacher-comment > span { padding: 4px 7px; font-size: 9px; }
        .report-portal-score strong { padding: 6px 4px; font-size: 20px; }
        .report-teacher-comment p { padding: 7px 9px; font-size: 10px; line-height: 1.3; }
        .report-thanks { margin-top: 8px; font-size: 9px; }

        /* JAZRO portal identity — refined browser viewer only.
           The report PDF export styles below remain untouched. */
        body {
            background:
                radial-gradient(ellipse at 5% 0%, rgba(74, 144, 226, .10), transparent 32rem),
                linear-gradient(180deg, #f6f9fe 0%, #edf2f9 100%);
            color: #172b50;
        }
        .page-shell {
            width: min(1040px, calc(100% - 40px));
            padding: 20px 0 28px;
        }
        .viewer-topbar {
            margin: 0 auto 14px;
            padding: 17px 21px 16px;
            border: 1px solid #dce5f1;
            border-top: 3px solid #1479bd;
            border-radius: 16px;
            background: rgba(255,255,255,.96);
            box-shadow: 0 8px 25px rgba(20, 48, 91, .065);
        }
        .portal-brand-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .portal-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
        }
        .portal-logo-wrap {
            display: grid;
            place-items: center;
            width: 43px;
            height: 43px;
            flex: 0 0 43px;
            border: 1px solid #e2eaf5;
            border-radius: 12px;
            background: linear-gradient(145deg, #f7fbff, #eaf2fc);
        }
        .portal-logo-wrap img {
            width: 34px;
            height: 34px;
            object-fit: contain;
        }
        .portal-brand-copy {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .portal-brand-name {
            color: #09275f;
            font-size: 15px;
            font-weight: 1000;
            letter-spacing: 1.1px;
            line-height: 1.1;
        }
        .portal-brand-subtitle {
            color: #7385a2;
            font-size: 8px;
            font-weight: 900;
            letter-spacing: 1.05px;
        }
        .portal-context {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 11px;
            border: 1px solid #dce7f4;
            border-radius: 999px;
            background: #f5f8fd;
            color: #486486;
            font-size: 9px;
            font-weight: 900;
            letter-spacing: .85px;
            white-space: nowrap;
        }
        .portal-context-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #1d9b72;
            box-shadow: 0 0 0 3px rgba(29,155,114,.12);
        }
        .viewer-divider {
            height: 1px;
            margin: 13px 0 12px;
            background: linear-gradient(90deg, #e3eaf4, #edf2f8 75%, transparent);
        }
        .page-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin: 0 0 15px;
        }
        .back-button, .print-button {
            min-height: 38px;
            padding: 9px 13px;
            border-radius: 9px;
            font-size: 11px;
            font-weight: 900;
        }
        .back-button {
            border: 1px solid #d9e3f0;
            background: #fff;
            color: #29466f;
            box-shadow: 0 2px 5px rgba(25,53,94,.035);
        }
        .back-button:hover {
            background: #f4f8fd;
            border-color: #bfcfe3;
        }
        .report-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .print-button {
            gap: 7px;
            transition: transform .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .print-button span {
            display: inline-grid;
            place-items: center;
            width: 16px;
            height: 16px;
            font-size: 14px;
        }
        .print-action {
            border: 1px solid #d6e1ef;
            background: linear-gradient(180deg, #fff, #f4f7fb);
            color: #29466f;
            box-shadow: 0 2px 6px rgba(25,53,94,.05);
        }
        .download-action {
            border: 1px solid #0c4e9d;
            background: linear-gradient(115deg, #0b367b, #147fc2);
            color: #fff;
            box-shadow: 0 5px 12px rgba(13,83,157,.17);
        }
        .print-button:hover {
            transform: translateY(-1px);
        }
        .print-action:hover { background: #eef4fb; }
        .download-action:hover { box-shadow: 0 7px 16px rgba(13,83,157,.24); }
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            margin: 0;
        }
        .page-heading .heading-eyebrow {
            margin: 0 0 4px;
            color: #6681a5;
            font-size: 8px;
            font-weight: 1000;
            letter-spacing: 1.4px;
        }
        .page-heading h1 {
            margin: 0;
            color: #102d63;
            font-size: 22px;
            line-height: 1.2;
            letter-spacing: -.35px;
        }
        .student-heading-name {
            margin: 4px 0 7px !important;
            color: #536985 !important;
            font-size: 12px !important;
            font-weight: 900 !important;
        }
        .heading-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 9px;
        }
        .meta-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 9px;
            border: 1px solid #dbe7f5;
            border-radius: 7px;
            background: #f4f8fd;
            color: #31577f;
            font-size: 9px;
            font-weight: 900;
        }
        .meta-chip-dot {
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: #1782bf;
        }
        .meta-note {
            color: #8998ad;
            font-size: 9px;
            font-weight: 700;
        }
        .heading-mark {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 9px 12px;
            border: 1px solid #dce8f4;
            border-radius: 10px;
            background: #f8fbff;
            color: #4e6c8d;
        }
        .mark-icon {
            display: grid;
            place-items: center;
            width: 25px;
            height: 25px;
            border-radius: 8px;
            background: #e7f5ef;
            color: #16865f;
            font-size: 15px;
            font-weight: 1000;
        }
        .heading-mark strong, .heading-mark small {
            display: block;
            white-space: nowrap;
        }
        .heading-mark strong {
            color: #315779;
            font-size: 8px;
            letter-spacing: .9px;
        }
        .heading-mark small {
            margin-top: 2px;
            color: #8a9bb0;
            font-size: 7px;
            font-weight: 900;
            letter-spacing: .6px;
        }
        .report-preview-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: min(850px, 100%);
            margin: 0 auto 7px;
            padding: 0 3px;
            color: #8091a9;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .25px;
        }
        .report-preview-label > span:first-child {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: #496b91;
            font-size: 8px;
            font-weight: 1000;
            letter-spacing: 1px;
        }
        .report-preview-label i {
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #1684c1;
        }
        .report-frame {
            width: min(850px, 100%);
            margin: 0 auto;
            padding: 11px;
            border: 1px solid #dce5f0;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 10px 28px rgba(20,47,91,.075);
        }
        .jazro-report {
            max-width: 820px;
            padding: 13px 15px 11px;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            box-shadow: 0 2px 8px rgba(16,42,82,.045);
        }
        @media (max-width: 760px) {
            .page-shell { width: calc(100% - 22px); padding: 12px 0 22px; }
            .viewer-topbar { padding: 13px; margin-bottom: 10px; border-radius: 13px; }
            .portal-logo-wrap { width: 38px; height: 38px; flex-basis: 38px; }
            .portal-logo-wrap img { width: 30px; height: 30px; }
            .portal-brand-name { font-size: 13px; }
            .portal-brand-subtitle { font-size: 7px; letter-spacing: .6px; }
            .portal-context { padding: 6px 8px; font-size: 8px; }
            .page-toolbar { flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
            .back-button, .print-button { min-height: 35px; padding: 8px 9px; font-size: 9px; }
            .report-actions { gap: 5px; }
            .page-heading h1 { font-size: 19px; }
            .student-heading-name { font-size: 10px !important; }
            .meta-note { display: none; }
            .heading-mark { display: none; }
            .report-preview-label { font-size: 7px; }
            .report-frame { padding: 6px; border-radius: 10px; overflow-x: auto; }
            .jazro-report { min-width: 620px; padding: 10px; }
        }

        /* JAZRO Parent Portal visual identity — screen-only polish.
           The report card itself and all A4 PDF/print rules remain unchanged. */
        body {
            background:
                radial-gradient(ellipse at 8% 18%, rgba(49, 132, 219, .10), transparent 29rem),
                linear-gradient(180deg, #f8fbff 0%, #edf3fb 100%) !important;
            color: #142d63;
        }
        .page-shell {
            width: min(1480px, calc(100% - 56px)) !important;
            padding: 0 0 34px !important;
        }
        .portal-page-header {
            width: 100vw;
            margin-left: calc(50% - 50vw);
            background: rgba(255,255,255,.98);
            border-bottom: 1px solid #e2eaf4;
            box-shadow: 0 3px 13px rgba(18, 47, 93, .045);
            position: relative;
        }
        .portal-page-header::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 3px;
            background: linear-gradient(90deg, #101fa8 0%, #168acb 55%, #9bdc42 100%);
        }
        .portal-page-header-inner {
            width: min(1480px, calc(100% - 56px));
            min-height: 82px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }
        .portal-page-title {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .portal-title-icon {
            display: grid;
            place-items: center;
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            border: 1px solid #dce9f8;
            border-radius: 14px;
            background: linear-gradient(145deg, #f1f7ff, #e6f0ff);
            color: #126db1;
            font-size: 27px;
            box-shadow: 0 4px 10px rgba(31, 99, 166, .07);
        }
        .portal-page-title h1 {
            margin: 0;
            color: #111b72;
            font-size: clamp(20px, 2vw, 27px);
            line-height: 1.16;
            font-weight: 1000;
            letter-spacing: -.45px;
        }
        .portal-page-title p {
            margin: 4px 0 0;
            color: #6d7d94;
            font-size: 12px;
            font-weight: 700;
        }
        .parent-account-chip {
            display: flex;
            align-items: center;
            gap: 11px;
            padding-left: 18px;
            border-left: 1px solid #e4eaf2;
        }
        .parent-account-avatar {
            display: grid;
            place-items: center;
            width: 43px;
            height: 43px;
            border-radius: 50%;
            background: linear-gradient(145deg, #278fd1, #102eaa 75%);
            color: #fff;
            font-size: 17px;
            font-weight: 1000;
            box-shadow: 0 4px 10px rgba(17, 68, 160, .2);
        }
        .parent-account-chip span,
        .parent-account-chip strong { display: block; }
        .parent-account-chip span {
            color: #8190a5;
            font-size: 10px;
            font-weight: 700;
        }
        .parent-account-chip strong {
            margin-top: 2px;
            color: #172c50;
            font-size: 13px;
            font-weight: 1000;
        }
        .report-hero-banner {
            position: relative;
            isolation: isolate;
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 170px;
            overflow: hidden;
            margin: 22px 0 21px;
            padding: 25px 34px;
            border-radius: 23px;
            background: linear-gradient(112deg, #101a9e 0%, #1249c2 54%, #0784cf 100%);
            box-shadow: 0 12px 26px rgba(22, 67, 169, .17);
            color: #fff;
        }
        .report-hero-banner::before {
            content: "";
            position: absolute;
            z-index: -1;
            width: 440px;
            height: 440px;
            right: 11%;
            top: -300px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            box-shadow: 0 0 0 45px rgba(255,255,255,.035), 0 0 0 95px rgba(255,255,255,.025);
        }
        .report-hero-banner::after {
            content: "";
            position: absolute;
            z-index: -1;
            right: -4%;
            bottom: -110px;
            width: 60%;
            height: 190px;
            border-radius: 50% 0 0 0;
            background: linear-gradient(120deg, rgba(72,177,238,.22), rgba(255,255,255,.035));
            transform: rotate(-7deg);
        }
        .hero-banner-copy { position: relative; z-index: 2; max-width: 760px; }
        .hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: rgba(255,255,255,.86);
            font-size: 10px;
            font-weight: 1000;
            letter-spacing: 1.8px;
        }
        .hero-eyebrow i {
            display: inline-block;
            width: 23px;
            height: 23px;
            border: 1px solid rgba(255,255,255,.36);
            border-radius: 8px;
            background: rgba(255,255,255,.12);
            position: relative;
        }
        .hero-eyebrow i::after {
            content: "✦";
            position: absolute;
            inset: 0;
            display: grid;
            place-items: center;
            color: #fff;
            font-size: 13px;
        }
        .hero-banner-copy h2 {
            margin: 8px 0 5px;
            color: #fff;
            font-size: clamp(27px, 3vw, 39px);
            font-weight: 1000;
            letter-spacing: -.8px;
            line-height: 1.1;
        }
        .hero-banner-copy p {
            max-width: 690px;
            margin: 0;
            color: rgba(255,255,255,.88);
            font-size: 12px;
            font-weight: 700;
            line-height: 1.55;
        }
        .hero-student-chip {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-top: 14px;
            padding: 7px 12px;
            border: 1px solid rgba(255,255,255,.23);
            border-radius: 999px;
            background: rgba(255,255,255,.13);
            color: #fff;
            font-size: 10px;
            font-weight: 800;
            backdrop-filter: blur(5px);
        }
        .hero-student-chip strong { font-weight: 1000; }
        .hero-student-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #a6e85b;
            box-shadow: 0 0 0 3px rgba(166,232,91,.17);
        }
        .hero-chip-divider { width: 1px; height: 13px; background: rgba(255,255,255,.35); }
        .hero-decoration {
            position: absolute;
            right: 55px;
            top: 50%;
            width: 190px;
            height: 140px;
            transform: translateY(-50%);
            opacity: .95;
        }
        .hero-orbit {
            position: absolute;
            display: block;
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 50%;
        }
        .orbit-one { width: 142px; height: 142px; right: 12px; top: 0; }
        .orbit-two { width: 104px; height: 104px; right: 31px; top: 19px; border-style: dashed; }
        .hero-document {
            position: absolute;
            right: 54px;
            top: 29px;
            display: grid;
            place-items: center;
            width: 72px;
            height: 82px;
            border: 1px solid rgba(255,255,255,.55);
            border-radius: 14px;
            background: linear-gradient(145deg, rgba(255,255,255,.98), rgba(220,240,255,.92));
            color: #1475b9;
            font-size: 43px;
            font-weight: 900;
            box-shadow: 0 12px 25px rgba(5,24,91,.18);
            transform: rotate(7deg);
        }
        .hero-spark { position: absolute; color: #ffe17a; text-shadow: 0 2px 8px rgba(255,210,67,.2); }
        .spark-one { top: 7px; right: 6px; font-size: 22px; }
        .spark-two { bottom: 7px; left: 12px; font-size: 27px; }
        .spark-three { bottom: 15px; right: 21px; font-size: 16px; }
        .report-view-layout {
            grid-template-columns: minmax(0, 1fr) 310px !important;
            align-items: start;
            gap: 20px !important;
        }
        .report-main-column .report-preview-label {
            margin: 0 0 9px;
            color: #8092aa;
            font-size: 9px;
            font-weight: 900;
            letter-spacing: .55px;
        }
        .report-main-column .report-frame {
            padding: 13px;
            border: 1px solid #dce6f2;
            border-radius: 17px;
            box-shadow: 0 9px 25px rgba(18, 48, 92, .065);
        }
        .report-main-column .jazro-report {
            max-width: none;
            padding: 13px 14px 11px;
            border: 1px solid #e4ebf4;
            border-radius: 5px;
            box-shadow: 0 2px 8px rgba(16,42,82,.04);
        }
        .report-side-column {
            padding-top: 25px;
            gap: 15px;
            position: sticky;
            top: 16px;
        }
        .viewer-side-card {
            border: 1px solid #dce6f2;
            border-radius: 16px;
            box-shadow: 0 8px 22px rgba(18, 48, 92, .065);
        }
        .side-card-heading {
            padding: 16px 16px 13px;
            background: linear-gradient(180deg, #fff, #f8fbff);
        }
        .side-heading-icon {
            width: 34px;
            height: 34px;
            flex-basis: 34px;
            border: 1px solid #d9e9f8;
            border-radius: 10px;
            background: #eef6ff;
            color: #176eb4;
            font-size: 18px;
        }
        .side-card-heading h2 { color: #142e67; font-size: 14px; }
        .side-card-heading p { color: #8494aa; font-size: 9px; }
        .side-actions { gap: 10px; padding: 15px; }
        .side-action-button {
            min-height: 46px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 1000;
        }
        .side-download {
            background: linear-gradient(110deg, #102ba8 0%, #087fc7 100%);
            border-color: #1264b5;
            box-shadow: 0 6px 14px rgba(15, 81, 174, .22);
        }
        .side-download:hover {
            box-shadow: 0 9px 18px rgba(15, 81, 174, .28);
        }
        .side-print {
            border: 1px solid #b9cce2;
            background: #f7faff;
            color: #16447c;
        }
        .side-back {
            border: 1px solid #d7e2ef;
            background: #fff;
            color: #385a80;
        }
        .overview-list { padding: 5px 15px 10px; }
        .overview-row { min-height: 47px; }
        .overview-label { color: #405b7c; font-size: 10px; }
        .overview-pill { padding: 6px 11px; font-size: 10px; }
        .overview-value { font-size: 10px; }
        .viewer-side-note {
            border-color: #d8e9f6;
            border-radius: 12px;
            background: linear-gradient(120deg, #eff7ff, #f3fbf8);
        }
        @media (max-width: 1050px) {
            .page-shell { width: calc(100% - 34px) !important; }
            .report-view-layout { grid-template-columns: minmax(0,1fr) 275px !important; gap: 13px !important; }
            .hero-decoration { right: 25px; opacity: .65; }
        }
        @media (max-width: 760px) {
            .page-shell { width: calc(100% - 22px) !important; padding-bottom: 20px !important; }
            .portal-page-header-inner { width: calc(100% - 28px); min-height: 72px; }
            .portal-title-icon { width: 40px; height: 40px; flex-basis: 40px; border-radius: 11px; font-size: 22px; }
            .portal-page-title { gap: 10px; }
            .portal-page-title h1 { font-size: 18px; }
            .portal-page-title p { max-width: 270px; font-size: 9px; }
            .parent-account-chip { padding-left: 10px; gap: 7px; }
            .parent-account-avatar { width: 34px; height: 34px; font-size: 13px; }
            .parent-account-chip span { font-size: 8px; }
            .parent-account-chip strong { font-size: 10px; }
            .report-hero-banner { min-height: 155px; margin: 14px 0; padding: 20px; border-radius: 16px; }
            .hero-banner-copy { max-width: 100%; }
            .hero-banner-copy h2 { font-size: 25px; }
            .hero-banner-copy p { max-width: 80%; font-size: 10px; }
            .hero-student-chip { max-width: 100%; flex-wrap: wrap; font-size: 8px; }
            .hero-decoration { right: -38px; opacity: .22; transform: translateY(-50%) scale(.8); }
            .report-view-layout { grid-template-columns: 1fr !important; gap: 12px !important; }
            .report-side-column { position: static; padding-top: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
            .action-side-card { grid-column: 1 / -1; }
            .viewer-side-note { grid-column: 1 / -1; }
        }
        @media print {
            .portal-page-header, .report-hero-banner { display: none !important; }
        }

        /* High-visibility, accessible action controls — browser viewer only. */
        .action-side-card {
            border: 1px solid #cbdcf0 !important;
            border-top: 4px solid #147fc1 !important;
            box-shadow: 0 12px 28px rgba(18, 62, 126, .11) !important;
            background: linear-gradient(180deg, #ffffff 0%, #fafdff 100%) !important;
        }
        .action-side-card .side-card-heading {
            padding: 17px 17px 14px !important;
            border-bottom: 1px solid #e7eef7 !important;
        }
        .action-side-card .side-heading-icon {
            width: 39px !important;
            height: 39px !important;
            flex-basis: 39px !important;
            border-radius: 12px !important;
            background: linear-gradient(145deg, #e8f4ff, #dcecff) !important;
            border: 1px solid #c9def4 !important;
            color: #126db1 !important;
            font-size: 20px !important;
        }
        .action-side-card .side-card-heading h2 {
            font-size: 15px !important;
            color: #102f6c !important;
            letter-spacing: -.15px;
        }
        .action-side-card .side-card-heading p {
            margin-top: 4px !important;
            font-size: 10px !important;
            color: #7b8da7 !important;
        }
        .action-side-card .side-actions {
            display: flex !important;
            flex-direction: column !important;
            gap: 11px !important;
            padding: 17px !important;
        }
        .action-side-card .side-action-button {
            position: relative;
            display: grid !important;
            grid-template-columns: 42px minmax(0,1fr) 18px;
            align-items: center;
            justify-content: stretch !important;
            gap: 11px !important;
            width: 100%;
            min-height: 65px !important;
            padding: 10px 13px !important;
            border-radius: 12px !important;
            text-align: left;
            text-decoration: none;
            cursor: pointer;
            font-family: inherit;
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease;
        }
        .action-side-card .side-action-button:focus-visible {
            outline: 3px solid rgba(31, 139, 210, .32);
            outline-offset: 3px;
        }
        .action-side-card .side-action-button:hover {
            transform: translateY(-2px);
        }
        .action-side-card .side-action-icon {
            display: grid !important;
            place-items: center;
            width: 42px !important;
            height: 42px !important;
            border-radius: 11px;
            font-size: 23px !important;
            line-height: 1;
        }
        .action-button-copy {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
            min-width: 0;
        }
        .action-button-copy strong {
            display: block;
            font-size: 12px;
            line-height: 1.2;
            font-weight: 1000;
        }
        .action-button-copy small {
            display: block;
            font-size: 9px;
            line-height: 1.25;
            font-weight: 700;
            opacity: .82;
        }
        .action-button-arrow {
            justify-self: end;
            font-size: 19px;
            font-weight: 800;
            opacity: .82;
        }
        .action-side-card .side-download {
            min-height: 76px !important;
            padding: 12px 14px !important;
            border: 1px solid #0758a6 !important;
            color: #fff !important;
            background: linear-gradient(112deg, #102da8 0%, #126bc0 58%, #1593d0 100%) !important;
            box-shadow: 0 8px 17px rgba(13, 85, 170, .24), inset 0 1px 0 rgba(255,255,255,.22) !important;
        }
        .action-side-card .side-download:hover {
            box-shadow: 0 11px 22px rgba(13, 85, 170, .31), inset 0 1px 0 rgba(255,255,255,.25) !important;
        }
        .action-side-card .download-icon {
            color: #fff;
            background: rgba(255,255,255,.16);
            border: 1px solid rgba(255,255,255,.24);
            font-size: 26px !important;
        }
        .action-side-card .side-download .action-button-copy strong {
            font-size: 13px;
            letter-spacing: .1px;
        }
        .action-side-card .side-download .action-button-copy small { color: rgba(255,255,255,.88); }
        .action-side-card .side-print {
            min-height: 64px !important;
            border: 1.5px solid #b8cce4 !important;
            color: #17477f !important;
            background: linear-gradient(180deg, #fff, #f3f8fe) !important;
            box-shadow: 0 3px 8px rgba(25, 67, 117, .055) !important;
        }
        .action-side-card .side-print:hover {
            border-color: #7faed8 !important;
            background: #edf6ff !important;
            box-shadow: 0 7px 13px rgba(25, 67, 117, .10) !important;
        }
        .action-side-card .print-icon {
            color: #176fb0;
            background: #e8f3fd;
            border: 1px solid #d2e5f7;
        }
        .action-side-card .side-back {
            min-height: 57px !important;
            border: 1px solid #dce6f1 !important;
            color: #385777 !important;
            background: #fff !important;
        }
        .action-side-card .side-back:hover {
            border-color: #b8cde4 !important;
            background: #f6faff !important;
        }
        .action-side-card .back-icon {
            width: 36px !important;
            height: 36px !important;
            color: #47739e;
            background: #f0f5fb;
            border: 1px solid #e1eaf4;
            font-size: 17px !important;
        }
        .action-side-card .side-back .action-button-copy strong { font-size: 10px; }
        .action-side-card .side-back .action-button-copy small { color: #8192a8; }
        .side-action-separator {
            height: 1px;
            margin: 1px 2px;
            background: linear-gradient(90deg, transparent, #e2eaf3 12%, #e2eaf3 88%, transparent);
        }
        @media (max-width: 760px) {
            .action-side-card .side-actions { padding: 13px !important; gap: 9px !important; }
            .action-side-card .side-action-button { min-height: 59px !important; }
            .action-side-card .side-download { min-height: 68px !important; }
        }

        /* Landscape-style report viewer with JAZRO portal side panel.
           Only the on-screen composition changes; PDF export still captures
           #reportTemplate alone and keeps its portrait A4 layout. */
        .report-view-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 260px;
            align-items: start;
            gap: 16px;
            width: 100%;
        }
        .report-main-column { min-width: 0; }
        .report-main-column .report-preview-label {
            width: 100%;
            margin-bottom: 7px;
        }
        .report-main-column .report-frame {
            width: 100%;
            max-width: none;
            margin: 0;
            padding: 10px;
        }
        .report-main-column .jazro-report {
            max-width: none;
            padding: 12px 13px 10px;
        }
        .report-side-column {
            display: flex;
            flex-direction: column;
            gap: 13px;
            padding-top: 21px;
            min-width: 0;
        }
        .viewer-side-card {
            overflow: hidden;
            border: 1px solid #dce6f2;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 6px 18px rgba(19, 51, 94, .055);
        }
        .side-card-heading {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 13px 14px 11px;
            border-bottom: 1px solid #edf1f6;
            background: linear-gradient(180deg, #fff, #fbfdff);
        }
        .side-heading-icon {
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            flex: 0 0 30px;
            border: 1px solid #d9e8f7;
            border-radius: 9px;
            background: #eef6fd;
            color: #1477b8;
            font-size: 17px;
            font-weight: 900;
        }
        .side-card-heading h2 {
            margin: 0;
            color: #17386d;
            font-size: 13px;
            line-height: 1.2;
            font-weight: 1000;
        }
        .side-card-heading p {
            margin: 3px 0 0;
            color: #91a0b4;
            font-size: 9px;
            font-weight: 700;
        }
        .side-actions {
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 13px;
        }
        .side-action-button {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            width: 100%;
            min-height: 39px;
            padding: 9px 11px;
            border: 1px solid #d4e0ee;
            border-radius: 9px;
            color: #24466f;
            background: #fff;
            text-decoration: none;
            font: inherit;
            font-size: 10px;
            font-weight: 900;
            cursor: pointer;
            transition: transform .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .side-action-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 5px 12px rgba(23, 61, 105, .09);
        }
        .side-download {
            border-color: #0c579f;
            color: #fff;
            background: linear-gradient(115deg, #0b367b, #1684c5);
            box-shadow: 0 5px 12px rgba(15, 91, 160, .17);
        }
        .side-print { background: #f8fbff; }
        .side-back { background: #fff; }
        .side-action-icon {
            display: inline-grid;
            place-items: center;
            width: 17px;
            height: 17px;
            font-size: 17px;
            line-height: 1;
        }
        .overview-list { padding: 4px 13px 8px; }
        .overview-row {
            display: grid;
            grid-template-columns: 22px minmax(0,1fr) auto;
            align-items: center;
            gap: 8px;
            min-height: 43px;
            border-bottom: 1px solid #edf1f6;
        }
        .overview-row:last-child { border-bottom: 0; }
        .overview-symbol {
            display: grid;
            place-items: center;
            width: 21px;
            height: 21px;
            border-radius: 7px;
            background: #f0f6fd;
            color: #2379bd;
            font-size: 14px;
            font-weight: 1000;
        }
        .trophy-symbol { color: #d99a24; background: #fff8e9; }
        .score-symbol { color: #e58a2e; background: #fff5e9; }
        .attendance-symbol { color: #237fc0; }
        .group-symbol { color: #4a8ab9; }
        .term-symbol { color: #2879ba; }
        .overview-label {
            color: #405875;
            font-size: 10px;
            font-weight: 800;
        }
        .overview-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 39px;
            padding: 5px 9px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 1000;
        }
        .grade-pill { color: #145b9e; background: #e4f1fd; }
        .score-pill { color: #145b9e; background: #e9f3fc; }
        .overview-value {
            color: #213b60;
            font-size: 10px;
            font-weight: 1000;
            text-align: right;
        }
        .viewer-side-note {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 10px 11px;
            border: 1px solid #dce9f4;
            border-radius: 10px;
            background: linear-gradient(120deg, #f2f8fd, #f8fbff);
        }
        .side-note-check {
            display: grid;
            place-items: center;
            width: 18px;
            height: 18px;
            flex: 0 0 18px;
            border-radius: 50%;
            background: #e2f4ed;
            color: #16855e;
            font-size: 11px;
            font-weight: 1000;
        }
        .viewer-side-note p {
            margin: 0;
            color: #70849d;
            font-size: 9px;
            font-weight: 700;
            line-height: 1.45;
        }
        @media (max-width: 980px) {
            .report-view-layout { grid-template-columns: minmax(0,1fr) 235px; gap: 12px; }
            .report-main-column .jazro-report { padding: 10px; }
            .report-side-column { padding-top: 20px; }
        }
        @media (max-width: 760px) {
            .report-view-layout { grid-template-columns: 1fr; gap: 11px; }
            .report-side-column { padding-top: 0; display: grid; grid-template-columns: 1fr 1fr; align-items: start; }
            .viewer-side-note { grid-column: 1 / -1; }
            .report-main-column .report-frame { overflow-x: auto; }
        }
        @media print {
            .report-side-column, .report-preview-label, .viewer-topbar { display: none !important; }
            .report-view-layout { display: block !important; }
            .report-main-column { width: 100% !important; }
            .report-main-column .report-frame { width: 100% !important; }
        }

        /* PDF-only layout tuned against the supplied one-page report-card PDF.
           A narrower portrait canvas plus taller table rows keeps the report
           visually balanced instead of shrinking a wide, short screenshot. */
        .jazro-report.pdf-export {
            width: 760px !important;
            max-width: 760px !important;
            min-width: 760px !important;
            margin: 0 auto !important;
            padding: 18px 18px 16px !important;
            border: 1px solid #d8deea !important;
            box-shadow: none !important;
        }
        .jazro-report.pdf-export .report-banner {
            min-height: 126px !important;
            grid-template-columns: 112px minmax(0, 1fr) 132px !important;
            gap: 12px !important;
            padding: 10px 13px !important;
        }
        .jazro-report.pdf-export .report-brand-mark img {
            width: 88px !important;
            height: 88px !important;
        }
        .jazro-report.pdf-export .report-banner-title h2 {
            font-size: 25px !important;
            line-height: 1.15 !important;
        }
        .jazro-report.pdf-export .report-banner-title p {
            font-size: 16px !important;
            line-height: 1.2 !important;
        }
        .jazro-report.pdf-export .report-mdec-logo {
            height: 48px !important;
        }
        .jazro-report.pdf-export .report-date {
            min-height: 39px !important;
            font-size: 12px !important;
        }
        .jazro-report.pdf-export .report-meta-grid {
            gap: 10px !important;
            margin: 15px 0 10px !important;
        }
        .jazro-report.pdf-export .report-meta-box {
            min-height: 70px !important;
        }
        .jazro-report.pdf-export .report-meta-box > span,
        .jazro-report.pdf-export .report-portal-score > span,
        .jazro-report.pdf-export .report-teacher-comment > span {
            padding: 6px 9px !important;
            font-size: 10px !important;
        }
        .jazro-report.pdf-export .report-meta-box > strong {
            padding: 8px 9px !important;
            font-size: 13px !important;
        }
        .jazro-report.pdf-export .report-overall-box .overall-score-content {
            grid-template-columns: 44px minmax(0, 1fr) !important;
            gap: 8px !important;
            padding: 7px 9px !important;
        }
        .jazro-report.pdf-export .overall-score-content strong {
            min-height: 38px !important;
            font-size: 21px !important;
        }
        .jazro-report.pdf-export .overall-score-content b {
            font-size: 23px !important;
        }
        .jazro-report.pdf-export .report-attendance {
            width: 48% !important;
            min-height: 37px !important;
            margin: 0 0 11px !important;
        }
        .jazro-report.pdf-export .report-attendance strong {
            padding: 9px 11px !important;
            font-size: 10px !important;
        }
        .jazro-report.pdf-export .report-attendance span {
            padding: 8px 12px !important;
            font-size: 13px !important;
        }
        .jazro-report.pdf-export .jazro-report-table {
            font-size: 12px !important;
            line-height: 1.25 !important;
        }
        .jazro-report.pdf-export .jazro-report-table th {
            padding: 8px 10px !important;
            font-size: 10px !important;
            line-height: 1.2 !important;
        }
        .jazro-report.pdf-export .jazro-report-table td {
            min-height: 31px !important;
            height: 31px !important;
            padding: 7px 9px !important;
            font-size: 11.5px !important;
            line-height: 1.25 !important;
        }
        .jazro-report.pdf-export .achievement-stars {
            font-size: 16px !important;
            letter-spacing: .3px !important;
        }
        .jazro-report.pdf-export .report-average {
            gap: 10px !important;
            padding: 8px 0 10px !important;
            font-size: 11px !important;
        }
        .jazro-report.pdf-export .report-average strong {
            min-width: 23% !important;
            padding: 6px 8px !important;
            font-size: 15px !important;
        }
        .jazro-report.pdf-export .report-soft-heading {
            margin: 9px 0 5px !important;
        }
        .jazro-report.pdf-export .report-soft-title {
            padding: 7px 16px !important;
            font-size: 10px !important;
        }
        .jazro-report.pdf-export .soft-table td {
            min-height: 37px !important;
            height: 37px !important;
            padding-top: 9px !important;
            padding-bottom: 9px !important;
        }
        .jazro-report.pdf-export .report-bottom-grid {
            gap: 12px !important;
            margin-top: 15px !important;
        }
        .jazro-report.pdf-export .report-portal-score,
        .jazro-report.pdf-export .report-teacher-comment {
            min-height: 82px !important;
        }
        .jazro-report.pdf-export .report-portal-score strong {
            padding: 9px 5px !important;
            font-size: 24px !important;
        }
        .jazro-report.pdf-export .report-teacher-comment p {
            padding: 11px 14px !important;
            font-size: 11px !important;
            line-height: 1.4 !important;
        }
        .jazro-report.pdf-export .report-thanks {
            margin-top: 14px !important;
            font-size: 9px !important;
        }

        @media (max-width: 760px) {
            .page-shell { width: min(100% - 20px, 1080px); padding-top: 12px; }
            .viewer-topbar { padding: 12px; margin-bottom: 10px; border-radius: 13px; }
            .page-toolbar { align-items: center; flex-wrap: wrap; gap: 9px; margin-bottom: 10px; }
            .back-button, .print-button { min-height: 36px; padding: 8px 10px; font-size: 10px; }
            .report-actions { flex: 1; justify-content: flex-end; flex-wrap: wrap; }
            .page-heading h1 { font-size: 19px; }
            .page-heading .heading-eyebrow { font-size: 8px; letter-spacing: 1px; }
            .page-heading p { font-size: 10px; }
            .heading-mark { display: none; }
            .report-frame { width: 100%; padding: 7px; border-radius: 11px; overflow-x: auto; }
            .jazro-report { min-width: 620px; padding: 10px; }
            .report-banner { grid-template-columns: 70px minmax(0,1fr) 88px; gap: 6px; padding: 8px; min-height: 78px; }
            .report-brand-mark img { width: 62px; height: 62px; }
            .report-mdec-logo { height: 32px; }
            .report-date { min-height: 28px; font-size: 9px; }
            .report-banner-title h2 { font-size: 16px; }
            .report-banner-title p { font-size: 10px; }
            .report-meta-grid { grid-template-columns: 1.25fr .8fr 1fr; gap: 5px; margin-top: 8px; }
            .report-meta-box { min-height: 49px; }
            .report-meta-box > span { padding: 4px; font-size: 8px; }
            .report-meta-box > strong { padding: 5px 3px; font-size: 9px; }
            .report-overall-box .overall-score-content { grid-template-columns: 27px minmax(0,1fr); gap: 4px; padding: 4px; }
            .overall-score-content strong { min-height: 26px; font-size: 14px; }
            .overall-score-content b { font-size: 14px; }
            .report-attendance { width: 62%; }
            .jazro-report-table { font-size: 9px; }
            .jazro-report-table th { padding: 5px 4px; font-size: 8px; }
            .jazro-report-table td { padding: 4px; }
            .achievement-stars { font-size: 12px; letter-spacing: 0; }
            .report-average { font-size: 8px; gap: 5px; }
            .report-average strong { min-width: 25%; font-size: 12px; padding: 4px 3px; }
            .report-bottom-grid { grid-template-columns: 28% minmax(0,1fr); gap: 6px; }
            .report-portal-score > span, .report-teacher-comment > span { font-size: 7px; padding: 4px; }
            .report-portal-score strong { font-size: 17px; }
            .report-teacher-comment p { font-size: 8px; padding: 7px; }
        }

        @media print {
            /* A4 portrait, matching the original report-card layout */
            @page {
                size: A4 portrait;
                margin: 7mm;
            }

            html, body {
                width: auto !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }

            body {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .page-toolbar, .page-heading, .no-print {
                display: none !important;
            }

            .page-shell {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .report-frame {
                display: block !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                background: #fff !important;
                box-shadow: none !important;
                overflow: visible !important;
            }

            .jazro-report {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 3mm 3.5mm 2.5mm !important;
                border: 0 !important;
                box-shadow: none !important;
                font-family: Arial, Helvetica, sans-serif !important;
                transform: none !important;
                zoom: 1 !important;
            }

            .report-banner {
                min-height: 25mm !important;
                grid-template-columns: 25mm minmax(0, 1fr) 29mm !important;
                gap: 3mm !important;
                padding: 2mm 3mm !important;
            }

            .report-brand-mark img {
                width: 21mm !important;
                height: 21mm !important;
            }

            .report-banner-title h2 {
                margin-bottom: 1mm !important;
                font-size: 18pt !important;
                line-height: 1.1 !important;
            }

            .report-banner-title p {
                margin: 1mm 0 !important;
                font-size: 11pt !important;
                line-height: 1.15 !important;
            }

            .report-mdec-logo {
                height: 12mm !important;
            }

            .report-date {
                min-height: 7mm !important;
                padding: 1mm !important;
                font-size: 8pt !important;
            }

            .report-meta-grid {
                grid-template-columns: 1.5fr 1fr 1fr !important;
                gap: 2mm !important;
                margin: 2.5mm 0 2mm !important;
            }

            .report-meta-box {
                min-height: 14mm !important;
            }

            .report-meta-box > span,
            .report-portal-score > span,
            .report-teacher-comment > span {
                padding: 1mm 1.8mm !important;
                font-size: 7pt !important;
            }

            .report-meta-box > strong {
                padding: 1.5mm 2mm !important;
                font-size: 9pt !important;
                line-height: 1.15 !important;
            }

            .report-overall-box .overall-score-content {
                grid-template-columns: 10mm minmax(0, 1fr) !important;
                gap: 1.5mm !important;
                padding: 1mm 1.5mm !important;
            }

            .overall-score-content strong {
                min-height: 9mm !important;
                font-size: 13pt !important;
            }

            .overall-score-content b {
                font-size: 15pt !important;
            }

            .report-attendance {
                width: 48% !important;
                min-height: 7mm !important;
                margin: 0 0 2mm !important;
                font-size: 7pt !important;
            }

            .report-attendance strong {
                padding: 1.2mm 2mm !important;
                font-size: 7pt !important;
            }

            .report-attendance span {
                padding: 1mm 2mm !important;
                font-size: 8pt !important;
            }

            .report-table-wrap {
                width: 100% !important;
                overflow: visible !important;
            }

            .jazro-report-table {
                width: 100% !important;
                font-size: 7.2pt !important;
                line-height: 1.1 !important;
            }

            .jazro-report-table th {
                padding: 1.1mm 1.8mm !important;
                font-size: 6.8pt !important;
                line-height: 1.1 !important;
            }

            .jazro-report-table td {
                padding: 1mm 1.8mm !important;
                line-height: 1.12 !important;
                font-size: 7.2pt !important;
            }

            .achievement-stars {
                font-size: 9pt !important;
                letter-spacing: .2px !important;
            }

            .report-average {
                gap: 2mm !important;
                padding: 1mm 0 1.5mm !important;
                font-size: 7pt !important;
                line-height: 1.1 !important;
            }

            .report-average strong {
                min-width: 23% !important;
                padding: .8mm 1.5mm !important;
                font-size: 9pt !important;
            }

            .report-soft-heading {
                margin: 1.5mm 0 1mm !important;
            }

            .report-soft-title {
                padding: 1mm 2.5mm !important;
                font-size: 7pt !important;
            }

            .report-bottom-grid {
                grid-template-columns: 22% minmax(0, 1fr) !important;
                gap: 2.5mm !important;
                margin-top: 2.5mm !important;
            }

            .report-portal-score,
            .report-teacher-comment {
                min-height: 17mm !important;
            }

            .report-portal-score strong {
                padding: 1.5mm !important;
                font-size: 16pt !important;
            }

            .report-teacher-comment p {
                padding: 1.5mm 2.5mm !important;
                font-size: 7.2pt !important;
                line-height: 1.2 !important;
            }

            .report-thanks {
                margin-top: 2mm !important;
                font-size: 6.8pt !important;
            }

            .report-banner,
            .report-meta-grid,
            .report-bottom-grid,
            .jazro-report-table tr {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>
<?php if ($pageError !== ''): ?>
    <main class="page-shell">
        <section class="error-card">
            <h2>Report Card Unavailable</h2>
            <p><?= h($pageError) ?></p>
            <a href="achievements.html">Back to Achievements</a>
        </section>
    </main>
<?php else: ?>
    <main class="page-shell">
        <header class="portal-page-header">
            <div class="portal-page-header-inner">
                <div class="portal-page-title">
                    <div class="portal-title-icon" aria-hidden="true">▤</div>
                    <div>
                        <h1>Student Report Card</h1>
                        <p>View and download your child's academic performance and progress.</p>
                    </div>
                </div>
                <div class="parent-account-chip">
                    <div class="parent-account-avatar">P</div>
                    <div><span>Parent Account</span><strong>Parent</strong></div>
                </div>
            </div>
        </header>

        <section class="report-hero-banner">
            <div class="hero-banner-copy">
                <span class="hero-eyebrow"><i></i> YOUR CHILD'S JAZRO JOURNEY</span>
                <h2>Academic Progress</h2>
                <p>Celebrate every milestone and explore your child's learning achievements at JAZRO.</p>
                <div class="hero-student-chip">
                    <span class="hero-student-dot"></span>
                    <strong><?= h($studentName) ?></strong>
                    <span class="hero-chip-divider"></span>
                    <span><?= h(($report['academic_term'] ?? '') !== '' ? $report['academic_term'] : 'Academic Report') ?></span>
                </div>
            </div>
            <div class="hero-decoration" aria-hidden="true">
                <span class="hero-orbit orbit-one"></span>
                <span class="hero-orbit orbit-two"></span>
                <span class="hero-document">▤</span>
                <span class="hero-spark spark-one">✦</span>
                <span class="hero-spark spark-two">✧</span>
                <span class="hero-spark spark-three">✦</span>
            </div>
        </section>

        <div class="report-view-layout">
            <section class="report-main-column">
                <div class="report-preview-label">
                    <span><i></i> REPORT CARD PREVIEW</span>
                    <span>Official academic record</span>
                </div>
                <section class="report-frame">
                    <article class="jazro-report" id="reportTemplate" data-student-name="<?= h($studentName) ?>">
                <header class="report-banner">
                    <div class="report-brand-mark">
                        <img src="../assets/images/logojazroA.png" alt="JAZRO logo">
                    </div>
                    <div class="report-banner-title">
                        <h2>REPORT CARD</h2>
                        <p><?= displayValue($report['academic_term'] ?? null) ?></p>
                    </div>
                    <div class="report-banner-right">
                        <img class="report-mdec-logo" src="../assets/images/mdeclogo.png" alt="MDEC logo">
                        <div class="report-date"><?= h(reportDate($report['report_date'] ?? null)) ?></div>
                    </div>
                </header>

                <div class="report-meta-grid">
                    <div class="report-meta-box">
                        <span>NAME</span>
                        <strong><?= h($studentName) ?></strong>
                    </div>
                    <div class="report-meta-box">
                        <span>GROUP</span>
                        <strong><?= displayValue($report['class_code'] ?? null) ?></strong>
                    </div>
                    <div class="report-meta-box report-overall-box">
                        <span>OVERALL SCORE</span>
                        <div class="overall-score-content">
                            <strong><?= displayValue($report['grade'] ?? null) ?></strong>
                            <b><?= h($overallScore) ?></b>
                        </div>
                    </div>
                </div>

                <div class="report-attendance">
                    <strong>CLASS ATTENDANCE</strong>
                    <span><?= h($attendanceScore) ?></span>
                </div>

                <div class="report-table-wrap">
                    <table class="jazro-report-table">
                        <thead><tr><th>NO.</th><th>CLASS TOPICS</th><th>ACHIEVEMENT</th></tr></thead>
                        <tbody>
                        <?php if ($topics): ?>
                            <?php foreach ($topics as $index => $item): ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><?= h($item['name']) ?></td>
                                    <td><span class="achievement-stars"><?= h(stars($item['score'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" class="report-empty-row">No class topic records available.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="report-average">
                    <span>Average Achievement in Class</span>
                    <strong><?= h(stars($report['skills_score'] ?? null)) ?></strong>
                </div>

                <div class="report-soft-heading"><span class="report-soft-title">SOFT SKILLS</span></div>
                <div class="report-table-wrap">
                    <table class="jazro-report-table soft-table">
                        <thead><tr><th>NO.</th><th>ASSESSMENT DESCRIPTIONS</th><th>SCORE</th></tr></thead>
                        <tbody>
                        <?php if ($softSkills): ?>
                            <?php foreach ($softSkills as $index => $item): ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><?= h($item['name']) ?></td>
                                    <td><span class="achievement-stars"><?= h(stars($item['score'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" class="report-empty-row">No soft skill records available.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="report-average report-soft-average">
                    <span>Average Achievement in Class</span>
                    <strong><?= h(stars($report['softskills_score'] ?? null)) ?></strong>
                </div>

                <div class="report-bottom-grid">
                    <div class="report-portal-score">
                        <span>PORTAL ASSESSMENT</span>
                        <strong><?= h($portalScore) ?></strong>
                    </div>
                    <div class="report-teacher-comment">
                        <span>TEACHERS COMMENT</span>
                        <p><?= h(($report['comment'] ?? '') !== '' ? $report['comment'] : 'No teacher comment provided.') ?></p>
                    </div>
                </div>
                <footer class="report-thanks">THANK YOU FOR YOUR SUPPORT!</footer>
                    </article>
                </section>
            </section>

            <aside class="report-side-column">
                <section class="viewer-side-card action-side-card">
                    <div class="side-card-heading">
                        <span class="side-heading-icon">▤</span>
                        <div>
                            <h2>Report Card Actions</h2>
                            <p>Keep a copy of this report</p>
                        </div>
                    </div>
                    <div class="side-actions">
                        <button class="side-action-button side-download" id="sideDownloadPdf" type="button">
                            <span class="side-action-icon download-icon" aria-hidden="true">↓</span>
                            <span class="action-button-copy">
                                <strong>Download PDF</strong>
                                <small>Save a copy to your device</small>
                            </span>
                            <span class="action-button-arrow" aria-hidden="true">↗</span>
                        </button>
                        <button class="side-action-button side-print" id="sidePrintReport" type="button">
                            <span class="side-action-icon print-icon" aria-hidden="true">▤</span>
                            <span class="action-button-copy">
                                <strong>Print Report Card</strong>
                                <small>Open print settings</small>
                            </span>
                            <span class="action-button-arrow" aria-hidden="true">›</span>
                        </button>
                        <div class="side-action-separator"></div>
                        <a class="side-action-button side-back" href="achievements.html">
                            <span class="side-action-icon back-icon" aria-hidden="true">←</span>
                            <span class="action-button-copy">
                                <strong>Back to Achievements</strong>
                                <small>Return to your child's records</small>
                            </span>
                            <span class="action-button-arrow" aria-hidden="true">›</span>
                        </a>
                    </div>
                </section>

                <section class="viewer-side-card overview-side-card">
                    <div class="side-card-heading">
                        <span class="side-heading-icon">▥</span>
                        <div>
                            <h2>Quick Overview</h2>
                            <p>Student performance at a glance</p>
                        </div>
                    </div>
                    <div class="overview-list">
                        <div class="overview-row">
                            <span class="overview-symbol trophy-symbol">★</span>
                            <span class="overview-label">Overall Grade</span>
                            <strong class="overview-pill grade-pill"><?= displayValue($report['grade'] ?? null) ?></strong>
                        </div>
                        <div class="overview-row">
                            <span class="overview-symbol score-symbol">◎</span>
                            <span class="overview-label">Overall Score</span>
                            <strong class="overview-pill score-pill"><?= h($overallScore) ?></strong>
                        </div>
                        <div class="overview-row">
                            <span class="overview-symbol attendance-symbol">◷</span>
                            <span class="overview-label">Class Attendance</span>
                            <strong class="overview-value"><?= h($attendanceScore) ?></strong>
                        </div>
                        <div class="overview-row">
                            <span class="overview-symbol group-symbol">▦</span>
                            <span class="overview-label">Class Group</span>
                            <strong class="overview-value"><?= displayValue($report['class_code'] ?? null) ?></strong>
                        </div>
                        <div class="overview-row">
                            <span class="overview-symbol term-symbol">▣</span>
                            <span class="overview-label">Academic Term</span>
                            <strong class="overview-value"><?= h(($report['academic_term'] ?? '') !== '' ? $report['academic_term'] : '—') ?></strong>
                        </div>
                    </div>
                </section>

                <div class="viewer-side-note">
                    <span class="side-note-check">✓</span>
                    <p>This report card reflects the published academic record for the selected student.</p>
                </div>
            </aside>
        </div>
    </main>
<?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous"></script>
<script>
(() => {
    const printButton = document.getElementById('sidePrintReport');
    const report = document.getElementById('reportTemplate');
    const frame = document.querySelector('.report-frame');
    const downloadButton = document.getElementById('sideDownloadPdf');

    // Print uses the browser's native print dialog.
    if (printButton) {
        printButton.addEventListener('click', () => window.print());
    }

    // Download PDF generates and saves an A4 PDF directly to the user's device.
    if (downloadButton) {
        downloadButton.addEventListener('click', async () => {
            if (!report) return;

            if (!window.html2canvas || !window.jspdf || !window.jspdf.jsPDF) {
                alert('PDF download is unavailable right now. Please use the Print button and choose Save as PDF.');
                return;
            }

            const originalLabel = downloadButton.textContent;
            downloadButton.disabled = true;
            downloadButton.textContent = 'Preparing PDF...';

            try {
                // Apply the fuller report proportions shown in the original
                // A4 reference before capturing the report for PDF output.
                report.classList.add('pdf-export');
                await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));

                const canvas = await window.html2canvas(report, {
                    scale: 2,
                    windowWidth: 800,
                    useCORS: true,
                    backgroundColor: '#ffffff',
                    logging: false,
                    scrollX: 0,
                    scrollY: 0
                });

                const { jsPDF } = window.jspdf;
                const pdf = new jsPDF({
                    orientation: 'portrait',
                    unit: 'mm',
                    format: 'a4',
                    compress: true
                });

                const pageWidth = 210;
                const pageHeight = 297;
                const margin = 7;
                const maxWidth = pageWidth - (margin * 2);
                const maxHeight = pageHeight - (margin * 2);
                const ratio = Math.min(maxWidth / canvas.width, maxHeight / canvas.height);
                const imageWidth = canvas.width * ratio;
                const imageHeight = canvas.height * ratio;
                const x = (pageWidth - imageWidth) / 2;
                const y = (pageHeight - imageHeight) / 2;

                pdf.addImage(canvas.toDataURL('image/jpeg', 0.96), 'JPEG', x, y, imageWidth, imageHeight);
                const studentName = (report.dataset.studentName || 'Student')
                    .replace(/[^a-z0-9-_]+/gi, '_')
                    .replace(/^_+|_+$/g, '');
                pdf.save(`JAZRO_Report_Card_${studentName || 'Student'}.pdf`);
            } catch (error) {
                console.error('PDF generation failed:', error);
                alert('Unable to generate the PDF right now. Please try again or use the Print button and choose Save as PDF.');
            } finally {
                report.classList.remove('pdf-export');
                downloadButton.disabled = false;
                downloadButton.textContent = originalLabel;
            }
        });
    }
})();
</script>
</body>
</html>
