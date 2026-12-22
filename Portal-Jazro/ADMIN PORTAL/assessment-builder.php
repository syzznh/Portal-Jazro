<?php
session_start();
if (!isset($_SESSION['user_id']) || !in_array(strtoupper((string)($_SESSION['role'] ?? '')), ['ADMIN','ADMINISTRATOR'], true)) { header('Location: index.php'); exit; }
require_once 'db.php';
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
$adminName = trim((string)($_SESSION['username'] ?? 'Admin User')); $adminId = 0;
$st=$pdo->prepare('SELECT admin_id, admin_name FROM admin WHERE user_id=? LIMIT 1'); $st->execute([$_SESSION['user_id']]); $ap=$st->fetch(PDO::FETCH_ASSOC);
if($ap){$adminId=(int)$ap['admin_id']; if(!empty($ap['admin_name'])) $adminName=$ap['admin_name'];}
if($adminId<1){http_response_code(403); exit('Admin profile not found.');}
$avatarInitial=strtoupper(substr($adminName ?: 'A',0,1));
if(empty($_SESSION['csrf_assessment'])) $_SESSION['csrf_assessment']=bin2hex(random_bytes(32));
function verify_assessment_csrf(): void { if(!hash_equals($_SESSION['csrf_assessment']??'',$_POST['csrf']??'')){http_response_code(400);exit('Invalid request token. Refresh and try again.');} }
function assessment_shell_start(string $title,string $subtitle,string $name,string $initial): void { ?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($title) ?> | JAZRO Admin</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css"><style>
/* Shared JAZRO Admin Portal layout — matched to recordings.php */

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

/* Assessment page styles */

.assessment-content{padding:28px 32px 40px}.assessment-intro{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:24px}.assessment-intro h1{margin:4px 0 8px;font-size:27px;color:#17345c}.assessment-intro p{margin:0;color:#75859c}.eyebrow{font-size:11px;letter-spacing:1.5px;font-weight:800;color:#3981e8}.a-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:9px;padding:11px 16px;background:#2878f5;color:#fff;text-decoration:none;font-weight:700;cursor:pointer}.a-btn.secondary{background:#eaf2ff;color:#2769c8}.a-btn.danger{background:#fff0f0;color:#c34242}.a-card{background:#fff;border:1px solid #e6edf7;border-radius:15px;padding:22px;box-shadow:0 5px 20px rgba(31,71,125,.045);margin-bottom:18px}.a-table-wrap{overflow-x:auto}.a-table{width:100%;border-collapse:collapse}.a-table th,.a-table td{text-align:left;padding:14px 12px;border-bottom:1px solid #edf1f7;font-size:13px}.a-table th{color:#75859c;font-size:11px;text-transform:uppercase;letter-spacing:.6px}.a-table td{color:#344967}.a-table tr:last-child td{border-bottom:0}.a-pill{display:inline-block;border-radius:20px;padding:5px 10px;font-size:10px;font-weight:800;background:#fff4dc;color:#9b6a12}.a-pill.published{background:#e6f7ef;color:#208354}.a-alert{padding:13px 16px;border-radius:10px;background:#eaf7ef;color:#23764a;margin-bottom:18px}.a-alert.error{background:#fff0f0;color:#b33b3b}.a-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.a-field{display:flex;flex-direction:column;gap:7px}.a-field.full{grid-column:1/-1}.a-field label{font-size:12px;font-weight:700;color:#425775}.a-field input,.a-field select,.a-field textarea{width:100%;box-sizing:border-box;border:1px solid #dce5f1;border-radius:9px;padding:11px 12px;font:inherit;color:#263d5d;background:#fff}.a-field textarea{min-height:90px;resize:vertical}.a-question{border:1px solid #e3ebf6;border-radius:13px;padding:18px;margin:16px 0}.a-question-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}.a-option-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.a-option{display:grid;grid-template-columns:26px 1fr 20px;align-items:center;gap:8px}.a-option input[type=text]{min-width:0}.a-option input[type=radio]{width:auto}.a-help{font-size:12px;color:#8291a7}.a-toolbar{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}.a-search{max-width:340px;width:100%;padding:11px 13px;border:1px solid #dce5f1;border-radius:9px}.a-student-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;max-height:430px;overflow:auto}.a-student{display:flex;gap:10px;align-items:center;padding:11px;border:1px solid #e8eef6;border-radius:9px;font-size:13px}.a-student small{display:block;color:#8291a7}.assessment-backbar{position:sticky;top:0;z-index:80;display:flex;align-items:center;justify-content:space-between;gap:12px;margin:-8px 0 18px;padding:12px 14px;border:1px solid #e3ecfa;border-radius:12px;background:rgba(255,255,255,.96);box-shadow:0 5px 16px rgba(31,71,125,.07);backdrop-filter:blur(10px)}.assessment-backbar .a-back{display:inline-flex;align-items:center;min-height:22px}.a-back{color:#3979d4;text-decoration:none;font-weight:700;font-size:13px}.page-footer{display:flex;justify-content:space-between;padding:18px 32px;color:#91a0b5;font-size:11px}.dashboard-content{min-height:calc(100vh - 160px)}@media(max-width:760px){.assessment-content{padding:20px 15px}.assessment-intro{align-items:flex-start;flex-direction:column}.a-grid,.a-option-grid,.a-student-list{grid-template-columns:1fr}.page-footer{padding:18px 15px;gap:8px;flex-wrap:wrap}}
</style></head><body class="app-body"><div class="admin-layout"><aside class="admin-sidebar" id="sidebar"><a class="admin-brand" href="dashboard.php"><img src="assets/images/jazro-logo.png" alt="JAZRO"><span>ADMIN PORTAL</span></a><p class="nav-caption">MAIN MENU</p><?php include __DIR__.'/learning_activities_menu.php'; ?><div class="sidebar-bottom"><a class="logout-link" href="assessments.php?logout=1"><span class="nav-icon">↪</span> Log Out</a><small>JAZRO ROBOTIC ACADEMY · 2026</small></div></aside><main class="admin-main"><header class="admin-topbar"><button class="mobile-menu-button" id="mobileMenu" aria-label="Open menu">☰</button><div class="topbar-title"><strong><?= e($title) ?></strong><small><?= e($subtitle) ?></small></div><div class="topbar-right"><div class="account-avatar"><?= e($initial) ?></div><div class="account-copy"><strong><?= e($name) ?></strong><small>Administrator</small></div></div></header><?php }
function assessment_shell_end(): void { ?><footer class="page-footer"><span>© 2026 JAZRO Robotic Academy</span><span>Empowering Young Innovators</span></footer></main></div><script src="assets/js/app.js"></script><script>document.getElementById('mobileMenu')?.addEventListener('click',()=>document.getElementById('sidebar')?.classList.toggle('sidebar-open'));</script></body></html><?php }
?>
<?php
$id=(int)($_GET['id']??0);$q=$pdo->prepare("SELECT a.*,m.module_name FROM assessment a JOIN module m ON m.module_id=a.module_id WHERE a.assessment_id=? AND UPPER(m.module_code) LIKE '%-REV'");$q->execute([$id]);$assessment=$q->fetch(PDO::FETCH_ASSOC);if(!$assessment){http_response_code(404);exit('Assessment not found or this assessment is not linked to a Revision module.');}
$err='';$success='';$hasResults=$pdo->prepare('SELECT COUNT(*) FROM result_assessment WHERE assessment_id=?');$hasResults->execute([$id]);$locked=(int)$hasResults->fetchColumn()>0;
if($_SERVER['REQUEST_METHOD']==='POST'){verify_assessment_csrf();$action=$_POST['action']??'';if($locked){$err='This assessment has student attempts/results. Editing questions is locked to protect existing results.';}else{$title=trim($_POST['title']??'');$desc=trim($_POST['description']??'');$date=trim($_POST['date']??'');$texts=$_POST['question_text']??[];$marks=$_POST['marks']??[];$opts=$_POST['options']??[];$correct=$_POST['correct']??[];$existingImages=$_POST['existing_image']??[];$imageFiles=$_FILES['question_image']??null;
if($title==='')$err='Assessment title is required.';elseif(count($texts)<1)$err='Add at least one question.';else{$total=0;foreach($texts as $i=>$t){if(trim($t)===''){$err='Every question must have question text.';break;}if(!isset($opts[$i])||count(array_filter($opts[$i],fn($v)=>trim($v)!==''))!==4){$err='Each question must have four answer options.';break;}if(!isset($correct[$i])||!in_array($correct[$i],['A','B','C','D'],true)){$err='Select one correct answer for every question.';break;}$mk=(float)($marks[$i]??0);if($mk<=0){$err='Question marks must be greater than zero.';break;}$total+=$mk;}}
if(!$err){try{$pdo->beginTransaction();$u=$pdo->prepare('UPDATE assessment SET title=?,description=?,total_marks=?,date=? WHERE assessment_id=?');$u->execute([$title,$desc?:null,$total,$date?:null,$id]);$old=$pdo->prepare('SELECT question_id FROM assessment_question WHERE assessment_id=?');$old->execute([$id]);$oldIds=$old->fetchAll(PDO::FETCH_COLUMN);if($oldIds){$in=implode(',',array_fill(0,count($oldIds),'?'));$pdo->prepare("DELETE FROM assessment_question_image WHERE question_id IN($in)")->execute($oldIds);$pdo->prepare("DELETE FROM assessment_option WHERE question_id IN($in)")->execute($oldIds);$pdo->prepare("DELETE FROM student_answer WHERE question_id IN($in)")->execute($oldIds);}$pdo->prepare('DELETE FROM assessment_question WHERE assessment_id=?')->execute([$id]);$qi=$pdo->prepare('INSERT INTO assessment_question(assessment_id,question_text,marks,question_order) VALUES(?,?,?,?)');$oi=$pdo->prepare('INSERT INTO assessment_option(question_id,option_label,option_text,is_correct) VALUES(?,?,?,?)');$ii=$pdo->prepare('INSERT INTO assessment_question_image(question_id,image_path,alt_text,display_order) VALUES(?,?,?,1)');$uploadDir=__DIR__.'/uploads/assessment/';if(!is_dir($uploadDir)&&!mkdir($uploadDir,0775,true)&&!is_dir($uploadDir))throw new RuntimeException('Unable to create uploads/assessment folder.');foreach($texts as $i=>$t){$qi->execute([$id,trim($t),(float)$marks[$i],$i+1]);$qid=(int)$pdo->lastInsertId();foreach(['A','B','C','D'] as $label)$oi->execute([$qid,$label,trim($opts[$i][$label]??''),$correct[$i]===$label?1:0]);$savedImage=trim((string)($existingImages[$i]??''));if(isset($imageFiles['error'][$i])&&$imageFiles['error'][$i]===UPLOAD_ERR_OK){if($imageFiles['size'][$i]>3*1024*1024)throw new RuntimeException('Question image must be 3MB or smaller.');$tmp=$imageFiles['tmp_name'][$i];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext)throw new RuntimeException('Only JPG, PNG or WEBP question images are allowed.');$filename=bin2hex(random_bytes(16)).'.'.$ext;if(!move_uploaded_file($tmp,$uploadDir.$filename))throw new RuntimeException('Unable to save question image.');$savedImage='uploads/assessment/'.$filename;}if($savedImage!=='')$ii->execute([$qid,$savedImage,'Question '.($i+1)]);}$status=$action==='publish'?'PUBLISHED':'DRAFT';$pdo->prepare('UPDATE assessment SET status=? WHERE assessment_id=?')->execute([$status,$id]);$pdo->commit();header('Location: assessment-builder.php?id='.$id.'&saved=1');exit;}catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$err=$ex->getMessage();}}}}
$q=$pdo->prepare('SELECT q.*,i.image_path FROM assessment_question q LEFT JOIN assessment_question_image i ON i.question_id=q.question_id WHERE q.assessment_id=? ORDER BY q.question_order');$q->execute([$id]);$questions=$q->fetchAll(PDO::FETCH_ASSOC);foreach($questions as &$question){$o=$pdo->prepare('SELECT option_label,option_text,is_correct FROM assessment_option WHERE question_id=? ORDER BY FIELD(option_label,"A","B","C","D")');$o->execute([$question['question_id']]);$question['options']=$o->fetchAll(PDO::FETCH_ASSOC);}unset($question);
if(isset($_GET['saved']))$success='Assessment saved successfully.';
assessment_shell_start('Assessment Builder','Build and publish MCQ questions',$adminName,$avatarInitial); ?>
<div class="assessment-content"><nav class="assessment-backbar"><a class="a-back" href="assessments.php">← Back to Assessments</a><a class="a-back" href="assessment-access.php?id=<?=$id?>">Manage Student Access →</a></nav><section class="assessment-intro"><div><div class="eyebrow">ASSESSMENT BUILDER</div><h1><?=e($assessment['title'])?></h1><p><?=e($assessment['module_name'])?></p></div><span class="a-pill <?= $assessment['status']==='PUBLISHED'?'published':''?>"><?=e($assessment['status'])?></span></section>
<?php if($success):?><div class="a-alert"><?=e($success)?></div><?php endif;?><?php if($err):?><div class="a-alert error"><?=e($err)?></div><?php endif;?><?php if($locked):?><div class="a-alert error">Editing is locked because students already have assessment attempts/results.</div><?php endif;?>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_assessment'])?>"><div class="a-card"><h2 style="margin-top:0">Assessment Details</h2><div class="a-grid"><div class="a-field"><label>Assessment Title *</label><input name="title" maxlength="200" required value="<?=e($assessment['title'])?>" <?= $locked?'disabled':''?>></div><div class="a-field"><label>Assessment Date</label><input type="date" name="date" value="<?=e($assessment['date'])?>" <?= $locked?'disabled':''?>></div><div class="a-field full"><label>Description</label><textarea name="description" <?= $locked?'disabled':''?>><?=e($assessment['description'])?></textarea></div></div></div>
<div class="a-card"><div style="display:flex;justify-content:space-between;align-items:center;gap:10px"><h2 style="margin:0">Questions</h2><button type="button" class="a-btn secondary" id="addQuestion" <?= $locked?'disabled':''?>>＋ Add Question</button></div><p class="a-help">Add four options and select exactly one correct answer. Optional question image: JPG, PNG or WEBP, maximum 3MB.</p><div id="questionList">
<?php foreach($questions as $i=>$question):?><div class="a-question"><div class="a-question-head"><strong>Question <?=($i+1)?></strong><button type="button" class="a-btn danger remove-question" <?= $locked?'disabled':''?>>Remove</button></div><div class="a-field"><label>Question Text *</label><textarea name="question_text[]" required <?= $locked?'disabled':''?>><?=e($question['question_text'])?></textarea></div><div class="a-field image-field" style="margin:12px 0"><label>Question Image (optional)</label><?php $imageUrl=!empty($question['image_path'])?rtrim(dirname($_SERVER['SCRIPT_NAME']),'/\\').'/'.ltrim($question['image_path'],'/') : '';?><input type="hidden" name="existing_image[]" value="<?=e($question['image_path']??'')?>"><div class="image-preview-wrap" style="<?=empty($question['image_path'])?'display:none':''?>"><img class="question-image-preview" src="<?=e($imageUrl)?>" alt="Question image" style="max-width:220px;max-height:150px;object-fit:contain;display:block" onerror="this.style.display='none'"></div><div class="a-help image-help" style="<?=empty($question['image_path'])?'display:none':''?>">Existing image will be kept unless you remove it or upload a replacement.</div><input type="file" name="question_image[]" accept="image/jpeg,image/png,image/webp" <?= $locked?'disabled':''?>><button type="button" class="a-btn danger remove-question-image" style="align-self:flex-start;<?=empty($question['image_path'])?'display:none':''?>" <?= $locked?'disabled':''?>>Remove Existing Image</button></div><div class="a-field" style="max-width:180px;margin-bottom:12px"><label>Marks *</label><input type="number" name="marks[]" min="0.01" step="0.01" required value="<?=e($question['marks'])?>" <?= $locked?'disabled':''?>></div><div class="a-option-grid"><?php foreach(['A','B','C','D'] as $label):$op=array_values(array_filter($question['options'],fn($x)=>$x['option_label']===$label))[0]??['option_text'=>'','is_correct'=>0];?><label class="a-option"><strong><?=$label?></strong><input type="text" name="options[<?=$i?>][<?=$label?>]" required value="<?=e($op['option_text'])?>" placeholder="Option <?=$label?>" <?= $locked?'disabled':''?>><input type="radio" name="correct[<?=$i?>]" value="<?=$label?>" <?= $op['is_correct']?'checked':''?> required <?= $locked?'disabled':''?> title="Correct answer"></label><?php endforeach;?></div></div><?php endforeach;?></div></div>
<div class="a-toolbar"><button class="a-btn secondary" type="submit" name="action" value="save_draft" <?= $locked?'disabled':''?>>Save Draft</button><button class="a-btn" type="submit" name="action" value="publish" <?= $locked?'disabled':''?> onclick="return confirm('Publish this assessment?')">Publish Assessment</button><a class="a-btn secondary" href="assessment-access.php?id=<?=$id?>">Give Access To Students</a></div></form></div>
<template id="questionTemplate"><div class="a-question"><div class="a-question-head"><strong>New Question</strong><button type="button" class="a-btn danger remove-question">Remove</button></div><div class="a-field"><label>Question Text *</label><textarea name="question_text[]" required></textarea></div><div class="a-field image-field" style="margin:12px 0"><label>Question Image (optional)</label><input type="hidden" name="existing_image[]" value=""><div class="image-preview-wrap" style="display:none"><img class="question-image-preview" alt="Selected question image" style="max-width:220px;max-height:150px;object-fit:contain;display:block"></div><div class="a-help image-help" style="display:none"></div><input type="file" name="question_image[]" accept="image/jpeg,image/png,image/webp"><button type="button" class="a-btn danger remove-question-image" style="align-self:flex-start;display:none">Remove Image</button></div><div class="a-field" style="max-width:180px;margin-bottom:12px"><label>Marks *</label><input type="number" name="marks[]" min="0.01" step="0.01" value="1" required></div><div class="a-option-grid"><?php foreach(['A','B','C','D'] as $l):?><label class="a-option"><strong><?=$l?></strong><input type="text" name="options[__INDEX__][<?=$l?>]" required placeholder="Option <?=$l?>"><input type="radio" name="correct[__INDEX__]" value="<?=$l?>" required title="Correct answer"></label><?php endforeach;?></div></div></template>
<script>
const list=document.getElementById('questionList'),tpl=document.getElementById('questionTemplate');
let nextIndex=<?=count($questions)?>;
document.getElementById('addQuestion')?.addEventListener('click',()=>{
  const html=tpl.innerHTML.replaceAll('__INDEX__',String(nextIndex++));
  list.insertAdjacentHTML('beforeend',html);
  const cards=list.querySelectorAll('.a-question');
  cards[cards.length-1].querySelector('.a-question-head strong').textContent='Question '+cards.length;
});
list?.addEventListener('change',e=>{
  if(!e.target.matches('input[type="file"][name="question_image[]"]')) return;
  const field=e.target.closest('.image-field');
  const previewWrap=field.querySelector('.image-preview-wrap');
  const preview=field.querySelector('.question-image-preview');
  const help=field.querySelector('.image-help');
  const remove=field.querySelector('.remove-question-image');
  if(e.target.files && e.target.files[0]){
    const file=e.target.files[0];
    if(!['image/jpeg','image/png','image/webp'].includes(file.type)){
      alert('Please choose a JPG, PNG or WEBP image.'); e.target.value=''; return;
    }
    if(file.size>3*1024*1024){alert('Question image must be 3MB or smaller.');e.target.value='';return;}
    preview.src=URL.createObjectURL(file); preview.style.display='block'; previewWrap.style.display='block';
    help.textContent='New image selected. It will replace the existing image when you save.'; help.style.display='block';
    remove.textContent='Remove Selected Image'; remove.style.display='inline-flex';
  }
});
list?.addEventListener('click',e=>{
  if(e.target.classList.contains('remove-question')){
    e.target.closest('.a-question').remove();
    list.querySelectorAll('.a-question').forEach((q,i)=>q.querySelector('.a-question-head strong').textContent='Question '+(i+1));
    return;
  }
  if(e.target.classList.contains('remove-question-image')){
    const field=e.target.closest('.image-field');
    const fileInput=field.querySelector('input[type="file"]');
    const existing=field.querySelector('input[name="existing_image[]"]');
    const previewWrap=field.querySelector('.image-preview-wrap');
    const preview=field.querySelector('.question-image-preview');
    const help=field.querySelector('.image-help');
    if(fileInput.files && fileInput.files.length){
      fileInput.value='';
      if(existing.value){
        const originalPath=existing.value.replace(/^\//,'');
        preview.src=originalPath; previewWrap.style.display='block';
        help.textContent='Existing image will be kept unless you remove it or upload a replacement.'; help.style.display='block';
        e.target.textContent='Remove Existing Image';
      }else{
        preview.removeAttribute('src'); previewWrap.style.display='none'; help.style.display='none'; e.target.style.display='none';
      }
    }else{
      existing.value=''; preview.removeAttribute('src'); previewWrap.style.display='none'; help.style.display='none'; e.target.style.display='none';
    }
  }
});
document.querySelector('form')?.addEventListener('submit',()=>{
  list.querySelectorAll('.a-question').forEach((card,i)=>{
    card.querySelectorAll('.a-option input[type=text]').forEach(input=>{
      const label=input.closest('.a-option').querySelector('strong').textContent.trim(); input.name='options['+i+']['+label+']';
    });
    card.querySelectorAll('.a-option input[type=radio]').forEach(input=>input.name='correct['+i+']');
  });
});
</script>
<?php assessment_shell_end(); ?>