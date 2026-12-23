<?php
session_start();

if (
    !isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true ||
    !isset($_SESSION["role"]) || $_SESSION["role"] !== "PARENT" ||
    !isset($_SESSION["parent_id"])
) {
    header("Location: ../index.html");
    exit;
}

require_once __DIR__ . "/../config/db.php";

$parentId = (int) $_SESSION["parent_id"];
$children = [];
$registeredChildren = 0;
$activeClasses = 0;
$attendanceRate = null;
$attendanceTotal = 0;
$attendanceAttended = 0;
$attendanceByStudent = [];
$monthLabel = date("M Y");

/* Registered children belonging to this parent, with their active class details. */
$sqlChildren = "
    SELECT
        s.student_id,
        s.student_name,
        s.gender,
        GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR ' • ') AS class_names,
        GROUP_CONCAT(DISTINCT c.class_type ORDER BY c.class_type SEPARATOR ', ') AS class_types
    FROM student s
    LEFT JOIN enrollment e
        ON e.student_id = s.student_id
       AND e.status = 'Active'
    LEFT JOIN classes c
        ON c.class_id = e.class_id
       AND c.status = 'Active'
    WHERE s.parent_id = ?
    GROUP BY s.student_id, s.student_name, s.gender
    ORDER BY s.student_name ASC
";
$stmt = $conn->prepare($sqlChildren);
if ($stmt) {
    $stmt->bind_param("i", $parentId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["class_names"] = $row["class_names"] ?: "Class details not available";
        $row["class_types"] = $row["class_types"] ?: "Not assigned";
        $row["avatar"] = (strtolower((string)($row["gender"] ?? "")) === "female")
            ? "../assets/images/students/student-girl.png"
            : "../assets/images/students/student-boy.png";
        $children[] = $row;
    }
    $stmt->close();
}
$registeredChildren = count($children);

/* Count distinct active classes linked to this parent's children. */
$sqlActive = "
    SELECT COUNT(DISTINCT e.class_id) AS total_active
    FROM student s
    INNER JOIN enrollment e ON e.student_id = s.student_id
    INNER JOIN classes c ON c.class_id = e.class_id
    WHERE s.parent_id = ?
      AND e.status = 'Active'
      AND c.status = 'Active'
";
$stmt = $conn->prepare($sqlActive);
if ($stmt) {
    $stmt->bind_param("i", $parentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $activeClasses = (int)($row["total_active"] ?? 0);
    $stmt->close();
}

/* Monthly attendance summary. Parents can view only; attendance is admin-managed. */
$sqlAttendance = "
    SELECT
        COUNT(*) AS total_records,
        SUM(CASE WHEN a.attendance_status IN ('Present', 'Late') THEN 1 ELSE 0 END) AS attended_records
    FROM attendance a
    INNER JOIN class_session cs ON cs.session_id = a.session_id
    INNER JOIN student s ON s.student_id = a.student_id
    WHERE s.parent_id = ?
      AND cs.session_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
      AND cs.session_date < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
";
$stmt = $conn->prepare($sqlAttendance);
if ($stmt) {
    $stmt->bind_param("i", $parentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $attendanceTotal = (int)($row["total_records"] ?? 0);
    $attendanceAttended = (int)($row["attended_records"] ?? 0);
    if ($attendanceTotal > 0) {
        $attendanceRate = (int) round(($attendanceAttended / $attendanceTotal) * 100);
    }
    $stmt->close();
}

/* Per-child monthly attendance percentages for the two student cards. */
$sqlAttendanceByStudent = "
    SELECT
        s.student_id,
        COUNT(*) AS total_records,
        SUM(CASE WHEN a.attendance_status IN ('Present', 'Late') THEN 1 ELSE 0 END) AS attended_records
    FROM attendance a
    INNER JOIN class_session cs ON cs.session_id = a.session_id
    INNER JOIN student s ON s.student_id = a.student_id
    WHERE s.parent_id = ?
      AND cs.session_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
      AND cs.session_date < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
    GROUP BY s.student_id
";
$stmt = $conn->prepare($sqlAttendanceByStudent);
if ($stmt) {
    $stmt->bind_param("i", $parentId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $total = (int)($row["total_records"] ?? 0);
        $attended = (int)($row["attended_records"] ?? 0);
        $attendanceByStudent[(int)$row["student_id"]] = $total > 0
            ? (int)round(($attended / $total) * 100)
            : null;
    }
    $stmt->close();
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard | JAZRO Parent Portal</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900;1000&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/global.css">
  <style>
/* JAZRO PREMIUM PARENT DASHBOARD
   Page-specific styles. Keeps the shared sidebar shell and overrides dashboard visuals. */
:root{--navy:#081b78;--ink:#111b69;--muted:#66739c;--cyan:#00c8f2;--blue:#1761ed;--purple:#9b35ed;--green:#14c875;--surface:#fff;--line:#e2e9fb}
body{font-family:'Nunito',sans-serif;background:radial-gradient(ellipse at 70% 0%,#e4f2ff 0,transparent 40%),linear-gradient(135deg,#f5f8ff,#eef3ff);color:var(--ink)}
.app-layout{min-height:100vh}
.sidebar{background:linear-gradient(165deg,#07146f 0%,#10108f 60%,#061b70 100%);box-shadow:8px 0 30px #142d7720}
.sidebar-brand{padding:22px 18px 17px;display:flex;justify-content:center}
.sidebar-logo{width:100%;max-width:218px;height:auto;object-fit:contain;background:#fff;border-radius:17px;padding:8px 10px;box-shadow:0 8px 24px #0002}
.sidebar-divider{background:#ffffff26!important}
.nav-section-label{color:#a8c5ff!important;letter-spacing:1.8px}
.sidebar .nav-item{border-radius:16px;margin:5px 10px;width:calc(100% - 20px);transition:.22s ease}
.sidebar .nav-item.active{background:linear-gradient(100deg,#00c9f4,#1763f4 70%,#713dff);box-shadow:0 0 0 1px #8af2ff,0 8px 22px #00aaf966;color:#fff}
.sidebar .nav-item:not(.active):hover{background:#ffffff18}
.sidebar-footer{color:#a9c5ff}
.app-main{min-width:0}
.top-header{background:#ffffffc9!important;border-bottom:1px solid #dfe8ff!important;backdrop-filter:blur(16px)}
.header-page-title h1{color:#111b69}
.header-page-title span{color:#6b79a4}
.notification-btn,.header-profile{border:1px solid #e2e9fb!important;background:#fff!important;box-shadow:0 5px 16px #203b7b12}
.notification-btn{position:relative}
.notification-btn svg,.mobile-menu-btn svg,.logout-item svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.notification-dot{position:absolute;width:8px;height:8px;border-radius:50%;background:#ff4d75;right:8px;top:7px;box-shadow:0 0 0 3px #fff}
.profile-avatar{background:linear-gradient(135deg,#182c9b,#00bfe8)!important;color:#fff!important}
.profile-info strong{color:#101b69}
.dashboard-content{width:100%;max-width:1600px;margin:0 auto;padding:20px clamp(18px,2.2vw,36px) 24px;display:flex;flex-direction:column;gap:20px;flex:1}
.welcome-banner{min-height:155px;position:relative;overflow:hidden;isolation:isolate;border:1px solid #d5e7ff;border-radius:28px;padding:27px 34px;background:linear-gradient(105deg,#c9f1ff 0%,#e3e9ff 53%,#d6d8ff 100%);box-shadow:0 12px 28px #536fb51c}
.welcome-banner:before{content:"";position:absolute;z-index:-1;width:650px;height:260px;right:20%;top:-155px;border-radius:50%;background:#fff8;filter:blur(2px)}
.banner-copy{position:relative;z-index:2;max-width:67%}
.banner-eyebrow{display:inline-flex;align-items:center;gap:8px;color:#1766c9;font-size:11px;font-weight:1000;letter-spacing:2px}
.banner-eyebrow i{width:8px;height:8px;border-radius:50%;background:#00c5e9;box-shadow:0 0 0 5px #00c5e922}
.banner-copy h2{font-size:clamp(27px,3vw,42px);line-height:1.08;letter-spacing:-1.3px;color:#101a79;font-weight:1000;margin:10px 0 8px}
.banner-copy .wave{display:inline-block;filter:drop-shadow(0 3px 2px #28417c20)}
.banner-copy p{font-size:14px;font-weight:800;color:#273a78;margin:0;max-width:620px}
.banner-robot{position:absolute;z-index:1;right:5%;bottom:-28px;width:min(31%,330px);height:190px;object-fit:contain;object-position:center bottom;filter:drop-shadow(0 14px 12px #233d8126)}
.banner-glow{position:absolute;z-index:0;right:0;bottom:-80px;width:55%;height:150px;background:linear-gradient(90deg,#00c8f233,#8b5cf633);filter:blur(28px);border-radius:50%}
.banner-swoosh{display:block;width:155px;height:12px;margin:9px 0 0 10px;border-top:5px solid #ffc928;border-radius:50%;transform:rotate(-5deg)}
.stats-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.stat-card{position:relative;min-height:116px;display:flex;align-items:center;gap:18px;padding:18px 22px;border-radius:24px;overflow:hidden;border:1px solid #fff;box-shadow:0 9px 20px #344e8d20,inset 0 1px 0 #ffffffc9}
.stat-children{background:linear-gradient(125deg,#e6fbff,#b9eaff 65%,#7cddff)}
.stat-classes{background:linear-gradient(125deg,#f4eaff,#d8baff 65%,#b27bff)}
.stat-attendance{background:linear-gradient(125deg,#e5fff0,#a5f5c7 65%,#57e6a1)}
.stat-art{width:72px;height:72px;flex:0 0 72px;border-radius:20px;display:grid;place-items:center;background:#ffffffa8;box-shadow:0 5px 13px #263d7620}
.stat-art svg,.feature-icon svg,.panel-heading-icon svg,.recent-calendar svg{width:49px;height:49px;fill:none;stroke:currentColor;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
.stat-children .stat-art{color:#058de0}.stat-classes .stat-art{color:#8735df}.stat-attendance .stat-art{color:#0ba95e}
.stat-copy{position:relative;z-index:1;display:flex;flex-direction:column;gap:0}
.stat-copy>span{font-size:15px;font-weight:1000;color:#18236f}
.stat-copy>strong{font-size:35px;line-height:1.02;font-weight:1000;color:#0c1768;letter-spacing:-1px}
.stat-copy>small{font-size:12px;font-weight:800;color:#334477}
.stat-copy .inline-month{font-size:10px;color:#41558a}
.stat-orb{position:absolute;width:130px;height:130px;right:-48px;bottom:-78px;border-radius:50%;background:#ffffff35}
.feature-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.feature-card{position:relative;min-height:126px;display:flex;align-items:center;gap:18px;padding:19px 24px;border-radius:26px;text-decoration:none;overflow:hidden;color:#fff;box-shadow:0 10px 22px #334a9a35,inset 0 1px 0 #ffffffa8;transition:transform .2s,box-shadow .2s}
.feature-card:hover{transform:translateY(-3px);box-shadow:0 16px 27px #334a9a42}
.feature-mychildren{background:linear-gradient(112deg,#08d1ef 0%,#0876f4 48%,#183fe0 100%);border:1px solid #8ff4ff}
.feature-blooket{background:linear-gradient(112deg,#dc39f4 0%,#a51bea 48%,#4f22d9 100%);border:1px solid #f0b3ff}
.feature-icon{width:78px;height:78px;flex:0 0 78px;border-radius:22px;display:grid;place-items:center;background:#ffffff27;box-shadow:inset 0 1px 0 #ffffff6b}
.feature-icon svg{width:57px;height:57px;stroke:#fff}
.feature-copy{position:relative;z-index:2;display:flex;flex-direction:column;gap:3px;max-width:56%}
.feature-copy strong{font-size:clamp(22px,2.1vw,31px);line-height:1.05;font-weight:1000;letter-spacing:-.6px}
.feature-copy small{font-size:13px;line-height:1.35;font-weight:800;color:#fff}
.feature-arrow{position:absolute;right:18px;top:50%;transform:translateY(-50%);z-index:3;width:43px;height:43px;border-radius:50%;display:grid;place-items:center;background:#fff;color:#1558df;font-size:24px;font-weight:1000;box-shadow:0 5px 12px #081a7a44}
.feature-robot{position:absolute;z-index:1;object-fit:contain;pointer-events:none;filter:drop-shadow(0 8px 9px #10206c50)}
.feature-robot-child{height:142px;width:150px;right:48px;bottom:-21px}
.feature-robot-game{height:145px;width:165px;right:44px;bottom:-19px}
.blooket-mark{width:65px;height:65px;flex:0 0 65px;display:grid;place-items:center;border-radius:17px;background:linear-gradient(145deg,#00d7e7,#008bc9);border:2px solid #a9fbff;color:#fff;font-size:47px;font-weight:1000;text-shadow:0 3px 2px #0068a8;box-shadow:0 6px 15px #31108055}
.new-pill{position:absolute;right:22px;top:12px;padding:4px 11px;border-radius:20px;background:#ffe35b;color:#5a239d;font-size:9px;font-weight:1000;letter-spacing:1px}
.lower-grid{display:grid;grid-template-columns:1fr 1.08fr;gap:20px}
.panel{background:linear-gradient(145deg,#fff,#f8faff);border:1px solid #e1e9fb;border-radius:25px;padding:20px;box-shadow:0 9px 22px #30498418;min-width:0}
.panel-heading{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.panel-heading-icon{width:45px;height:45px;flex:0 0 45px;border-radius:15px;display:grid;place-items:center}
.panel-heading-icon svg{width:32px;height:32px}
.panel-heading-icon.blue{background:#e0f5ff;color:#087cde}.panel-heading-icon.green{background:#ddffeb;color:#0baa60}
.panel-heading>div:nth-child(2){min-width:0}
.panel-heading h3{font-size:20px;line-height:1.1;font-weight:1000;margin:0;color:#111c70}
.panel-heading p{font-size:11px;font-weight:700;color:#6b789f;margin:4px 0 0}
.text-link{margin-left:auto;white-space:nowrap;text-decoration:none;color:#1459ca;font-size:12px;font-weight:1000}
.text-link span{font-size:18px;margin-left:4px}
.children-list{display:flex;flex-direction:column;gap:10px}
.child-row{display:flex;align-items:center;gap:13px;padding:11px 12px;border-radius:19px;background:linear-gradient(110deg,#f1f7ff,#fff);border:1px solid #e4ebfa;box-shadow:0 4px 10px #2e4c8910;min-width:0}
.child-avatar{width:78px;height:78px;flex:0 0 78px;object-fit:cover;border-radius:17px;background:#d9efff}
.child-details{min-width:0;display:flex;flex:1;flex-direction:column;gap:5px}
.child-details strong{font-size:15px;font-weight:1000;color:#111c70;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.child-details>span{font-size:11px;font-weight:800;color:#42537f;display:flex;align-items:center;gap:7px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.mini-icon{width:14px;height:14px;display:inline-block;flex:0 0 14px;position:relative}
.mini-icon.layers:before{content:"";position:absolute;inset:2px 1px 4px;border:2px solid #1875d8;transform:rotate(30deg) skew(-5deg);border-radius:2px}
.mini-icon.screen:before{content:"";position:absolute;inset:1px 0 4px;border:2px solid #1875d8;border-radius:2px}
.mini-icon.screen:after{content:"";position:absolute;width:8px;height:2px;background:#1875d8;bottom:0;left:3px}
.profile-button{flex:0 0 auto;text-decoration:none;border:1px solid #b8cef4;border-radius:22px;padding:10px 13px;background:#fff;color:#1557c6;font-size:10px;font-weight:1000;box-shadow:0 4px 9px #294b8d16}
.profile-button span{font-size:17px;margin-left:4px}
.empty-children{min-height:170px;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:5px;color:#66749b;font-size:12px}
.empty-children img{width:100px;height:90px;object-fit:contain}
.empty-children strong{color:#18246f;font-size:14px}
.attendance-content{display:flex;align-items:center;gap:20px}
.attendance-ring{--attendance:0%;width:145px;height:145px;flex:0 0 145px;border-radius:50%;display:grid;place-items:center;background:conic-gradient(#13ca73 var(--attendance),#e6edf8 0);position:relative}
.attendance-ring:before{content:"";position:absolute;inset:12px;border-radius:50%;background:#fff;box-shadow:inset 0 2px 8px #24477b12}
.attendance-ring>div{position:relative;z-index:1;display:flex;flex-direction:column;align-items:center;text-align:center}
.attendance-ring strong{font-size:29px;font-weight:1000;line-height:1;color:#111b70}
.attendance-ring span{font-size:10px;line-height:1.2;font-weight:900;color:#5c6b91;margin-top:4px}
.attendance-students{flex:1;min-width:0;display:flex;flex-direction:column;gap:10px}
.attendance-student{display:flex;align-items:center;gap:9px;min-width:0;padding:9px;border-radius:15px;background:#f4f8ff;border:1px solid #e5edfa}
.attendance-student img{width:48px;height:48px;object-fit:cover;border-radius:13px;background:#d9efff}
.attendance-student-info{display:flex;flex:1;min-width:0;flex-direction:column;gap:4px}
.attendance-student-info strong{font-size:11px;color:#17216d;font-weight:1000;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.attendance-student-info span{font-size:10px;color:#627198;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.attendance-status{font-size:12px;font-weight:1000;color:#0b9d58}
.attendance-empty{font-size:12px;color:#66749b;line-height:1.5}
.attendance-footnote{font-size:10px;color:#7b87a7;font-weight:700;margin-top:12px}
.month-chip{margin-left:auto;white-space:nowrap;background:#f3f6ff;border:1px solid #dfe7fa;border-radius:20px;padding:8px 12px;font-size:11px;font-weight:1000;color:#17246d}
.recent-panel{display:flex;align-items:center;gap:18px;background:linear-gradient(105deg,#fff,#f2f8ff);border:1px solid #dfe8fb;border-radius:23px;padding:14px 18px;box-shadow:0 8px 20px #30498415;min-width:0}
.recent-title{display:flex;align-items:center;gap:10px;flex:0 0 175px}
.recent-calendar{width:48px;height:48px;display:grid;place-items:center;border-radius:14px;background:#dff5ff;color:#0796db}
.recent-calendar svg{width:35px;height:35px}
.recent-title strong{font-size:16px;line-height:1.05;font-weight:1000;color:#101c70}
.recent-items{display:flex;align-items:center;gap:12px;flex:1;min-width:0}
.recent-item{display:flex;align-items:center;gap:9px;min-width:0;flex:1}
.recent-item img{width:48px;height:48px;object-fit:cover;border-radius:13px;background:#d9efff}
.recent-info{display:flex;flex-direction:column;gap:4px;min-width:0;flex:1}
.recent-info strong{font-size:11px;color:#14206c;font-weight:1000;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.recent-info small{font-size:9px;color:#6a7798;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.attendance-badge{font-size:9px;font-weight:1000;padding:5px 8px;border-radius:15px;background:#ddf9e8;color:#099b56;white-space:nowrap}
.attendance-badge.absent{background:#ffe5e9;color:#d83d5b}.attendance-badge.late{background:#fff1d5;color:#b87509}.attendance-badge.excused{background:#e8edff;color:#4c5fc3}
.attendance-link{white-space:nowrap;text-decoration:none;border:1px solid #b9d0f7;border-radius:22px;padding:11px 14px;color:#1558c9;background:#fff;font-size:10px;font-weight:1000;box-shadow:0 4px 9px #294b8d16}
.attendance-link span{font-size:16px;margin-left:4px}
.recent-empty{font-size:12px;color:#7380a0}
.app-footer{padding:10px 26px!important;color:#8792b0!important;font-size:11px!important}
.notification-panel{z-index:30}
[hidden]{display:none!important}
@media(max-width:1200px){.dashboard-content{gap:16px}.feature-robot-child{right:35px}.feature-robot-game{right:32px}.lower-grid{grid-template-columns:1fr 1fr}.child-avatar{width:65px;height:65px;flex-basis:65px}.profile-button{padding:8px 10px}.attendance-ring{width:125px;height:125px;flex-basis:125px}}
@media(max-width:900px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.stat-attendance{grid-column:1/-1}.lower-grid{grid-template-columns:1fr}.recent-panel{flex-wrap:wrap}.recent-title{flex-basis:100%}.recent-items{flex-basis:100%}.attendance-link{margin-left:auto}}
@media(max-width:620px){.dashboard-content{padding:14px;gap:14px}.welcome-banner{min-height:190px;padding:20px}.banner-copy{max-width:100%;padding-right:90px}.banner-copy h2{font-size:27px}.banner-copy p{font-size:12px;max-width:300px}.banner-robot{width:145px;height:125px;right:-5px;bottom:-5px;opacity:.95}.stats-grid{grid-template-columns:1fr;gap:11px}.stat-card{min-height:96px;padding:13px 16px}.stat-art{width:60px;height:60px;flex-basis:60px}.stat-copy>strong{font-size:30px}.feature-grid{grid-template-columns:1fr;gap:12px}.feature-card{min-height:116px;padding:16px}.feature-copy{max-width:58%}.feature-copy strong{font-size:23px}.feature-copy small{font-size:11px}.feature-robot-child{height:120px;width:120px;right:34px}.feature-robot-game{height:120px;width:125px;right:30px}.feature-arrow{width:35px;height:35px;right:10px}.panel{padding:15px}.panel-heading h3{font-size:17px}.panel-heading p{font-size:10px}.child-row{gap:9px;padding:9px}.child-avatar{width:58px;height:58px;flex-basis:58px}.child-details strong{font-size:12px}.child-details>span{font-size:9px}.profile-button{font-size:9px;padding:8px}.attendance-content{gap:12px}.attendance-ring{width:105px;height:105px;flex-basis:105px}.attendance-ring strong{font-size:23px}.attendance-student{padding:7px;gap:6px}.attendance-student img{width:38px;height:38px}.attendance-student-info strong{font-size:10px}.attendance-student-info span{font-size:9px}.attendance-status{font-size:10px}.recent-panel{gap:12px;padding:13px}.recent-items{flex-direction:column;align-items:stretch}.recent-item{width:100%}.attendance-link{width:100%;text-align:center}.month-chip{font-size:9px;padding:6px 8px}}


/* =========================================================
   DASHBOARD LOWER SECTION — PREMIUM BLUE / EMERALD FINISH
   CSS-only icon styling for now (no external 3D image assets).
   ========================================================= */

.lower-grid {
    gap: 22px;
    align-items: stretch;
}

/* My Children: richer ice-blue to royal-blue panel surface */
.lower-grid > .panel:first-child {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    background:
        radial-gradient(circle at 100% 0%, rgba(82,126,219,.20), transparent 38%),
        linear-gradient(135deg, #e5f1ff 0%, #c9ddff 48%, #a9c9ff 100%);
    border: 1px solid rgba(82,126,219,.30);
    box-shadow:
        0 14px 30px rgba(36,63,145,.15),
        inset 0 1px 0 rgba(255,255,255,.95);
}

.lower-grid > .panel:first-child::before {
    content: "";
    position: absolute;
    z-index: -1;
    width: 230px;
    height: 230px;
    right: -105px;
    top: -125px;
    border-radius: 50%;
    background: rgba(255,255,255,.42);
    filter: blur(2px);
}

.lower-grid > .panel:first-child::after {
    content: "";
    position: absolute;
    z-index: -1;
    width: 180px;
    height: 180px;
    left: -110px;
    bottom: -125px;
    border-radius: 50%;
    background: rgba(82,126,219,.15);
    filter: blur(3px);
}

/* Attendance: fresh emerald gradient, visually distinct from children */
.lower-grid > .panel:nth-child(2) {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    background:
        radial-gradient(circle at 100% 0%, rgba(20,200,117,.18), transparent 38%),
        linear-gradient(135deg, #e5fff2 0%, #c8f5df 52%, #a5ebcb 100%);
    border: 1px solid rgba(28,178,115,.27);
    box-shadow:
        0 14px 30px rgba(15,135,91,.13),
        inset 0 1px 0 rgba(255,255,255,.96);
}

.lower-grid > .panel:nth-child(2)::before {
    content: "";
    position: absolute;
    z-index: -1;
    width: 220px;
    height: 220px;
    right: -105px;
    top: -130px;
    border-radius: 50%;
    background: rgba(255,255,255,.48);
}

/* Section headings stay crisp and high-contrast */
.panel-heading h3 {
    color: #10266f;
    text-shadow: 0 1px 0 rgba(255,255,255,.65);
}

.panel-heading p {
    color: #536b98;
}

/* CSS-drawn icon tiles: glossy, dimensional, no image files needed */
.panel-heading-icon {
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(255,255,255,.85);
    box-shadow:
        0 7px 15px rgba(29,75,145,.15),
        inset 0 1px 0 rgba(255,255,255,.95);
}

.panel-heading-icon::before {
    content: "";
    position: absolute;
    width: 75%;
    height: 38%;
    top: 5%;
    left: 12%;
    border-radius: 50%;
    background: rgba(255,255,255,.48);
    filter: blur(5px);
    pointer-events: none;
}

.panel-heading-icon.blue {
    color: #fff;
    background: linear-gradient(145deg, #55d9ff 0%, #2189f2 52%, #3158d9 100%);
    box-shadow: 0 8px 17px rgba(34,111,220,.28), inset 0 1px 0 #ffffffb8;
}

.panel-heading-icon.green {
    color: #fff;
    background: linear-gradient(145deg, #76f0b5 0%, #21c985 55%, #079b70 100%);
    box-shadow: 0 8px 17px rgba(12,166,105,.24), inset 0 1px 0 #ffffffbd;
}

.panel-heading-icon svg {
    position: relative;
    z-index: 1;
    width: 29px;
    height: 29px;
    stroke: currentColor;
    stroke-width: 2.15;
    filter: drop-shadow(0 2px 1px rgba(0,55,120,.20));
}

/* Child cards: clean white glass panels against the blue parent panel */
.child-row {
    background: linear-gradient(115deg, rgba(255,255,255,.96), rgba(246,250,255,.91));
    border: 1px solid rgba(255,255,255,.98);
    box-shadow:
        0 7px 17px rgba(36,63,145,.10),
        inset 0 1px 0 rgba(255,255,255,.98);
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
}

.child-row:hover {
    transform: translateY(-2px);
    border-color: rgba(82,126,219,.38);
    box-shadow: 0 11px 22px rgba(36,63,145,.15);
}

.child-avatar,
.attendance-student img,
.recent-item img {
    border: 2px solid rgba(255,255,255,.95);
    box-shadow: 0 4px 10px rgba(29,69,135,.13);
}

.profile-button,
.attendance-link {
    border: 1px solid rgba(55,111,205,.34);
    background: linear-gradient(180deg, #ffffff 0%, #edf5ff 100%);
    color: #164da9;
    box-shadow: 0 5px 11px rgba(33,79,155,.13), inset 0 1px 0 #fff;
    transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
}

.profile-button:hover,
.attendance-link:hover {
    transform: translateY(-2px);
    background: linear-gradient(180deg, #ffffff 0%, #dcecff 100%);
    box-shadow: 0 8px 16px rgba(33,79,155,.19);
}

/* Attendance inner rows remain white for readability */
.attendance-student {
    background: linear-gradient(115deg, rgba(255,255,255,.97), rgba(244,255,249,.92));
    border: 1px solid rgba(255,255,255,.98);
    box-shadow: 0 5px 13px rgba(18,125,83,.09);
    transition: transform .2s ease, box-shadow .2s ease;
}

.attendance-student:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 17px rgba(18,125,83,.14);
}

/* Attendance ring: bright green progress with a subtle dimensional edge */
.attendance-ring {
    background: conic-gradient(
        #10c979 var(--attendance),
        #dcefe7 0
    );
    box-shadow:
        0 8px 18px rgba(16,164,105,.15),
        inset 0 0 0 1px rgba(255,255,255,.75);
}

.attendance-ring:before {
    background: linear-gradient(145deg, #ffffff 0%, #f5fff9 100%);
    box-shadow:
        inset 0 2px 8px rgba(24,92,70,.08),
        0 1px 0 rgba(255,255,255,.95);
}

.attendance-ring strong {
    color: #087a50;
}

.attendance-ring span {
    color: #547c6b;
}

.attendance-footnote {
    color: #477761;
}

/* Month selector gets a soft emerald glass treatment */
.month-chip {
    background: linear-gradient(180deg, #ffffff 0%, #e9fff3 100%);
    border: 1px solid rgba(30,170,111,.22);
    color: #08784e;
    box-shadow: 0 4px 10px rgba(17,132,87,.08);
}

/* Recent attendance: full-width ice-blue gradient strip */
.recent-panel {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    background:
        radial-gradient(circle at 0% 100%, rgba(82,126,219,.16), transparent 36%),
        linear-gradient(105deg, #e1efff 0%, #c6dcff 52%, #e8f2ff 100%);
    border: 1px solid rgba(82,126,219,.30);
    box-shadow:
        0 12px 25px rgba(36,63,145,.14),
        inset 0 1px 0 rgba(255,255,255,.95);
}

.recent-panel::after {
    content: "";
    position: absolute;
    z-index: -1;
    width: 210px;
    height: 210px;
    right: -105px;
    top: -140px;
    border-radius: 50%;
    background: rgba(255,255,255,.48);
}

.recent-calendar {
    color: #fff;
    background: linear-gradient(145deg, #56d9ff 0%, #2189f2 55%, #3158d9 100%);
    border: 1px solid rgba(255,255,255,.85);
    box-shadow: 0 7px 15px rgba(34,111,220,.23), inset 0 1px 0 #ffffffb8;
}

.recent-calendar svg {
    filter: drop-shadow(0 2px 1px rgba(0,55,120,.18));
}

.recent-title strong {
    color: #10266f;
    text-shadow: 0 1px 0 rgba(255,255,255,.65);
}

.recent-item {
    position: relative;
    z-index: 1;
    padding: 7px 9px;
    border-radius: 16px;
    background: rgba(255,255,255,.66);
    border: 1px solid rgba(255,255,255,.85);
    box-shadow: 0 4px 11px rgba(36,63,145,.07);
}

.recent-info strong {
    color: #10266f;
}

.recent-info small {
    color: #526991;
}

.attendance-badge {
    box-shadow: inset 0 1px 0 rgba(255,255,255,.75);
}

.attendance-link {
    position: relative;
    z-index: 1;
}

.text-link {
    color: #164da9;
}

.text-link:hover {
    color: #07358c;
}

/* Respect reduced-motion preferences */
@media (prefers-reduced-motion: reduce) {
    .child-row,
    .attendance-student,
    .profile-button,
    .attendance-link {
        transition: none;
    }
    .child-row:hover,
    .attendance-student:hover,
    .profile-button:hover,
    .attendance-link:hover {
        transform: none;
    }
}

/* Small-screen contrast and spacing */
@media (max-width: 620px) {
    .lower-grid > .panel:first-child,
    .lower-grid > .panel:nth-child(2) {
        border-radius: 21px;
    }
    .recent-panel {
        background: linear-gradient(145deg, #e1efff 0%, #c6dcff 100%);
    }
}


/* ==========================================================
   JAZRO DASHBOARD — ROYAL BLUE / WHITE / GREY / LIME IDENTITY
   Premium gloss, soft shine and dimensional depth.
   ========================================================== */
:root {
  --jazro-navy:#101d70;
  --jazro-royal:#173da8;
  --jazro-blue:#2869d5;
  --jazro-sky:#75bdf2;
  --jazro-ice:#eaf4ff;
  --jazro-grey:#eef2f7;
  --jazro-lime:#a9df55;
  --jazro-green:#20b978;
}

body {
  background:
    radial-gradient(ellipse at 76% 4%, rgba(116,181,245,.24), transparent 34%),
    radial-gradient(ellipse at 18% 90%, rgba(188,211,240,.30), transparent 38%),
    linear-gradient(135deg,#f3f6fb 0%,#e9f1fb 52%,#f8faff 100%);
}

/* Sidebar: deep JAZRO royal-blue with a subtle illuminated edge */
.sidebar {
  background:linear-gradient(165deg,#101b70 0%,#142c91 48%,#09205f 100%) !important;
  box-shadow:8px 0 32px rgba(13,35,103,.20), inset -1px 0 0 rgba(255,255,255,.12) !important;
}
.sidebar-brand { padding-top:24px; }
.sidebar-logo {
  box-shadow:0 10px 26px rgba(0,0,0,.20),0 0 0 1px rgba(255,255,255,.18),inset 0 1px 0 #fff !important;
}
.sidebar .nav-item {
  min-height:50px;
  color:#edf5ff !important;
  border:1px solid transparent;
  gap:13px;
}
.sidebar .nav-item.active {
  background:linear-gradient(105deg,#2f86e9 0%,#245ac4 54%,#183c9d 100%) !important;
  border-color:rgba(180,224,255,.70) !important;
  box-shadow:0 0 0 1px rgba(115,194,255,.22),0 8px 22px rgba(0,8,65,.32),inset 0 1px 0 rgba(255,255,255,.38) !important;
}
.sidebar .nav-item:not(.active):hover {
  background:linear-gradient(100deg,rgba(116,181,245,.20),rgba(255,255,255,.07)) !important;
  border-color:rgba(180,213,255,.18);
}
.sidebar .nav-icon {
  width:28px;height:28px;flex:0 0 28px;
  display:grid;place-items:center;
  border-radius:9px;
  color:#dceeff;
}
.sidebar .nav-icon svg {
  width:23px;height:23px;display:block;
  fill:none;stroke:currentColor;stroke-width:1.9;
  stroke-linecap:round;stroke-linejoin:round;
  filter:drop-shadow(0 1px 2px rgba(0,0,0,.18));
}
.sidebar .nav-item.active .nav-icon {
  color:#fff;
  background:rgba(255,255,255,.15);
  box-shadow:inset 0 1px 0 rgba(255,255,255,.25);
}
.sidebar .nav-section-label { color:#b9d4ff !important; }
.sidebar-footer { color:#c4d8ff !important; }

/* Header glass surface */
.top-header {
  background:rgba(255,255,255,.86) !important;
  border-bottom:1px solid rgba(179,199,229,.55) !important;
  box-shadow:0 5px 20px rgba(24,55,112,.05);
  backdrop-filter:blur(18px);
}
.header-page-title h1 { color:#10216f !important; }
.notification-btn,.header-profile {
  border-color:#d8e4f3 !important;
  box-shadow:0 6px 16px rgba(22,54,112,.10),inset 0 1px 0 #fff !important;
}

/* Welcome hero: bright blue-white, no purple */
.welcome-banner {
  background:
    radial-gradient(ellipse at 82% 0%,rgba(255,255,255,.82),transparent 36%),
    linear-gradient(112deg,#d8edff 0%,#edf5ff 48%,#c9e3ff 100%) !important;
  border:1px solid rgba(111,166,226,.42) !important;
  box-shadow:0 13px 28px rgba(39,82,151,.13),inset 0 1px 0 rgba(255,255,255,.98) !important;
}
.welcome-banner:after {
  content:"";position:absolute;z-index:0;pointer-events:none;
  left:0;right:0;top:0;height:42%;
  background:linear-gradient(180deg,rgba(255,255,255,.48),transparent);
}
.banner-copy h2 { color:#10216f !important;text-shadow:0 2px 0 rgba(255,255,255,.55); }
.banner-eyebrow { color:#1b62b9 !important; }
.banner-eyebrow i { background:#8fd34c !important;box-shadow:0 0 0 5px rgba(169,223,85,.22) !important; }
.banner-swoosh { border-color:#9bd64e !important; }
.banner-glow { background:linear-gradient(90deg,rgba(43,131,220,.20),rgba(151,205,255,.40)) !important; }
.banner-robot { filter:drop-shadow(0 15px 14px rgba(24,61,121,.24)) !important; }

/* Overview statistic cards */
.stat-children {
  background:linear-gradient(130deg,#f7fcff 0%,#d9efff 58%,#b6dcff 100%) !important;
  border-color:#c5e5fb !important;
}
.stat-classes {
  background:linear-gradient(130deg,#f8fbff 0%,#e1ebfb 52%,#c3d8f5 100%) !important;
  border-color:#d2e0f3 !important;
}
.stat-attendance {
  background:linear-gradient(130deg,#f6fff9 0%,#dff8e9 56%,#c7edaa 100%) !important;
  border-color:#c8edcf !important;
}
.stat-card {
  box-shadow:0 10px 23px rgba(29,63,125,.13),inset 0 1px 0 rgba(255,255,255,.98) !important;
}
.stat-card:after {
  content:"";position:absolute;pointer-events:none;
  left:5%;right:5%;top:1px;height:34%;border-radius:inherit;
  background:linear-gradient(180deg,rgba(255,255,255,.48),transparent);
}
.stat-art {
  background:linear-gradient(145deg,rgba(255,255,255,.96),rgba(231,243,255,.78)) !important;
  border:1px solid rgba(255,255,255,.98);
  box-shadow:0 7px 15px rgba(27,66,127,.12),inset 0 1px 0 #fff !important;
}
.stat-children .stat-art { color:#1686d7 !important; }
.stat-classes .stat-art { color:#3568bd !important; }
.stat-attendance .stat-art { color:#18a66b !important; }
.stat-copy>span,.stat-copy>strong { color:#10216f !important; }
.stat-copy>small { color:#526789 !important; }
.stat-orb { background:rgba(255,255,255,.40) !important; }

/* Feature cards: My Children and Blooket share JAZRO blue family */
.feature-card {
  border:1px solid rgba(255,255,255,.78) !important;
  box-shadow:0 12px 24px rgba(20,55,130,.20),inset 0 1px 0 rgba(255,255,255,.56) !important;
}
.feature-mychildren {
  background:linear-gradient(112deg,#168edc 0%,#1769d0 48%,#173b9e 100%) !important;
  border-color:#a9dcff !important;
}
.feature-blooket {
  background:linear-gradient(112deg,#45b5e9 0%,#236fce 48%,#173b9e 100%) !important;
  border-color:#b9e4ff !important;
}
.feature-card:before {
  content:"";position:absolute;z-index:0;pointer-events:none;
  left:-8%;top:-58%;width:116%;height:82%;
  background:linear-gradient(180deg,rgba(255,255,255,.34),rgba(255,255,255,0));
  transform:rotate(-5deg);border-radius:50%;
}
.feature-icon,.blooket-mark {
  border:1px solid rgba(255,255,255,.55) !important;
  box-shadow:0 8px 17px rgba(0,22,91,.24),inset 0 1px 0 rgba(255,255,255,.65) !important;
}
.blooket-mark {
  background:linear-gradient(145deg,#7edbff 0%,#1599df 54%,#1262bb 100%) !important;
  color:#fff !important;
}
.new-pill {
  background:linear-gradient(180deg,#d7f6a4,#a9df55) !important;
  color:#244c1d !important;
  box-shadow:0 3px 9px rgba(8,38,84,.18),inset 0 1px 0 rgba(255,255,255,.75);
}
.feature-arrow {
  box-shadow:0 6px 13px rgba(0,20,84,.25),inset 0 1px 0 #fff !important;
}

/* Main lower cards: cool grey-blue glass and soft emerald */
.lower-grid > .panel:first-child {
  background:
    radial-gradient(circle at 100% 0%,rgba(95,160,230,.20),transparent 40%),
    linear-gradient(140deg,#f8fbff 0%,#e2efff 58%,#d2e5fb 100%) !important;
  border-color:#cbdcf0 !important;
  box-shadow:0 13px 27px rgba(27,63,124,.13),inset 0 1px 0 #fff !important;
}
.lower-grid > .panel:nth-child(2) {
  background:
    radial-gradient(circle at 100% 0%,rgba(119,207,150,.18),transparent 40%),
    linear-gradient(140deg,#fbfffd 0%,#e7f7ed 58%,#d5efdf 100%) !important;
  border-color:#cce6d4 !important;
  box-shadow:0 13px 27px rgba(26,104,75,.11),inset 0 1px 0 #fff !important;
}
.panel-heading-icon.blue {
  color:#fff !important;
  background:linear-gradient(145deg,#72c8f5,#2478d5 58%,#17449e) !important;
}
.panel-heading-icon.green {
  color:#fff !important;
  background:linear-gradient(145deg,#a9e66a,#36bd83 58%,#138b65) !important;
}
.panel-heading-icon { box-shadow:0 7px 16px rgba(29,75,145,.20),inset 0 1px 0 rgba(255,255,255,.75) !important; }
.child-row,.attendance-student {
  background:linear-gradient(115deg,rgba(255,255,255,.98),rgba(246,250,255,.94)) !important;
  border-color:rgba(255,255,255,.98) !important;
  box-shadow:0 7px 16px rgba(28,65,125,.10),inset 0 1px 0 #fff !important;
}
.child-row:hover,.attendance-student:hover { box-shadow:0 11px 21px rgba(28,65,125,.16) !important; }
.profile-button,.attendance-link {
  background:linear-gradient(180deg,#fff,#eaf3ff) !important;
  border-color:#b8d0ef !important;color:#174d9e !important;
  box-shadow:0 5px 12px rgba(28,65,125,.13),inset 0 1px 0 #fff !important;
}
.attendance-ring {
  background:conic-gradient(#a9df55 0%,#26bd78 var(--attendance),#e3eee8 0) !important;
  box-shadow:0 8px 17px rgba(28,145,91,.14),inset 0 0 0 1px rgba(255,255,255,.8) !important;
}
.attendance-ring strong { color:#14784f !important; }
.attendance-ring span,.attendance-footnote { color:#587968 !important; }
.month-chip {
  background:linear-gradient(180deg,#fff,#eff9f1) !important;
  border-color:#cfe7d4 !important;color:#26734f !important;
}

/* Recent attendance strip */
.recent-panel {
  background:
    radial-gradient(circle at 0% 100%,rgba(95,160,230,.18),transparent 36%),
    linear-gradient(105deg,#eaf4ff 0%,#d5e8fc 55%,#edf5ff 100%) !important;
  border-color:#cbdcf0 !important;
  box-shadow:0 12px 25px rgba(27,63,124,.13),inset 0 1px 0 #fff !important;
}
.recent-calendar {
  color:#fff !important;
  background:linear-gradient(145deg,#72c8f5,#2478d5 58%,#17449e) !important;
  border:1px solid rgba(255,255,255,.8);
  box-shadow:0 7px 16px rgba(29,88,166,.22),inset 0 1px 0 rgba(255,255,255,.7);
}
.recent-item {
  background:rgba(255,255,255,.78) !important;
  border:1px solid rgba(255,255,255,.96);
  border-radius:16px;padding:7px 9px;
  box-shadow:0 5px 12px rgba(28,65,125,.08);
}
.attendance-badge:not(.absent):not(.late):not(.excused) {
  background:linear-gradient(180deg,#e8f9d2,#d1f0a8) !important;
  color:#39722b !important;
}

/* Gloss highlight across surfaces, kept subtle to avoid plastic look */
.stat-card,.panel,.recent-panel,.feature-card,.child-row,.attendance-student {
  -webkit-backdrop-filter:blur(8px);
  backdrop-filter:blur(8px);
}

@media(max-width:620px) {
  .sidebar .nav-item { min-height:48px; }
  .welcome-banner { background:linear-gradient(120deg,#dceeff,#edf6ff 55%,#cde4ff) !important; }
  .feature-blooket,.feature-mychildren { min-height:118px; }
}

/* =========================================================
   JAZRO BRAND BLUE UPDATE — SIDEBAR + WELCOME BANNER
   Requested brand palette: #1915ad, #0800a4, #1116ac, #0753bf
   ========================================================= */
:root {
    --jazro-blue-1: #1915ad;
    --jazro-blue-2: #0800a4;
    --jazro-blue-3: #1116ac;
    --jazro-blue-4: #0753bf;
}

/* Sidebar: deep, consistent JAZRO royal-blue identity */
.sidebar {
    background: linear-gradient(165deg,
        var(--jazro-blue-2) 0%,
        var(--jazro-blue-3) 48%,
        var(--jazro-blue-1) 100%) !important;
    box-shadow: 8px 0 32px rgba(8, 0, 164, .22) !important;
}

.sidebar-brand {
    background: transparent;
}

.sidebar-logo {
    box-shadow: 0 9px 26px rgba(4, 12, 91, .24),
                inset 0 1px 0 rgba(255,255,255,.95) !important;
}

.sidebar-divider {
    background: rgba(255,255,255,.18) !important;
}

.nav-section-label,
.sidebar-footer {
    color: #c9d8ff !important;
}

.sidebar .nav-item.active {
    color: #fff !important;
    background: linear-gradient(105deg,
        #0753bf 0%,
        #1116ac 58%,
        #1915ad 100%) !important;
    border: 1px solid rgba(184, 218, 255, .78) !important;
    box-shadow: 0 0 0 1px rgba(255,255,255,.12),
                0 8px 22px rgba(3, 15, 116, .36),
                inset 0 1px 0 rgba(255,255,255,.34) !important;
}

.sidebar .nav-item.active::before {
    background: #a8e65c !important;
    box-shadow: 0 0 12px rgba(168,230,92,.65);
}

.sidebar .nav-item:not(.active):hover {
    background: rgba(255,255,255,.12) !important;
}

.sidebar .nav-item,
.sidebar .nav-item svg,
.sidebar .nav-item i {
    color: #f4f7ff;
}

/* Welcome banner: keep it light, but shift the tint to JAZRO blues */
.welcome-banner {
    background:
        radial-gradient(ellipse at 78% 18%, rgba(255,255,255,.92) 0%, rgba(255,255,255,0) 38%),
        linear-gradient(108deg, #eaf3ff 0%, #dceaff 48%, #c9ddfb 100%) !important;
    border: 1px solid rgba(7,83,191,.20) !important;
    box-shadow: 0 12px 28px rgba(17,22,172,.10),
                inset 0 1px 0 rgba(255,255,255,.96) !important;
}

.welcome-banner::before {
    background: rgba(255,255,255,.64) !important;
}

.banner-eyebrow {
    color: var(--jazro-blue-4) !important;
}

.banner-eyebrow i {
    background: var(--jazro-blue-4) !important;
    box-shadow: 0 0 0 5px rgba(7,83,191,.12) !important;
}

.banner-copy h2 {
    color: var(--jazro-blue-2) !important;
}

.banner-copy p {
    color: #253b83 !important;
}

.banner-swoosh {
    border-top-color: #0753bf !important;
    filter: drop-shadow(0 2px 3px rgba(7,83,191,.18));
}

.banner-glow {
    background: linear-gradient(90deg,
        rgba(7,83,191,.12),
        rgba(17,22,172,.16)) !important;
}

/* JAZRO WELCOME HERO — ROYAL BLUE + WHITE + LIME */
.welcome-banner {
    background:
        radial-gradient(ellipse at 82% 12%, rgba(255,255,255,.22) 0%, rgba(255,255,255,0) 36%),
        radial-gradient(ellipse at 8% 100%, rgba(7,83,191,.55) 0%, rgba(7,83,191,0) 48%),
        linear-gradient(112deg, #0800a4 0%, #1116ac 48%, #0753bf 100%) !important;
    border: 1px solid rgba(160,205,255,.58) !important;
    box-shadow: 0 16px 34px rgba(8,0,164,.24),
                inset 0 1px 0 rgba(255,255,255,.34),
                inset 0 -12px 28px rgba(4,12,104,.14) !important;
}
.welcome-banner::before {
    background: linear-gradient(110deg, rgba(255,255,255,.18), rgba(255,255,255,0)) !important;
    filter: blur(5px);
}
.welcome-banner::after {
    content: "";
    position: absolute;
    pointer-events: none;
    inset: 1px;
    border-radius: inherit;
    background: linear-gradient(135deg, rgba(255,255,255,.16), transparent 34%, transparent 72%, rgba(255,255,255,.08));
    z-index: 0;
}
.banner-copy { position: relative; z-index: 2; }
.banner-eyebrow { color: #c7f58a !important; }
.banner-eyebrow i {
    background: #a8e65c !important;
    box-shadow: 0 0 0 5px rgba(168,230,92,.20), 0 0 14px rgba(168,230,92,.55) !important;
}
.banner-copy h2 {
    color: #ffffff !important;
    text-shadow: 0 2px 0 rgba(5,12,91,.22), 0 5px 18px rgba(3,9,83,.20) !important;
}
.banner-copy p {
    color: rgba(255,255,255,.94) !important;
    text-shadow: 0 1px 5px rgba(4,12,104,.18);
}
.banner-swoosh {
    border-top-color: #a8e65c !important;
    filter: drop-shadow(0 2px 5px rgba(168,230,92,.48));
}
.banner-glow {
    background: linear-gradient(90deg, rgba(168,230,92,.18), rgba(255,255,255,.16), rgba(7,83,191,.22)) !important;
}



/* ==========================================================
   JAZRO SIDEBAR LOGO — LARGER + TRANSPARENT CONTAINER
   Keeps the existing logo image path and sidebar layout.
   ========================================================== */

.sidebar-brand {
    width: 100% !important;
    min-height: 0 !important;
    padding: 24px 12px 22px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: transparent !important;
    border: 0 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
}

.sidebar-logo {
    display: block !important;
    width: 100% !important;
    max-width: 270px !important;
    height: 150px !important;
    margin: 0 auto !important;
    padding: 0 !important;
    object-fit: contain !important;
    object-position: center !important;

    /* Remove the white CSS container around the logo */
    background: transparent !important;
    border: 0 !important;
    border-radius: 0 !important;
    box-shadow: none !important;

    /* Subtle glow so the logo stands out on the royal-blue sidebar */
    filter:
        drop-shadow(0 0 7px rgba(125, 190, 255, .34))
        drop-shadow(0 5px 12px rgba(0, 0, 0, .20)) !important;
}

/* Keep logo comfortably sized on smaller screens */
@media (max-width: 900px) {
    .sidebar-brand {
        padding: 18px 10px 18px !important;
    }

    .sidebar-logo {
        max-width: 230px !important;
        height: 118px !important;
    }
}

@media (max-width: 620px) {
    .sidebar-brand {
        padding: 14px 8px !important;
    }

    .sidebar-logo {
        max-width: 190px !important;
        height: 100px !important;
    }
}



/* ==========================================================
   JAZRO SIDEBAR SPACING REFINEMENT
   Pull the logo, divider and MAIN MENU upward together.
   Keeps the existing navigation and logout layout intact.
   ========================================================== */

.sidebar-brand {
    flex: 0 0 auto !important;
    min-height: 0 !important;
    height: auto !important;
    margin: 0 !important;
    padding: 8px 12px 8px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
}

.sidebar-logo {
    display: block !important;
    width: 100% !important;
    max-width: 270px !important;
    height: 118px !important;
    margin: 0 auto !important;
    object-fit: contain !important;
    object-position: center !important;
    transform: translateY(-3px);
}

.sidebar-divider {
    flex: 0 0 auto !important;
    margin-top: 4px !important;
    margin-bottom: 10px !important;
}

.sidebar-nav {
    flex: 0 0 auto !important;
    margin-top: 0 !important;
    padding-top: 0 !important;
}

.sidebar-nav .nav-section-label {
    display: block !important;
    margin-top: 4px !important;
    margin-bottom: 12px !important;
}

.sidebar-nav .nav-item {
    flex: 0 0 auto;
}

/* Keep logout anchored at the bottom while the upper items move up */
.sidebar-bottom {
    margin-top: auto !important;
    flex: 0 0 auto !important;
}

/* Smaller sidebar logo spacing on compact screens */
@media (max-width: 900px) {
    .sidebar-brand {
        padding: 6px 10px 6px !important;
    }

    .sidebar-logo {
        max-width: 235px !important;
        height: 105px !important;
    }
}

@media (max-width: 620px) {
    .sidebar-brand {
        padding: 5px 8px 5px !important;
    }

    .sidebar-logo {
        max-width: 195px !important;
        height: 92px !important;
    }
}


/* ==========================================================
   PREMIUM 3D ATTENDANCE CALENDAR ASSET
   Shared by: monthly stat, Attendance Overview, Recent Attendance
   Asset location: assets/images/attendance-calendar-3d.png
   ========================================================== */
.stat-attendance .stat-art,
.panel-heading-icon.green,
.recent-calendar {
    display: grid !important;
    place-items: center !important;
    overflow: visible !important;
}
.attendance-calendar-image {
    display: block !important;
    width: 100% !important;
    height: 100% !important;
    max-width: 100% !important;
    max-height: 100% !important;
    object-fit: contain !important;
    object-position: center !important;
    filter: drop-shadow(0 4px 5px rgba(12,52,116,.20))
            drop-shadow(0 0 7px rgba(74,164,224,.14));
}
.stat-attendance .stat-art .attendance-calendar-image {
    width: 88% !important;
    height: 88% !important;
}
.panel-heading-icon.green .attendance-calendar-image {
    width: 86% !important;
    height: 86% !important;
}
.recent-calendar .attendance-calendar-image {
    width: 88% !important;
    height: 88% !important;
}
@media (max-width: 620px) {
    .stat-attendance .stat-art .attendance-calendar-image,
    .panel-heading-icon.green .attendance-calendar-image,
    .recent-calendar .attendance-calendar-image {
        width: 86% !important;
        height: 86% !important;
    }
}

  
/* ==========================================================
   FINAL DASHBOARD REFINEMENT — COMPACT HEADER + REBALANCED GRID
   ========================================================== */
.top-header .header-profile{
  min-width:0;
  display:flex;
  align-items:center;
  gap:13px;
  padding:7px 13px 7px 9px;
  border-radius:18px;
  background:linear-gradient(145deg,#fff,#f4f8ff)!important;
  border:1px solid #dce7f6!important;
  box-shadow:0 6px 16px rgba(23,55,111,.10),inset 0 1px 0 #fff!important;
}
.top-header .profile-avatar{
  width:54px;height:54px;flex:0 0 54px;
  display:grid;place-items:center;
  border-radius:50%;
  font-size:25px;font-weight:1000;
  background:linear-gradient(145deg,#31a9e8,#0753bf 72%,#1116ac)!important;
  color:#fff!important;
  box-shadow:0 5px 12px rgba(7,83,191,.23),inset 0 1px 0 rgba(255,255,255,.5);
}
.top-header .profile-info{
  display:flex;flex-direction:column;gap:2px;line-height:1.2;
}
.top-header .profile-info small{
  display:block;font-size:12px;font-weight:600;color:#65738d;
}
.top-header .profile-info strong{
  display:block;font-size:15px;font-weight:1000;color:#17245d;
}
.top-header .notification-btn{
  width:54px;height:54px;border-radius:17px!important;
  display:grid;place-items:center;
  background:linear-gradient(145deg,#f8fbff,#e8f2ff)!important;
  border:1px solid #dce7f6!important;
  color:#1116ac!important;
  box-shadow:0 6px 15px rgba(23,55,111,.10),inset 0 1px 0 #fff!important;
}
.top-header .notification-btn svg{width:25px;height:25px}
.stats-grid{
  grid-template-columns:repeat(3,minmax(0,1fr));
  align-items:stretch;
}
.stat-card{
  min-height:126px;
}
.blooket-stat-card{
  min-height:126px!important;
  height:100%;
  display:flex!important;
  align-items:center;
  gap:16px;
  padding:18px 22px!important;
  border-radius:24px!important;
  position:relative;
  overflow:hidden;
  color:#10216f!important;
  text-decoration:none;
  background:linear-gradient(130deg,#f7fcff 0%,#d9efff 58%,#b6dcff 100%)!important;
  border:1px solid #c5e5fb!important;
  box-shadow:0 10px 23px rgba(29,63,125,.13),inset 0 1px 0 rgba(255,255,255,.98)!important;
  transition:transform .2s ease,box-shadow .2s ease;
}
.blooket-stat-card:hover{
  transform:translateY(-3px);
  box-shadow:0 15px 25px rgba(29,63,125,.18),inset 0 1px 0 #fff!important;
}
.blooket-stat-card .blooket-mark{
  width:72px;height:72px;flex:0 0 72px;
  border-radius:20px;
  font-size:48px;
}
.blooket-stat-card .feature-copy{
  max-width:none;min-width:0;gap:3px;
}
.blooket-stat-card .feature-copy strong{
  font-size:17px;line-height:1.2;color:#10216f;
}
.blooket-stat-card .feature-copy small{
  font-size:12px;line-height:1.4;color:#526789;
}
.blooket-stat-card .feature-arrow{
  width:42px;height:42px;right:17px;
  background:linear-gradient(145deg,#fff,#e8f2ff);
  color:#0753bf;
  box-shadow:0 5px 12px rgba(8,48,126,.20),inset 0 1px 0 #fff;
}
.blooket-stat-card .feature-copy{padding-right:43px}
.lower-grid{
  grid-template-columns:1fr 1.08fr;
  align-items:stretch;
}
.attendance-actions{
  display:flex;
  justify-content:flex-end;
  margin-top:14px;
}
.attendance-panel .attendance-link{
  display:inline-flex;
  align-items:center;
  justify-content:center;
  min-height:42px;
  padding:10px 17px;
  font-size:11px;
  border-radius:17px;
  background:linear-gradient(180deg,#fff,#eaf3ff)!important;
  box-shadow:0 6px 13px rgba(28,65,125,.14),inset 0 1px 0 #fff!important;
}
@media(max-width:900px){
  .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
  .blooket-stat-card{grid-column:1/-1}
}
@media(max-width:620px){
  .top-header .profile-avatar{width:46px;height:46px;flex-basis:46px}
  .top-header .notification-btn{width:46px;height:46px}
  .top-header .profile-info small{font-size:10px}
  .top-header .profile-info strong{font-size:13px}
  .stats-grid{grid-template-columns:1fr}
  .blooket-stat-card{grid-column:auto;min-height:100px!important}
  .blooket-stat-card .blooket-mark{width:60px;height:60px;flex-basis:60px;font-size:40px}
  .lower-grid{grid-template-columns:1fr}
  .attendance-actions{justify-content:stretch}
  .attendance-panel .attendance-link{width:100%}
}

  </style>

</head>
<body>
<div class="app-layout">
  <?php include __DIR__ . "/sidebar.php"; ?>
  <div class="app-main">
    <header class="top-header">
      <div class="header-left">
        <button type="button" class="mobile-menu-btn" id="menuToggle" aria-label="Open navigation" aria-expanded="false">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div class="header-page-title"><h1>Dashboard</h1><span>Parent Overview</span></div>
      </div>
      <div class="header-right">
        <div class="notification-wrapper">
          <button type="button" class="notification-btn" id="notificationBtn" aria-label="Notifications" aria-expanded="false" aria-controls="notificationPanel">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
            <span class="notification-dot"></span>
          </button>
          <div class="notification-panel" id="notificationPanel" hidden>
            <div class="notification-heading"><strong>Notifications</strong></div>
            <div class="notification-empty"><span>✦</span><p>No notifications yet.</p><small>Your updates will appear here.</small></div>
          </div>
        </div>
        <div class="header-profile">
          <span class="profile-avatar">P</span>
          <span class="profile-info"><small>Parent Account</small><strong>Parent</strong></span>
        </div>
      </div>
    </header>

    <main class="dashboard-content">
      <section class="welcome-banner">
        <div class="banner-copy">
          <span class="banner-eyebrow"><i></i> JAZRO PARENT PORTAL</span>
          <h2>Welcome Back, Parent! <span class="wave">👋</span></h2>
          <p>Here’s an overview of your children’s learning journey at JAZRO.</p>
          <span class="banner-swoosh"></span>
        </div>
        <img src="../assets/images/branding/robot-study-friends.png" class="banner-robot" alt="JAZRO robot studying with friends">
        <div class="banner-glow"></div>
      </section>

      <section class="stats-grid" aria-label="Parent overview statistics">
        <article class="stat-card stat-children">
          <div class="stat-art"><svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="22" cy="21" r="10"/><circle cx="43" cy="24" r="8"/><path d="M4 54c0-12 8-20 19-20s19 8 19 20M35 39c12-4 24 3 25 15"/></svg></div>
          <div class="stat-copy"><span>Total Children</span><strong><?= h($registeredChildren) ?></strong><small>Registered students</small></div>
          <span class="stat-orb"></span>
        </article>
        <article class="stat-card stat-classes">
          <div class="stat-art"><svg viewBox="0 0 64 64" aria-hidden="true"><path d="m32 7 25 13-25 13L7 20 32 7Z"/><path d="m9 32 23 12 23-12M9 44l23 12 23-12"/></svg></div>
          <div class="stat-copy"><span>Active Classes</span><strong><?= h($activeClasses) ?></strong><small>Ongoing enrolled classes</small></div>
          <span class="stat-orb"></span>
        </article>
        <a class="feature-card feature-blooket blooket-stat-card" href="https://play.blooket.com/" target="_blank" rel="noopener noreferrer">
        <span class="blooket-mark">B</span>
          <span class="feature-copy"><strong>Blooket</strong><small>Play fun quiz and learn at the same time!</small></span>
          <span class="feature-arrow">➜</span>
         
        </a>
      </section>


      <section class="lower-grid">
        <article class="panel children-panel">
          <div class="panel-heading">
            <div class="panel-heading-icon blue"><svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="22" cy="21" r="10"/><circle cx="43" cy="24" r="8"/><path d="M4 54c0-12 8-20 19-20s19 8 19 20M35 39c12-4 24 3 25 15"/></svg></div>
            <div><h3>My Children</h3><p>Your registered children at JAZRO.</p></div>
            <a href="my-children.html" class="text-link">View All <span>➜</span></a>
          </div>
          <div class="children-list">
            <?php if (!$children): ?>
              <div class="empty-children"><img src="../assets/images/branding/robot-studying.png" alt=""><strong>No children linked yet</strong><span>Your registered children will appear here.</span></div>
            <?php else: ?>
              <?php foreach (array_slice($children, 0, 2) as $child): ?>
                <div class="child-row">
                  <img class="child-avatar" src="<?= h($child["avatar"]) ?>" alt="">
                  <div class="child-details">
                    <strong><?= h($child["student_name"]) ?></strong>
                    <span><i class="mini-icon layers"></i><?= h($child["class_names"]) ?></span>
                    <span><i class="mini-icon screen"></i><?= h($child["class_types"]) ?></span>
                  </div>
                  <a class="profile-button" href="my-children.html">View Profile <span>›</span></a>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </article>

        <article class="panel attendance-panel">
          <div class="panel-heading">
            <div class="panel-heading-icon green"><img src="../assets/images/attendance-calendar-3d.png" alt="" class="attendance-calendar-image"></div>
            <div><h3>Attendance Overview</h3><p>Your children’s class attendance this month.</p></div>
            <span class="month-chip"><?= h($monthLabel) ?></span>
          </div>
          <div class="attendance-content">
            <div class="attendance-ring" style="--attendance: <?= $attendanceRate === null ? 0 : (int)$attendanceRate ?>%">
              <div><strong><?= $attendanceRate === null ? "—" : h($attendanceRate) . "%" ?></strong><span>Overall<br>Attendance</span></div>
            </div>
            <div class="attendance-students">
              <?php if (!$children): ?>
                <div class="attendance-empty">Attendance information will appear when a child is linked to your account.</div>
              <?php else: ?>
                <?php foreach (array_slice($children, 0, 2) as $child): ?>
                  <div class="attendance-student">
                    <img src="<?= h($child["avatar"]) ?>" alt="">
                    <div class="attendance-student-info"><strong><?= h($child["student_name"]) ?></strong><span><?= h($child["class_names"]) ?></span></div>
                    <span class="attendance-status">
                      <?= !isset($attendanceByStudent[(int)$child["student_id"]]) || $attendanceByStudent[(int)$child["student_id"]] === null
                          ? "—"
                          : h($attendanceByStudent[(int)$child["student_id"]]) . "%" ?>
                    </span>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
          <div class="attendance-footnote">Attendance is recorded and managed by JAZRO administrators.</div>
          <div class="attendance-actions"><a href="attendance-records.php" class="attendance-link">View Attendance Records <span>➜</span></a></div>
        </article>
      </section>

    </main>

    <footer class="app-footer"><p>© <span id="currentYear"></span> JAZRO Robotic Academy.</p><span>Learning &amp; Student Progress Portal</span></footer>
  </div>
</div>
<button type="button" class="sidebar-backdrop" id="sidebarBackdrop" aria-label="Close navigation" hidden></button>
  <script>
/* JAZRO PREMIUM DASHBOARD INTERACTIONS */
document.addEventListener("DOMContentLoaded", () => {
  const byId = (id) => document.getElementById(id);
  const notificationBtn = byId("notificationBtn");
  const notificationPanel = byId("notificationPanel");
  const sidebar = byId("sidebar");
  const menuToggle = byId("menuToggle");
  const backdrop = byId("sidebarBackdrop");
  const logout = byId("sidebarLogout");
  const currentSidebarPage = "dashboard";
  document.querySelectorAll("[data-sidebar-page]").forEach((item) => {
    const active = item.dataset.sidebarPage === currentSidebarPage;
    item.classList.toggle("active", active);
    if (active) item.setAttribute("aria-current", "page");
    else item.removeAttribute("aria-current");
  });

  const year = String(new Date().getFullYear());
  if (byId("currentYear")) byId("currentYear").textContent = year;
  if (byId("sidebarYear")) byId("sidebarYear").textContent = year;

  const closeNotifications = () => {
    if (!notificationPanel || !notificationBtn) return;
    notificationPanel.hidden = true;
    notificationBtn.setAttribute("aria-expanded", "false");
  };

  if (notificationBtn && notificationPanel) {
    notificationBtn.addEventListener("click", (event) => {
      event.stopPropagation();
      const open = notificationPanel.hidden;
      notificationPanel.hidden = !open;
      notificationBtn.setAttribute("aria-expanded", String(open));
    });
    document.addEventListener("click", (event) => {
      if (!notificationPanel.hidden &&
          !notificationPanel.contains(event.target) &&
          !notificationBtn.contains(event.target)) closeNotifications();
    });
  }

  const closeSidebar = () => {
    if (!sidebar || !backdrop || !menuToggle) return;
    sidebar.classList.remove("open");
    backdrop.hidden = true;
    menuToggle.setAttribute("aria-expanded", "false");
    menuToggle.setAttribute("aria-label", "Open navigation");
  };
  const openSidebar = () => {
    if (!sidebar || !backdrop || !menuToggle) return;
    sidebar.classList.add("open");
    backdrop.hidden = false;
    menuToggle.setAttribute("aria-expanded", "true");
    menuToggle.setAttribute("aria-label", "Close navigation");
  };

  if (menuToggle) {
    menuToggle.addEventListener("click", () => {
      sidebar && sidebar.classList.contains("open") ? closeSidebar() : openSidebar();
    });
  }
  if (backdrop) backdrop.addEventListener("click", closeSidebar);
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
      closeNotifications();
      closeSidebar();
    }
  });
  if (logout) {
    logout.addEventListener("click", () => {
      window.location.href = "../logout.php";
    });
  }
});

  </script>
</body>
</html>
<?php $conn->close(); ?>
