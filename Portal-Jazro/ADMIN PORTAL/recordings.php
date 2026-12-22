<?php
session_start();
if (!isset($_SESSION['user_id']) || !in_array(strtoupper((string)($_SESSION['role'] ?? '')), ['ADMIN','ADMINISTRATOR'], true)) {
    header('Location: index.php'); exit;
}
require_once 'db.php';
function e($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
$adminName = trim((string)($_SESSION['username'] ?? 'Admin User'));
$adminId = 0;
try {
    $adminStmt = $pdo->prepare('SELECT admin_id, admin_name FROM admin WHERE user_id = ? LIMIT 1');
    $adminStmt->execute([$_SESSION['user_id']]);
    $adminProfile = $adminStmt->fetch(PDO::FETCH_ASSOC);
    if ($adminProfile) { $adminId = (int)$adminProfile['admin_id']; if (!empty($adminProfile['admin_name'])) $adminName = $adminProfile['admin_name']; }
} catch (PDOException $e) { error_log('Recording admin lookup: '.$e->getMessage()); }
$avatarInitial = strtoupper(substr($adminName !== '' ? $adminName : 'A', 0, 1));
$message = ''; $messageType = 'success';
if (isset($_GET['logout'])) { $_SESSION=[]; session_destroy(); header('Location: index.php'); exit; }
try {
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  $action=$_POST['action']??'';
  if ($action==='save_recording') {
   $rid=filter_var($_POST['recording_id']??'',FILTER_VALIDATE_INT); $sid=filter_var($_POST['session_id']??'',FILTER_VALIDATE_INT);
   $title=trim($_POST['title']??''); $url=trim($_POST['recording_url']??''); $date=trim($_POST['date']??'');
   if (!$sid || $title==='' || $url==='') throw new RuntimeException('Please complete the class session, title and recording URL.');
   if (mb_strlen($title)>200 || mb_strlen($url)>500) throw new RuntimeException('The title or recording URL is too long.');
   if (!filter_var($url,FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)) throw new RuntimeException('Please enter a valid recording link starting with http:// or https://.');
   if ($date!=='') { $dt=DateTime::createFromFormat('Y-m-d',$date); if (!$dt || $dt->format('Y-m-d')!==$date) throw new RuntimeException('Please enter a valid recording date.'); }
   $check=$pdo->prepare("SELECT cs.session_id FROM class_session cs INNER JOIN classes c ON c.class_id=cs.class_id WHERE cs.session_id=? AND c.class_type='Online' LIMIT 1"); $check->execute([$sid]);
   if (!$check->fetchColumn()) throw new RuntimeException('Only sessions belonging to Online classes can have recordings.');
   if ($rid) { $st=$pdo->prepare('UPDATE recording SET session_id=?, title=?, recording_url=?, date=? WHERE recording_id=?'); $st->execute([$sid,$title,$url,$date!==''?$date:null,$rid]); $message='Recording updated successfully.'; }
   else { if ($adminId<1) throw new RuntimeException('Your admin profile could not be found. Please contact the administrator.'); $st=$pdo->prepare('INSERT INTO recording (session_id,admin_id,recording_url,title,date) VALUES (?,?,?,?,?)'); $st->execute([$sid,$adminId,$url,$title,$date!==''?$date:null]); $message='Recording added successfully.'; }
  } elseif ($action==='delete_recording') {
   $rid=filter_var($_POST['recording_id']??'',FILTER_VALIDATE_INT); if (!$rid) throw new RuntimeException('Invalid recording selected.');
   $st=$pdo->prepare('DELETE FROM recording WHERE recording_id=?'); $st->execute([$rid]); $message='Recording deleted successfully.';
  }
  $_SESSION['recording_flash']=['message'=>$message,'type'=>$messageType]; header('Location: recordings.php'); exit;
 }
 if (!empty($_SESSION['recording_flash'])) { $message=$_SESSION['recording_flash']['message']; $messageType=$_SESSION['recording_flash']['type']; unset($_SESSION['recording_flash']); }
 $onlineClasses=$pdo->query("SELECT class_id,class_code,class_name FROM classes WHERE class_type='Online' AND status='Active' ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);
 $onlineSessions=$pdo->query("SELECT cs.session_id,cs.class_id,cs.session_date,cs.topic,c.class_code,c.class_name FROM class_session cs INNER JOIN classes c ON c.class_id=cs.class_id WHERE c.class_type='Online' ORDER BY cs.session_date DESC,cs.session_id DESC")->fetchAll(PDO::FETCH_ASSOC);
 $recordings=$pdo->query("SELECT r.recording_id,r.session_id,r.admin_id,r.recording_url,r.title,r.date,cs.session_date,cs.topic,c.class_code,c.class_name FROM recording r INNER JOIN class_session cs ON cs.session_id=r.session_id INNER JOIN classes c ON c.class_id=cs.class_id WHERE c.class_type='Online' ORDER BY COALESCE(r.date,cs.session_date) DESC,r.recording_id DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (RuntimeException $e) { $message=$e->getMessage(); $messageType='error'; $onlineClasses=$onlineClasses??[]; $onlineSessions=$onlineSessions??[]; $recordings=$recordings??[]; }
catch (PDOException $e) { error_log('Online recording page: '.$e->getMessage()); die('Unable to load online recording records. Please check the database connection and table structure.'); }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Online Recording | JAZRO Admin Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css"><style>
    :root {
      --blue: #2878f5;
      --blue-dark: #1758dc;
      --navy: #163664;
      --muted: #7c8eaa;
      --line: #e4edfa;
      --bg: #f5f9ff;
    }

    * { box-sizing: border-box; }

    body.app-body {
      margin: 0;
      background: var(--bg);
      color: #29415f;
      font-family: "Inter", Arial, sans-serif;
      font-size: 13px;
    }

    a { text-decoration: none; }

    .admin-layout {
      display: flex;
      min-height: 100vh;
    }

    /* SIDEBAR */
    .admin-sidebar {
      position: fixed;
      inset: 0 auto 0 0;
      z-index: 50;
      display: flex;
      flex-direction: column;
      width: 245px;
      padding: 24px 15px 17px;
      border-right: 1px solid #e3edfb;
      background: #fff;
    }

    .admin-brand {
      display: flex;
      align-items: center;
      gap: 11px;
      min-height: 72px;
      padding: 0 7px 20px;
      border-bottom: 1px solid var(--line);
    }

    .admin-brand img {
      width: 59px;
      height: 59px;
      object-fit: contain;
      flex-shrink: 0;
    }

    .admin-brand span {
      color: var(--blue);
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 1.6px;
      line-height: 1.7;
    }

    .nav-caption {
      margin: 26px 10px 12px;
      color: #91a2bb;
      font-size: 9px;
      font-weight: 800;
      letter-spacing: 1.6px;
    }

    .admin-nav {
      display: grid;
      gap: 6px;
    }

    .admin-nav a,
    .logout-link {
      display: flex;
      align-items: center;
      gap: 12px;
      min-height: 43px;
      padding: 11px 13px;
      border-radius: 10px;
      color: #60738f;
      font-size: 12px;
      font-weight: 600;
      transition: 0.2s ease;
    }

    .admin-nav a:hover,
    .logout-link:hover {
      background: #f0f6ff;
      color: var(--blue);
    }

    .admin-nav a.active {
      background: #e8f2ff;
      color: var(--blue);
      box-shadow: inset 3px 0 var(--blue);
    }

    .nav-icon {
      display: grid;
      width: 23px;
      height: 23px;
      place-items: center;
      border-radius: 7px;
      background: #f0f6ff;
      font-size: 14px;
    }

    .sidebar-bottom {
      margin-top: auto;
      padding-top: 15px;
      border-top: 1px solid var(--line);
    }

    .sidebar-bottom small {
      display: block;
      padding: 14px 12px 0;
      color: #9aaac0;
      font-size: 9px;
    }

    /* MAIN CONTENT */
    .admin-main {
      display: flex;
      flex: 1;
      flex-direction: column;
      min-width: 0;
      min-height: 100vh;
      margin-left: 245px;
    }

    .admin-topbar {
      position: sticky;
      top: 0;
      z-index: 30;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      min-height: 72px;
      padding: 12px 30px;
      border-bottom: 1px solid var(--line);
      background: rgba(255,255,255,0.96);
      backdrop-filter: blur(10px);
    }

    .topbar-title strong {
      display: block;
      color: var(--navy);
      font-size: 15px;
    }

    .topbar-title small {
      display: block;
      margin-top: 4px;
      color: var(--muted);
      font-size: 10px;
    }

    .topbar-right {
      display: flex;
      align-items: center;
      gap: 13px;
    }

    .notification-button {
      position: relative;
      display: grid;
      width: 39px;
      height: 39px;
      place-items: center;
      border: 1px solid var(--line);
      border-radius: 12px;
      background: #fff;
      color: var(--blue);
      font-size: 17px;
      cursor: pointer;
    }

    .notification-dot {
      position: absolute;
      top: 7px;
      right: 7px;
      width: 7px;
      height: 7px;
      border: 1px solid #fff;
      border-radius: 50%;
      background: #ff8292;
    }

    .account-avatar {
      display: grid;
      width: 39px;
      height: 39px;
      place-items: center;
      border-radius: 50%;
      background: linear-gradient(145deg, #55baff, #2870f4);
      color: #fff;
      font-size: 14px;
      font-weight: 800;
    }

    .account-copy strong {
      display: block;
      color: var(--navy);
      font-size: 11px;
    }

    .account-copy small {
      display: block;
      margin-top: 4px;
      color: var(--muted);
      font-size: 10px;
    }

    .mobile-menu-button {
      display: none;
      width: 38px;
      height: 38px;
      border: 1px solid var(--line);
      border-radius: 10px;
      background: #fff;
      color: var(--blue);
      font-size: 19px;
      cursor: pointer;
    }

    /* PAGE */
    .dashboard-content {
      width: 100%;
      max-width: 1700px;
      margin: 0 auto;
      padding: 28px 30px 0;
    }

    .page-intro {
      display: flex;
      align-items: flex-end;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 15px;
      margin-bottom: 23px;
    }

    .page-eyebrow {
      margin: 0 0 9px;
      color: var(--blue);
      font-size: 9px;
      font-weight: 800;
      letter-spacing: 1.6px;
    }

    .page-intro h1 {
      margin: 0;
      color: var(--navy);
      font-size: 28px;
      font-weight: 800;
      letter-spacing: -0.8px;
    }

    .page-intro p.description {
      margin: 8px 0 0;
      color: var(--muted);
      font-size: 12px;
      line-height: 1.7;
    }

    .date-chip {
      padding: 11px 14px;
      border: 1px solid #deebff;
      border-radius: 11px;
      background: #fff;
      color: #58769f;
      font-size: 11px;
    }

    /* WELCOME BANNER */
    .welcome-banner {
      position: relative;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      min-height: 155px;
      padding: 27px 30px;
      overflow: hidden;
      border-radius: 19px;
      background: linear-gradient(110deg, #2877f5 0%, #479ff7 58%, #8ad8ff 100%);
      box-shadow: 0 12px 25px rgba(43, 119, 236, 0.12);
      color: white;
    }

    .welcome-banner::after {
      position: absolute;
      top: -105px;
      right: 100px;
      width: 230px;
      height: 230px;
      border: 1px solid rgba(255,255,255,0.2);
      border-radius: 50%;
      content: "";
    }

    .welcome-copy {
      position: relative;
      z-index: 2;
      max-width: 600px;
    }

    .banner-tag {
      display: inline-block;
      margin-bottom: 13px;
      padding: 6px 10px;
      border: 1px solid rgba(255,255,255,0.3);
      border-radius: 20px;
      background: rgba(255,255,255,0.13);
      font-size: 9px;
      font-weight: 800;
      letter-spacing: 1.3px;
    }

    .welcome-copy h2 {
      margin: 0;
      font-size: clamp(20px, 2.2vw, 27px);
      font-weight: 800;
      letter-spacing: -0.5px;
    }

    .welcome-copy p {
      max-width: 520px;
      margin: 10px 0 0;
      color: rgba(255,255,255,0.9);
      font-size: 11px;
      line-height: 1.8;
    }

    .banner-robot {
      position: relative;
      z-index: 2;
      display: grid;
      width: 95px;
      height: 80px;
      flex-shrink: 0;
      place-items: center;
      border: 4px solid rgba(255,255,255,0.8);
      border-radius: 29px;
      background: linear-gradient(145deg, #f7fcff, #b8e1ff);
      box-shadow: 0 8px 22px rgba(17, 66, 161, 0.12);
    }

    .banner-robot::before,
    .banner-robot::after {
      position: absolute;
      top: -15px;
      width: 4px;
      height: 17px;
      border-radius: 4px;
      background: #d8f5ff;
      content: "";
    }

    .banner-robot::before {
      left: 16px;
      transform: rotate(-15deg);
    }

    .banner-robot::after {
      right: 16px;
      transform: rotate(15deg);
    }

    .robot-eyes {
      display: flex;
      gap: 21px;
    }

    .robot-eyes span {
      width: 12px;
      height: 20px;
      border: 3px solid #56caff;
      border-radius: 9px;
      background: #2878f5;
    }

    /* SECTION HEADINGS */
    .section-heading {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin: 28px 0 16px;
    }

    .section-heading h2 {
      margin: 0;
      color: var(--navy);
      font-size: 17px;
      font-weight: 800;
    }

    .section-heading p {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 11px;
    }

    .demo-label {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 8px 11px;
      border-radius: 20px;
      background: #eaf4ff;
      color: #2871e4;
      font-size: 10px;
      font-weight: 700;
    }

    .demo-label span {
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: #48b4ff;
    }

    /* STAT CARDS */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 16px;
    }

    .stat-card {
      min-width: 0;
      padding: 19px;
      border: 1px solid var(--line);
      border-radius: 15px;
      background: #fff;
      box-shadow: 0 5px 17px rgba(37, 86, 153, 0.035);
      transition: transform .2s, box-shadow .2s;
    }

    .stat-card:hover {
      transform: translateY(-3px);
      box-shadow: 0 10px 24px rgba(37, 86, 153, 0.08);
    }

    .stat-card-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .stat-icon {
      display: grid;
      width: 40px;
      height: 40px;
      place-items: center;
      border-radius: 12px;
      font-size: 18px;
    }

    .icon-blue { background: #e6f0ff; color: #3678ee; }
    .icon-cyan { background: #e1f8ff; color: #19a4d8; }
    .icon-violet { background: #f0eaff; color: #8c68df; }
    .icon-green { background: #e4f9ef; color: #26a776; }

    .stat-tag {
      padding: 5px 8px;
      border-radius: 15px;
      background: #f2f7ff;
      color: #7d93b2;
      font-size: 9px;
      font-weight: 700;
    }

    .stat-card h3 {
      margin: 18px 0 5px;
      color: var(--navy);
      font-size: 29px;
      font-weight: 800;
    }

    .stat-card .stat-name {
      margin: 0;
      color: #395372;
      font-size: 11px;
      font-weight: 700;
    }

    .stat-card .stat-note {
      display: block;
      margin-top: 8px;
      color: #94a3b9;
      font-size: 10px;
    }

    /* LOWER DASHBOARD PANELS */
    .dashboard-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.25fr) minmax(300px, 0.85fr);
      gap: 18px;
      margin-top: 22px;
      margin-bottom: 30px;
    }

    .dashboard-panel {
      min-width: 0;
      padding: 22px;
      border: 1px solid var(--line);
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 5px 17px rgba(37, 86, 153, 0.035);
    }

    .panel-heading {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 22px;
    }

    .panel-heading h3 {
      margin: 0;
      color: var(--navy);
      font-size: 14px;
      font-weight: 800;
    }

    .panel-heading p {
      margin: 7px 0 0;
      color: var(--muted);
      font-size: 10px;
    }

    .chart-legend {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      color: #7286a2;
      font-size: 9px;
    }

    .chart-legend span {
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    .legend-dot {
      width: 7px;
      height: 7px;
      border-radius: 3px;
      background: #3985f7;
    }

    .legend-dot.online {
      background: #75d5ed;
    }

    .chart-area {
      display: grid;
      grid-template-columns: 25px 1fr;
      gap: 10px;
      min-height: 205px;
    }

    .chart-y-labels {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      padding-bottom: 27px;
      color: #9aaac0;
      font-size: 9px;
      text-align: right;
    }

    .bar-chart {
      position: relative;
      display: flex;
      align-items: stretch;
      justify-content: space-around;
      gap: 8px;
      min-width: 0;
      padding: 0 5px 27px;
      background: repeating-linear-gradient(
        to bottom,
        transparent 0,
        transparent 39px,
        #edf3fb 40px,
        transparent 41px
      );
      border-bottom: 1px solid #e8eff9;
    }

    .bar-group {
      display: flex;
      flex: 1;
      align-items: flex-end;
      justify-content: center;
      gap: 4px;
      min-width: 0;
      height: 178px;
      position: relative;
    }

    .bar-group .physical-bar,
    .bar-group .online-bar {
      display: block;
      width: min(13px, 38%);
      min-height: 5px;
      border-radius: 5px 5px 2px 2px;
    }

    .bar-group .physical-bar {
      background: linear-gradient(180deg, #65aaff, #2878f5);
    }

    .bar-group .online-bar {
      background: linear-gradient(180deg, #a0e8f6, #64cce8);
    }

    .bar-group small {
      position: absolute;
      bottom: -21px;
      color: #8194af;
      font-size: 9px;
    }

    /* RECENT ACTIVITIES */
    .activity-list {
      display: grid;
    }

    .activity-item {
      display: grid;
      grid-template-columns: 37px minmax(0, 1fr) 70px;
      align-items: center;
      gap: 11px;
      width: 100%;
      min-width: 0;
      padding: 14px 0;
      border-bottom: 1px solid #edf2fa;
    }

    .activity-item:first-child {
      padding-top: 14;
    }

    .activity-item:last-child {
      padding-bottom: 14;
      border-bottom: 0;
    }

    .activity-icon {
      display: grid;
      width: 37px;
      height: 37px;
      flex-shrink: 0;
      place-items: center;
      border-radius: 11px;
      background: #eaf3ff;
      color: var(--blue);
      font-size: 15px;
    }

    .activity-icon.cyan { background: #e3f9ff; color: #169fc9; }
    .activity-icon.violet { background: #f0eaff; color: #8967d9; }
    .activity-icon.green { background: #e4f9ef; color: #23a06f; }

    .activity-copy {
      min-width: 0;
      width: 100%;
      overflow: hidden;
    }

    .activity-copy strong {
      display: block;
      color: #344e6d;
      font-size: 10px;
      font-weight: 700;
    }

    .activity-copy small {
      display: block;
      margin-top: 5px;
      overflow: hidden;
      color: #91a0b6;
      font-size: 9px;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .activity-time {
      display: block;
      width: 70px;
      min-width: 0;
      color: #9aa9bd;
      font-size: 9px;
      line-height: 1.4;
      text-align: right;
      white-space: nowrap;
    }

    .panel-link {
      color: var(--blue);
      font-size: 10px;
      font-weight: 700;
    }

    /* QUICK LINKS */
    .quick-links {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 30px;
    }

    .quick-link {
      display: flex;
      align-items: center;
      gap: 13px;
      padding: 17px;
      border: 1px solid var(--line);
      border-radius: 14px;
      background: #fff;
      color: inherit;
      transition: 0.2s ease;
    }

    .quick-link:hover {
      border-color: #bfd9ff;
      background: #fbfdff;
      transform: translateY(-2px);
    }

    .quick-link-icon {
      display: grid;
      width: 40px;
      height: 40px;
      flex-shrink: 0;
      place-items: center;
      border-radius: 12px;
      background: #eaf3ff;
      color: var(--blue);
      font-size: 18px;
    }

    .quick-link strong {
      display: block;
      color: var(--navy);
      font-size: 11px;
    }

    .quick-link small {
      display: block;
      margin-top: 5px;
      color: var(--muted);
      font-size: 9px;
      line-height: 1.5;
    }

    .page-footer {
      display: flex;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: auto;
      padding: 19px 30px;
      border-top: 1px solid var(--line);
      background: #fff;
      color: #92a1b8;
      font-size: 10px;
    }

    /* RESPONSIVE */
    @media (max-width: 1200px) {
      .dashboard-content { padding-right: 22px; padding-left: 22px; }
      .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      .dashboard-grid { grid-template-columns: 1fr; }
      .welcome-banner { min-height: 140px; }
    }

    @media (max-width: 760px) {
      .admin-sidebar {
        transform: translateX(-105%);
        transition: transform .25s ease;
        box-shadow: 10px 0 35px rgba(27, 72, 135, .12);
      }

      .admin-sidebar.sidebar-open {
        transform: translateX(0);
      }

      .admin-main { margin-left: 0; }

      .admin-topbar {
        min-height: 64px;
        padding: 10px 15px;
      }

      .mobile-menu-button { display: grid; place-items: center; }

      .topbar-title { flex: 1; }

      .account-copy { display: none; }

      .dashboard-content { padding: 22px 15px 0; }

      .page-intro h1 { font-size: 25px; }

      .welcome-banner { padding: 22px; }

      .banner-robot { width: 70px; height: 65px; border-radius: 22px; }

      .robot-eyes { gap: 13px; }

      .robot-eyes span { width: 10px; height: 17px; }

      .quick-links { grid-template-columns: 1fr; }

      .page-footer { padding: 17px 15px; }
    }

    @media (max-width: 460px) {
      .stats-grid { gap: 10px; }
      .stat-card { padding: 14px; }
      .stat-card h3 { font-size: 25px; }
      .stat-card .stat-name { font-size: 10px; }
      .stat-card .stat-note { font-size: 9px; }
      .stat-tag { font-size: 8px; padding: 4px 6px; }
      .welcome-banner { min-height: 135px; padding: 18px; }
      .welcome-copy h2 { font-size: 19px; }
      .welcome-copy p { font-size: 10px; }
      .banner-robot { display: none; }
      .dashboard-panel { padding: 16px; }
      .activity-item { grid-template-columns: 34px minmax(0, 1fr) 62px; gap: 8px; }
      .activity-icon { width: 34px; height: 34px; }
      .activity-time { width: 62px; font-size: 8px; }
      .chart-legend { flex-direction: column; gap: 6px; }
      .date-chip { font-size: 9px; }
    }

    /* Show full Recent Activities information */
.activity-item {
    height: auto !important;
    min-height: 70px;
    align-items: start !important;
    overflow: visible !important;
}

.activity-copy {
    min-width: 0 !important;
    overflow: visible !important;
    height: auto !important;
}

.activity-copy small,
.activity-copy p,
.activity-copy .activity-description {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    height: auto !important;
    max-height: none !important;
    white-space: normal !important;
    overflow: visible !important;
    text-overflow: clip !important;
    overflow-wrap: anywhere !important;
    word-break: normal !important;
    -webkit-line-clamp: unset !important;
    -webkit-box-orient: initial !important;
    line-height: 1.6 !important;
}
  
/* ONLINE RECORDING — VIBRANT CARD DESIGN */
.page-intro{align-items:center;margin-bottom:22px}
.page-eyebrow{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:30px;background:#e8f2ff;color:#2878f5}
.page-intro h1{font-size:29px;letter-spacing:-.9px}
.page-action{display:flex;align-items:center;gap:10px}
.primary-btn{display:inline-flex;align-items:center;gap:8px;border:0;border-radius:11px;background:linear-gradient(135deg,#2878f5,#4d9bff);color:#fff;padding:13px 18px;font-size:11px;font-weight:800;box-shadow:0 8px 18px rgba(40,120,245,.23);cursor:pointer;transition:.2s}
.primary-btn:hover{transform:translateY(-2px);box-shadow:0 11px 22px rgba(40,120,245,.3)}
.recording-hero{position:relative;display:flex;align-items:center;justify-content:space-between;gap:20px;overflow:hidden;margin:0 0 20px;padding:23px 27px;border-radius:18px;background:linear-gradient(112deg,#1e6df0 0%,#438ff8 55%,#72c9f4 100%);color:#fff;box-shadow:0 12px 25px rgba(40,120,245,.13)}
.recording-hero:before,.recording-hero:after{content:"";position:absolute;border:1px solid rgba(255,255,255,.18);border-radius:50%}
.recording-hero:before{width:210px;height:210px;right:110px;top:-130px}.recording-hero:after{width:150px;height:150px;right:35px;bottom:-110px}
.hero-copy{position:relative;z-index:1;max-width:650px}.hero-kicker{display:inline-block;margin-bottom:9px;padding:6px 10px;border:1px solid rgba(255,255,255,.5);border-radius:20px;background:rgba(255,255,255,.2);color:#fff!important;font-size:9px;font-weight:800;letter-spacing:1.2px}
.hero-copy h2{margin:0!important;color:#fff!important;font-size:20px;font-weight:800;letter-spacing:-.3px;text-shadow:0 1px 3px rgba(10,45,100,.25)}.hero-copy p{margin:8px 0 0;color:rgba(255,255,255,.88);font-size:11px;line-height:1.7}
.hero-art{position:relative;z-index:1;display:grid;place-items:center;width:75px;height:75px;flex-shrink:0;border:1px solid rgba(255,255,255,.5);border-radius:22px;background:rgba(255,255,255,.2);font-size:34px;box-shadow:inset 0 1px 0 rgba(255,255,255,.3)}
.recording-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:0 0 22px}
.recording-stat{position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:126px;padding:20px 22px;border:1px solid var(--line);border-radius:16px;background:#fff;box-shadow:0 6px 18px rgba(37,86,153,.045)}
.recording-stat:after{content:"";position:absolute;width:105px;height:105px;right:-40px;bottom:-58px;border-radius:50%;background:var(--stat-tint,#eaf2ff)}
.recording-stat.blue{--stat-tint:#e5efff}.recording-stat.cyan{--stat-tint:#e0f8ff}
.stat-copy{position:relative;z-index:1}.recording-stat-top{color:var(--muted);font-size:11px;font-weight:700}.recording-stat h3{margin:11px 0 4px;color:var(--navy);font-size:31px;font-weight:800;line-height:1}.recording-stat small{color:#8b9db6;font-size:10px}
.recording-stat-icon{position:relative;z-index:1;display:grid;width:49px;height:49px;place-items:center;border-radius:15px;background:#e8f1ff;color:#2878f5;font-size:22px}.recording-stat.cyan .recording-stat-icon{background:#e2f8ff;color:#13a3d3}
.recording-toolbar{display:flex;align-items:center;gap:10px;margin:0 0 16px}.recording-search{position:relative;flex:1}.recording-search span{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#8b9ab1;font-size:16px}.recording-search input,.recording-filter{height:43px;border:1px solid var(--line);border-radius:10px;background:#fff;color:#526985;font-size:11px;outline:none}.recording-search input{width:100%;padding:0 13px 0 39px}.recording-filter{min-width:155px;padding:0 12px}.recording-search input:focus,.recording-filter:focus{border-color:#8db6ff;box-shadow:0 0 0 3px #2878f510}
.recording-section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:22px 0 13px}.recording-section-head h2{margin:0;color:var(--navy);font-size:16px;font-weight:800}.recording-section-head p{margin:5px 0 0;color:var(--muted);font-size:10px}.recording-count{padding:7px 11px;border-radius:20px;background:#eaf2ff;color:#2878f5;font-size:10px;font-weight:800;white-space:nowrap}
.recording-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px;margin-bottom:28px}.recording-card{overflow:hidden;min-width:0;border:1px solid var(--line);border-radius:16px;background:#fff;box-shadow:0 5px 17px rgba(37,86,153,.04);transition:transform .2s,box-shadow .2s}.recording-card:hover{transform:translateY(-3px);box-shadow:0 12px 25px rgba(37,86,153,.1)}
.recording-thumb{position:relative;display:grid;place-items:center;height:145px;overflow:hidden;background:linear-gradient(135deg,#dceaff,#a8d6ff 55%,#d9f5ff)}.recording-thumb:before,.recording-thumb:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.3)}.recording-thumb:before{width:180px;height:180px;left:-45px;top:-105px}.recording-thumb:after{width:130px;height:130px;right:-25px;bottom:-75px}.thumb-play{position:relative;z-index:1;display:grid;place-items:center;width:55px;height:55px;padding-left:3px;border:1px solid rgba(255,255,255,.75);border-radius:50%;background:rgba(255,255,255,.82);color:#2878f5;font-size:22px;box-shadow:0 8px 18px rgba(31,94,171,.15)}.thumb-label{position:absolute;left:13px;top:12px;z-index:1;padding:6px 9px;border-radius:20px;background:rgba(255,255,255,.82);color:#2878f5;font-size:9px;font-weight:800;letter-spacing:.4px}
.recording-card-body{padding:15px}.recording-card-title{margin:0;color:var(--navy);font-size:13px;font-weight:800;line-height:1.5;overflow-wrap:anywhere}.recording-card-meta{display:grid;gap:8px;margin:12px 0;color:#7185a1;font-size:10px}.recording-card-meta span{display:flex;align-items:center;gap:7px}.recording-card-meta b{color:#426080;font-weight:700}.recording-card-footer{display:flex;align-items:center;justify-content:space-between;gap:8px;padding-top:12px;border-top:1px solid #edf2fa}.recording-actions{display:flex;gap:6px}.class-pill{display:inline-block;padding:6px 9px;border-radius:20px;background:#eaf3ff;color:#2871e4;font-size:9px;font-weight:800}.recording-link{color:#2878f5;font-size:10px;font-weight:800}.small-btn{padding:7px 9px;border:1px solid var(--line);border-radius:8px;background:#fff;color:#60738f;font-size:10px;font-weight:700;cursor:pointer}.small-btn.delete{border-color:#f4d9dc;color:#d64c5b}
.empty-state{position:relative;overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:265px;padding:30px 20px;border:1px dashed #b9d4f7;border-radius:17px;background:radial-gradient(circle at 15% 10%,#eef6ff 0,transparent 34%),radial-gradient(circle at 90% 85%,#e8faff 0,transparent 32%),#fff;text-align:center}.empty-illustration{display:grid;place-items:center;width:76px;height:76px;margin-bottom:15px;border-radius:24px;background:linear-gradient(145deg,#e2efff,#dff8ff);color:#2878f5;font-size:31px;box-shadow:0 8px 20px rgba(40,120,245,.1)}.empty-state h3{margin:0;color:var(--navy);font-size:15px}.empty-state p{max-width:350px;margin:7px 0 16px;color:#8294ad;font-size:10px;line-height:1.7}.empty-add{border:0;border-radius:9px;background:#e8f2ff;color:#2878f5;padding:10px 14px;font-size:10px;font-weight:800;cursor:pointer}
.alert{margin-bottom:18px;padding:12px 15px;border-radius:10px;font-size:11px}.alert.success{background:#eaf8f1;color:#168257}.alert.error{background:#fff0f0;color:#c23e4b}
.modal-backdrop{display:none!important;position:fixed!important;inset:0!important;z-index:9999!important;align-items:center!important;justify-content:center!important;padding:18px!important;background:rgba(16,41,76,.55)!important}.modal-backdrop.show{display:flex!important}.recording-modal-card{position:relative!important;inset:auto!important;transform:none!important;display:block!important;width:min(620px,calc(100vw - 36px))!important;max-width:620px!important;max-height:90vh!important;overflow:auto!important;margin:0!important;padding:24px!important;border:1px solid var(--line)!important;border-radius:16px!important;background:#fff!important;box-shadow:0 20px 60px rgba(12,36,68,.25)!important}
.modal-heading{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}.modal-heading h2{margin:0;color:var(--navy);font-size:16px}.modal-close{width:32px;height:32px;border:0;border-radius:9px;background:#f0f6ff;color:#60738f;cursor:pointer}
.recording-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.recording-field{display:flex;flex-direction:column;gap:7px}.recording-field.full{grid-column:1/-1}.recording-field label{color:#526985;font-size:10px;font-weight:700}.recording-field input,.recording-field select{width:100%;padding:11px 12px;border:1px solid #dce7f5;border-radius:9px;background:#fff;color:var(--navy);font:inherit;font-size:11px;outline:none}.recording-field input:focus,.recording-field select:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(40,120,245,.1)}.modal-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:20px}.secondary-btn{padding:11px 15px;border:1px solid var(--line);border-radius:9px;background:#fff;color:#60738f;font-size:10px;font-weight:700;cursor:pointer}
@media(max-width:1050px){.recording-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.recording-stats{grid-template-columns:1fr 1fr}.recording-grid{grid-template-columns:1fr}.recording-form-grid{grid-template-columns:1fr}.recording-field.full{grid-column:auto}.recording-toolbar{flex-wrap:wrap}.recording-search{flex-basis:100%}.recording-filter{flex:1}.recording-hero{padding:20px}.hero-art{width:60px;height:60px;font-size:27px}}
@media(max-width:460px){.recording-stats{gap:10px}.recording-stat{padding:14px}.recording-stat h3{font-size:25px}.hero-art{display:none}.recording-stat-icon{width:40px;height:40px}}


/* STUDENTS PAGE TOPBAR STANDARD */
.admin-topbar {
    position: sticky;
    top: 0;
    z-index: 50;
    height: 72px;
    padding: 0 30px;
    background: rgba(255,255,255,.96);
    border-bottom: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    align-items: center;
    backdrop-filter: blur(12px);
}
.topbar-left { display:flex; align-items:center; gap:12px; }
.topbar-page {
    display:flex;
    flex-direction:column;
    gap:4px;
    color:var(--navy);
    font-size:16px;
    line-height:1.2;
    font-weight:800;
}
.topbar-page span {
    color:var(--muted);
    font-size:10px;
    line-height:1.4;
    font-weight:400;
}
.admin-topbar .topbar-right { display:flex; align-items:center; gap:13px; }
.admin-topbar .icon-button {
    position:relative;
    width:39px;
    height:39px;
    border:1px solid var(--line);
    border-radius:12px;
    background:#fff;
    color:var(--blue);
    font-size:17px;
    cursor:pointer;
}
.admin-topbar .icon-button:hover { background:#f3f8ff; border-color:#cbdcf5; }
.admin-topbar .notification-dot {
    position:absolute;
    width:7px;
    height:7px;
    background:#ff8292;
    border-radius:50%;
    top:7px;
    right:7px;
    border:1px solid #fff;
}
.admin-profile { display:flex; align-items:center; gap:10px; }
.admin-avatar {
    width:39px;
    height:39px;
    border-radius:50%;
    background:linear-gradient(145deg,#55baff,#2870f4);
    color:#fff;
    display:grid;
    place-items:center;
    font-weight:800;
    font-size:13px;
    flex-shrink:0;
}
.admin-name { display:block; font-size:11px; font-weight:700; color:var(--navy); }
.admin-role { display:block; font-size:10px; color:var(--muted); margin-top:4px; }
.admin-topbar .mobile-menu {
    display:none;
    width:38px;
    height:38px;
    border:1px solid var(--line);
    border-radius:10px;
    background:#fff;
    color:var(--blue);
    font-size:19px;
    cursor:pointer;
    flex-shrink:0;
}
@media (max-width:900px) {
    .admin-topbar { height:66px; }
    .admin-topbar .mobile-menu { display:grid; place-items:center; }
}
@media (max-width:650px) {
    .admin-topbar { padding:0 14px; }
    .admin-topbar .topbar-right { gap:9px; }
    .admin-profile > div:last-child { display:none; }
}


/* PAGE HEADER — MATCH STUDENTS PAGE */
.dashboard-content{max-width:1700px;padding:24px 30px 35px}
.page-intro{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:18px;margin:0 0 19px}
.page-eyebrow{display:inline-flex;align-items:center;justify-content:center;margin:0 0 9px;padding:13px 20px;border:0;border-radius:999px;background:#fff;color:var(--blue);font-size:11px;font-weight:800;letter-spacing:1.6px;line-height:1.4;white-space:nowrap}
.page-intro h1{margin:0;color:var(--navy);font-size:27px;font-weight:800;letter-spacing:-.8px}
.page-intro p.description{max-width:none;margin:8px 0 0;color:var(--muted);font-size:12px;line-height:1.7}
@media(max-width:760px){.dashboard-content{padding:21px 14px 28px}.page-intro{align-items:flex-start;margin-bottom:19px}.page-intro h1{font-size:23px}}

</style></head>
<body class="app-body"><div class="admin-layout">
<aside class="admin-sidebar" id="sidebar"><a class="admin-brand" href="dashboard.php"><img src="assets/images/jazro-logo.png" alt="JAZRO Robotic Academy"><span>ADMIN PORTAL</span></a><p class="nav-caption">MAIN MENU</p><?php include __DIR__ . '/learning_activities_menu.php'; ?><div class="sidebar-bottom"><a class="logout-link" href="recordings.php?logout=1"><span class="nav-icon">↪</span> Log Out</a><small>JAZRO ROBOTIC ACADEMY · 2026</small></div></aside>
<main class="admin-main"><header class="admin-topbar">
    <div class="topbar-left">
        <button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" type="button">☰</button>
        <div class="topbar-page">
            Online Recording
            <span>Manage Online Class Recordings</span>
        </div>
    </div>
    <div class="topbar-right">
        <button class="icon-button" type="button" aria-label="Notifications">♧<span class="notification-dot"></span></button>
        <div class="admin-profile">
            <div class="admin-avatar">A</div>
            <div><div class="admin-name">Admin</div><div class="admin-role">Administrator</div></div>
        </div>
    </div>
</header>
<div class="dashboard-content">
<section class="page-intro"><div><p class="page-eyebrow">CLASS MANAGEMENT</p><h1>Online Recording</h1><p class="description">Manage and share recordings from online class sessions.</p></div><button class="primary-btn" id="openAddModal">＋ Add Recording</button></section>
<?php if($message!==''): ?><div class="alert <?= e($messageType) ?>"><?= e($message) ?></div><?php endif; ?>
<section class="recording-hero"><div class="hero-copy"><span class="hero-kicker">JAZRO ONLINE LEARNING</span><h2>Keep every online lesson within reach.</h2><p>Organise class recordings in one place and make it easier to revisit important learning moments.</p></div><div class="hero-art" aria-hidden="true">▶</div></section>
<section class="recording-stats"><article class="recording-stat blue"><div class="stat-copy"><div class="recording-stat-top">Total Recordings</div><h3><?= number_format(count($recordings)) ?></h3><small>Saved online class recordings</small></div><div class="recording-stat-icon">▶</div></article><article class="recording-stat cyan"><div class="stat-copy"><div class="recording-stat-top">Active Online Classes</div><h3><?= number_format(count($onlineClasses)) ?></h3><small>Online classes available for recording</small></div><div class="recording-stat-icon">▦</div></article></section>
<div class="recording-section-head"><div><h2>Recording Library</h2><p>Browse recordings from your online class sessions.</p></div><span class="recording-count" id="recordingCount"><?= count($recordings) ?> recordings</span></div>
<div class="recording-toolbar"><label class="recording-search"><span>⌕</span><input type="search" id="recordingSearch" placeholder="Search recording title or class..." autocomplete="off"></label><select class="recording-filter" id="classFilter"><option value="">All Online Classes</option><?php foreach($onlineClasses as $c): ?><option value="<?= e($c['class_code']) ?>"><?= e($c['class_code']) ?></option><?php endforeach; ?></select></div>
<?php if(!$recordings): ?><div class="empty-state"><div class="empty-illustration">▶</div><h3>Your recording library is ready!</h3><p>There are no recordings here yet. Add a recording link from an online class session and it will appear in this library.</p><button type="button" class="empty-add" id="emptyAddRecording">＋ Add First Recording</button></div><?php else: ?>
<div class="recording-grid" id="recordingGrid">
<?php foreach($recordings as $r): ?><article class="recording-card" data-search="<?= e(strtolower($r['title'].' '.$r['class_code'].' '.$r['class_name'].' '.$r['topic'])) ?>" data-class="<?= e($r['class_code']) ?>"><div class="recording-thumb"><span class="thumb-label">ONLINE CLASS</span><a class="thumb-play" href="<?= e($r['recording_url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Play recording">▶</a></div><div class="recording-card-body"><h3 class="recording-card-title"><?= e($r['title']) ?></h3><div class="recording-card-meta"><span>▦ <b><?= e($r['class_code']) ?></b> · <?= e($r['class_name']) ?></span><span>◷ <?= e($r['date']?:$r['session_date']) ?></span><span>▤ <?= e($r['topic']?:'Class Session') ?></span></div><div class="recording-card-footer"><a class="recording-link" href="<?= e($r['recording_url']) ?>" target="_blank" rel="noopener noreferrer">Watch recording ↗</a><div class="recording-actions"><button type="button" class="small-btn edit-recording" data-recording='<?= e(json_encode($r,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)) ?>'>Edit</button><form method="post" onsubmit="return confirm('Delete this recording link?');"><input type="hidden" name="action" value="delete_recording"><input type="hidden" name="recording_id" value="<?= (int)$r['recording_id'] ?>"><button class="small-btn delete" type="submit">Delete</button></form></div></div></div></article><?php endforeach; ?>
</div><div class="empty-state" id="noSearchResults" style="display:none;min-height:180px"><div class="empty-illustration">⌕</div><h3>No matching recordings</h3><p>Try another title or choose a different online class.</p></div>
<?php endif; ?></div>
<footer class="page-footer"><span>© 2026 JAZRO Robotic Academy</span><span>Empowering Young Innovators</span></footer></main></div>
<div class="modal-backdrop" id="recordingModal" role="dialog" aria-modal="true" aria-labelledby="modalHeading"><div class="recording-modal-card"><div class="modal-heading"><h2 id="modalHeading">Add New Recording</h2><button type="button" class="modal-close" id="closeModal">✕</button></div><form method="post" id="recordingForm"><input type="hidden" name="action" value="save_recording"><input type="hidden" name="recording_id" id="recordingId"><div class="recording-form-grid"><div class="recording-field full"><label for="classSelect">Online Class *</label><select id="classSelect" required><option value="">Select online class</option><?php foreach($onlineClasses as $c): ?><option value="<?= (int)$c['class_id'] ?>"><?= e($c['class_code'].' - '.$c['class_name']) ?></option><?php endforeach; ?></select></div><div class="recording-field full"><label for="sessionSelect">Class Session *</label><select name="session_id" id="sessionSelect" required disabled><option value="">Select class first</option></select></div><div class="recording-field full"><label for="recordingTitle">Recording Title *</label><input type="text" name="title" id="recordingTitle" maxlength="200" placeholder="e.g. Robotics Class Recording" required></div><div class="recording-field full"><label for="recordingUrl">Recording URL *</label><input type="url" name="recording_url" id="recordingUrl" maxlength="500" placeholder="https://..." required></div><div class="recording-field"><label for="recordingDate">Recording Date</label><input type="date" name="date" id="recordingDate"></div></div><div class="modal-actions"><button type="button" class="secondary-btn" id="cancelModal">Cancel</button><button type="submit" class="primary-btn">Save Recording</button></div></form></div></div>
<script src="assets/js/app.js"></script><script>
const sessions=<?= json_encode($onlineSessions,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;const modal=document.getElementById('recordingModal'),form=document.getElementById('recordingForm'),classSelect=document.getElementById('classSelect'),sessionSelect=document.getElementById('sessionSelect');
function refreshSessions(selected=''){const cid=classSelect.value;sessionSelect.innerHTML='<option value="">Select class session</option>';const found=sessions.filter(s=>String(s.class_id)===String(cid));found.forEach(s=>{const o=document.createElement('option');o.value=s.session_id;o.textContent=s.session_date+(s.topic?' — '+s.topic:'');if(String(s.session_id)===String(selected))o.selected=true;sessionSelect.appendChild(o)});sessionSelect.disabled=!cid||!found.length;if(cid&&!found.length)sessionSelect.innerHTML='<option value="">No sessions available for this class</option>'}
function openModal(r=null){form.reset();document.getElementById('recordingId').value='';document.getElementById('modalHeading').textContent=r?'Edit Recording':'Add New Recording';classSelect.value=r?r.class_id:'';refreshSessions(r?r.session_id:'');if(r){document.getElementById('recordingId').value=r.recording_id;document.getElementById('recordingTitle').value=r.title||'';document.getElementById('recordingUrl').value=r.recording_url||'';document.getElementById('recordingDate').value=r.date||''}modal.classList.add('show')}
function closeModal(){modal.classList.remove('show')}document.getElementById('openAddModal').addEventListener('click',()=>openModal());document.getElementById('emptyAddRecording')?.addEventListener('click',()=>openModal());document.getElementById('closeModal').addEventListener('click',closeModal);document.getElementById('cancelModal').addEventListener('click',closeModal);modal.addEventListener('click',e=>{if(e.target===modal)closeModal()});classSelect.addEventListener('change',()=>refreshSessions());document.querySelectorAll('.edit-recording').forEach(b=>b.addEventListener('click',()=>{try{openModal(JSON.parse(b.dataset.recording))}catch(e){alert('Unable to open this recording.')}}));document.addEventListener('DOMContentLoaded',()=>{const side=document.getElementById('sidebar');document.getElementById('mobileMenu')?.addEventListener('click',()=>side?.classList.toggle('sidebar-open'));document.getElementById('notificationButton')?.addEventListener('click',()=>alert('There are no new notifications.'))});
const searchBox=document.getElementById('recordingSearch'),classFilter=document.getElementById('classFilter');function filterRecordings(){const q=(searchBox?.value||'').toLowerCase().trim(),c=classFilter?.value||'';let visible=0;document.querySelectorAll('.recording-card').forEach(card=>{const show=card.dataset.search.includes(q)&&(!c||card.dataset.class===c);card.style.display=show?'':'none';if(show)visible++;});const count=document.getElementById('recordingCount');if(count)count.textContent=visible+' recording'+(visible===1?'':'s');const empty=document.getElementById('noSearchResults');if(empty)empty.style.display=visible===0?'flex':'none';}
searchBox?.addEventListener('input',filterRecordings);classFilter?.addEventListener('change',filterRecordings);
</script></body></html>
