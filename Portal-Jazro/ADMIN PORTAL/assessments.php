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

/* Assessment page styles — aligned with the JAZRO Learning Activities visual system */
.assessment-content{width:100%;max-width:1700px;margin:0 auto;padding:24px 30px 35px;box-sizing:border-box}
.assessment-intro{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;flex-wrap:wrap;margin-bottom:19px}
.assessment-eyebrow{display:inline-flex;align-items:center;justify-content:center;min-height:42px;margin:0 0 12px;padding:0 20px;border-radius:999px;background:#fff;color:#2878f5;font-size:10px;font-weight:800;letter-spacing:1.6px}
.assessment-intro h1{margin:0;color:#173664;font-size:27px;font-weight:800;letter-spacing:-.8px}
.assessment-intro p{margin:8px 0 0;color:#7c8eaa;font-size:12px;line-height:1.7}
.assessment-hero{position:relative;display:flex;align-items:center;justify-content:space-between;gap:20px;overflow:hidden;min-height:178px;margin:0 0 25px;padding:30px 36px;border:0;border-radius:20px;background:linear-gradient(118deg,#173d78 0%,#286de0 62%,#789cf4 100%);color:#fff;box-shadow:0 12px 30px rgba(35,91,180,.15);box-sizing:border-box}
.assessment-hero:before,.assessment-hero:after{content:"";position:absolute;border:1px solid rgba(255,255,255,.15);border-radius:50%}.assessment-hero:before{width:240px;height:240px;right:115px;top:-155px}.assessment-hero:after{width:175px;height:175px;right:25px;bottom:-125px}
.assessment-hero-copy{position:relative;z-index:1;max-width:700px}.assessment-kicker{display:inline-flex;margin-bottom:11px;padding:7px 12px;border:1px solid rgba(255,255,255,.4);border-radius:20px;background:rgba(255,255,255,.16);color:#fff;font-size:9px;font-weight:800;letter-spacing:1.3px}.assessment-hero h2{margin:0;color:#fff;font-size:30px;font-weight:800;letter-spacing:-.8px}.assessment-hero p{margin:9px 0 0;color:rgba(255,255,255,.88);font-size:11px;line-height:1.7}.assessment-hero-art{position:relative;z-index:1;display:grid;place-items:center;width:126px;height:126px;flex-shrink:0;border:1px solid rgba(255,255,255,.2);border-radius:32px;background:rgba(255,255,255,.12);font-size:68px;box-shadow:0 15px 35px rgba(13,42,91,.12);transform:rotate(-10deg)}
.assessment-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px;margin:0 0 25px}.assessment-stat{position:relative;display:flex;align-items:center;justify-content:space-between;gap:10px;min-width:0;min-height:145px;overflow:hidden;padding:23px;border:1px solid #e8eef9;border-radius:17px;background:#fff;box-shadow:0 5px 18px rgba(35,70,120,.045);transition:transform .2s ease,box-shadow .2s ease}.assessment-stat:hover{transform:translateY(-4px);box-shadow:0 12px 25px rgba(35,70,120,.09)}.assessment-stat:after{content:"";position:absolute;width:90px;height:90px;right:-34px;bottom:-54px;border-radius:50%;background:var(--tint,#e8f1ff)}.assessment-stat.blue{--tint:#e5efff}.assessment-stat.cyan{--tint:#e0f8ff}.assessment-stat.green{--tint:#e3f8ed}.assessment-stat.amber{--tint:#fff4dc}.assessment-stat-copy{position:relative;z-index:1}.assessment-stat-label{color:#7183a1;font-size:10px;font-weight:700;letter-spacing:.7px;text-transform:uppercase}.assessment-stat h3{margin:17px 0 4px;color:#173d78;font-size:32px;font-weight:800;line-height:1}.assessment-stat small{color:#8493ad;font-size:11px}.assessment-stat-icon{position:relative;z-index:1;display:grid;width:44px;height:44px;place-items:center;border-radius:13px;background:#e9f1ff;color:#2878f5;font-size:20px}.assessment-stat.cyan .assessment-stat-icon{background:#e2f8ff;color:#129dc9}.assessment-stat.green .assessment-stat-icon{background:#e3f8ed;color:#239765}.assessment-stat.amber .assessment-stat-icon{background:#fff4dc;color:#c28a21}
.a-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:9px;padding:10px 15px;background:linear-gradient(135deg,#2878f5,#4d9bff);color:#fff;text-decoration:none;font-size:11px;font-weight:800;cursor:pointer;transition:.2s}.a-btn:hover{transform:translateY(-1px);box-shadow:0 7px 15px rgba(40,120,245,.18)}.a-btn.secondary{background:#eaf2ff;color:#2769c8;box-shadow:none}.a-btn.danger{background:#fff0f0;color:#c34242}
.a-card{background:#fff;border:1px solid #e3ecfa;border-radius:17px;padding:24px;box-shadow:0 6px 20px rgba(31,71,125,.04);margin-bottom:18px}.a-card-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:17px}.a-card-heading h2{margin:0;color:#203c60;font-size:17px;font-weight:800}.a-card-heading p{margin:5px 0 0;color:#8293ac;font-size:10px}.a-section-tag{display:inline-flex;align-items:center;gap:7px;margin-bottom:9px;color:#3981e8;font-size:9px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase}.a-count-tag{padding:7px 11px;border-radius:20px;background:#eaf2ff;color:#2878f5;font-size:10px;font-weight:800;white-space:nowrap}
.a-table-wrap{overflow-x:auto;border:1px solid #edf2fa;border-radius:12px}.a-table{width:100%;border-collapse:collapse;min-width:720px}.a-table th,.a-table td{text-align:left;padding:14px 13px;border-bottom:1px solid #edf1f7;font-size:12px}.a-table th{background:#f1f6ff;color:#75859c;font-size:10px;text-transform:uppercase;letter-spacing:.6px}.a-table td{color:#344967}.a-table tr:last-child td{border-bottom:0}.a-table tbody tr:hover{background:#fbfdff}.a-table td strong{color:#1d3d68}.a-table td small{display:inline-block;margin-top:4px;color:#8b9db6;font-size:10px}.a-pill{display:inline-block;border-radius:20px;padding:6px 10px;font-size:9px;font-weight:800;background:#fff4dc;color:#9b6a12}.a-pill.published{background:#e6f7ef;color:#208354}.a-alert{padding:13px 16px;border-radius:10px;background:#eaf7ef;color:#23764a;margin-bottom:18px}.a-alert.error{background:#fff0f0;color:#b33b3b}
.a-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.a-field{display:flex;flex-direction:column;gap:7px}.a-field.full{grid-column:1/-1}.a-field label{font-size:11px;font-weight:800;color:#425775}.a-field input,.a-field select,.a-field textarea{width:100%;box-sizing:border-box;border:1px solid #dce7f5;border-radius:10px;padding:12px 13px;font:inherit;font-size:12px;color:#263d5d;background:#fff;outline:none;transition:.2s}.a-field input:focus,.a-field select:focus,.a-field textarea:focus{border-color:#8db6ff;box-shadow:0 0 0 3px rgba(40,120,245,.09)}.a-field textarea{min-height:90px;resize:vertical}.a-question{border:1px solid #e3ebf6;border-radius:13px;padding:18px;margin:16px 0}.a-question-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}.a-option-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.a-option{display:grid;grid-template-columns:26px 1fr 20px;align-items:center;gap:8px}.a-option input[type=text]{min-width:0}.a-option input[type=radio]{width:auto}.a-help{font-size:12px;color:#8291a7}.a-toolbar{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}.a-search{max-width:340px;width:100%;padding:11px 13px;border:1px solid #dce5f1;border-radius:9px}.a-student-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;max-height:430px;overflow:auto}.a-student{display:flex;gap:10px;align-items:center;padding:11px;border:1px solid #e8eef6;border-radius:9px;font-size:13px}.a-student small{display:block;color:#8291a7}.a-back{color:#3979d4;text-decoration:none;font-weight:700;font-size:13px}.page-footer{display:flex;justify-content:space-between;padding:18px 32px;color:#91a0b5;font-size:11px}.dashboard-content{min-height:calc(100vh - 160px)}
@media(max-width:1100px){.assessment-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:900px){.assessment-content{padding:22px 15px 30px}}
@media(max-width:760px){.assessment-intro{align-items:flex-start;flex-direction:column}.a-grid,.a-option-grid,.a-student-list{grid-template-columns:1fr}.page-footer{padding:18px 15px;gap:8px;flex-wrap:wrap}}
@media(max-width:650px){.assessment-content{padding:21px 14px 28px}.assessment-intro h1{font-size:23px}}
@media(max-width:460px){.assessment-stats{grid-template-columns:1fr 1fr;gap:10px}.assessment-stat{padding:14px;min-height:115px}.assessment-stat h3{font-size:25px}.assessment-stat-icon{width:40px;height:40px;font-size:18px}.assessment-hero-art{display:none}.a-card{padding:17px}}


.assessment-create-form{margin-top:18px}.a-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.a-field{display:flex;flex-direction:column;gap:7px}.a-field.full{grid-column:1/-1}.a-field label{font-size:11px;font-weight:700;color:#526985}.a-field input,.a-field select,.a-field textarea{width:100%;padding:13px 14px;border:1px solid #dce7f5;border-radius:10px;background:#fff;color:#29415f;font:inherit;font-size:12px;outline:none}.a-field input:focus,.a-field select:focus,.a-field textarea:focus{border-color:#8db6ff;box-shadow:0 0 0 3px rgba(40,120,245,.1)}.a-field textarea{resize:vertical}.submit-field{justify-content:flex-end}.submit-field .a-btn{width:100%;min-height:44px;justify-content:center}.a-empty{padding:35px 20px;text-align:center;color:#7c8eaa}.a-empty strong{display:block;color:#163664;font-size:14px}.a-empty p{margin:7px 0 0;font-size:11px}@media(max-width:760px){.a-form-grid{grid-template-columns:1fr}.a-field.full{grid-column:auto}}


/* Shared topbar aligned to the latest Students page */
.admin-topbar {
    position: sticky;
    top: 0;
    z-index: 50;
    height: 72px;
    min-height: 72px;
    padding: 0 30px;
    box-sizing: border-box;
    background: rgba(255,255,255,.96);
    border-bottom: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    backdrop-filter: blur(12px);
}
.topbar-left { display:flex; align-items:center; gap:12px; min-width:0; }
.topbar-page {
    display:flex;
    flex-direction:column;
    gap:4px;
    color:var(--navy);
    font-size:16px;
    line-height:1.2;
    font-weight:800;
}
.topbar-page span { color:var(--muted); font-size:10px; line-height:1.4; font-weight:400; }
.topbar-right { display:flex; align-items:center; gap:13px; flex-shrink:0; }
.icon-button {
    position:relative;
    display:grid;
    place-items:center;
    width:39px;
    height:39px;
    padding:0;
    border:1px solid var(--line);
    border-radius:12px;
    background:#fff;
    color:var(--blue);
    font-size:17px;
    cursor:pointer;
    flex-shrink:0;
}
.icon-button:hover { background:#f3f8ff; border-color:#cbdcf5; }
.notification-dot {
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
.topbar-menu-button {
    display:none;
    width:36px;
    height:36px;
    border:1px solid var(--line);
    border-radius:9px;
    background:#fff;
    color:var(--navy);
    font-size:18px;
}
@media (max-width:900px) {
    .admin-topbar { height:66px; min-height:66px; padding:0 15px; }
    .topbar-menu-button { display:grid; place-items:center; }
}
@media (max-width:650px) {
    .admin-topbar { padding:0 14px; }
    .topbar-right { gap:9px; }
    .admin-profile > div:last-child { display:none; }
}





/* Final header sizing — tuned to the supplied Assign to Session screenshot */
.assessment-content{
  width:100%!important;
  max-width:1700px!important;
  margin:0 auto!important;
  padding:24px 30px 35px!important;
  box-sizing:border-box!important;
}
.assessment-content .assessment-intro{
  display:block!important;
  min-height:0!important;
  margin:0 0 19px!important;
  padding:0!important;
  border:0!important;
  border-radius:0!important;
  background:transparent!important;
  box-shadow:none!important;
  overflow:visible!important;
}
.assessment-content .assessment-intro > div{
  display:block!important;
  width:auto!important;
  max-width:none!important;
  margin:0!important;
  padding:0!important;
  position:static!important;
}
.assessment-content .assessment-eyebrow{
  display:inline-flex!important;
  align-items:center!important;
  justify-content:center!important;
  height:38px!important;
  min-height:38px!important;
  margin:0 0 10px!important;
  padding:0 18px!important;
  border:0!important;
  border-radius:999px!important;
  background:#fff!important;
  color:#2878f5!important;
  font-size:9px!important;
  font-weight:800!important;
  letter-spacing:1.6px!important;
  line-height:1!important;
  box-shadow:none!important;
}
.assessment-content .assessment-intro h1{
  margin:0!important;
  padding:0!important;
  color:#163664!important;
  font-size:27px!important;
  font-weight:800!important;
  letter-spacing:-.8px!important;
  line-height:1.2!important;
  text-shadow:none!important;
}
.assessment-content .assessment-intro p{
  max-width:none!important;
  margin:8px 0 0!important;
  padding:0!important;
  color:#7c8eaa!important;
  font-size:12px!important;
  font-weight:400!important;
  line-height:1.7!important;
}
@media(max-width:900px){
  .assessment-content{padding:22px 15px 30px!important}
}
@media(max-width:760px){
  .assessment-content{padding:20px 15px 28px!important}
  .assessment-content .assessment-intro{margin-bottom:19px!important}
  .assessment-content .assessment-intro h1{font-size:23px!important}
}
@media(max-width:650px){
  .assessment-content{padding:20px 14px 28px!important}
}

/* FINAL: exact header proportions from Assign to Session reference */
.admin-topbar{
    height:72px!important;
    min-height:72px!important;
    padding:0 23px!important;
    box-sizing:border-box!important;
    display:flex!important;
    align-items:center!important;
}
.assessment-content{
    width:100%!important;
    max-width:1700px!important;
    margin:0 auto!important;
    padding:30px 23px 35px!important;
    box-sizing:border-box!important;
}
.assessment-content .assessment-intro{
    display:block!important;
    margin:0 0 19px!important;
    padding:0!important;
    min-height:0!important;
    border:0!important;
    border-radius:0!important;
    background:transparent!important;
    box-shadow:none!important;
    overflow:visible!important;
}
.assessment-content .assessment-intro > div{
    display:block!important;
    position:static!important;
    width:auto!important;
    max-width:none!important;
    margin:0!important;
    padding:0!important;
}
.assessment-content .assessment-eyebrow{
    display:inline-flex!important;
    align-items:center!important;
    justify-content:center!important;
    height:36px!important;
    min-height:36px!important;
    margin:0 0 11px!important;
    padding:0 18px!important;
    border:0!important;
    border-radius:999px!important;
    background:#fff!important;
    color:#2878f5!important;
    font-size:9px!important;
    font-weight:800!important;
    letter-spacing:1.6px!important;
    line-height:1!important;
    box-shadow:none!important;
}
.assessment-content .assessment-intro h1{
    margin:0!important;
    padding:0!important;
    color:#163664!important;
    font-size:27px!important;
    font-weight:800!important;
    letter-spacing:-.8px!important;
    line-height:1.2!important;
    text-shadow:none!important;
}
.assessment-content .assessment-intro p{
    max-width:none!important;
    margin:8px 0 0!important;
    padding:0!important;
    color:#7c8eaa!important;
    font-size:12px!important;
    font-weight:400!important;
    line-height:1.7!important;
}
@media(max-width:900px){
    .admin-topbar{height:66px!important;min-height:66px!important;padding:0 15px!important}
    .assessment-content{padding:22px 15px 30px!important}
}
@media(max-width:760px){
    .assessment-content{padding:20px 15px 28px!important}
    .assessment-content .assessment-intro h1{font-size:23px!important}
}
@media(max-width:650px){
    .admin-topbar{padding:0 14px!important}
    .assessment-content{padding:20px 14px 28px!important}
}

</style></head><body class="app-body"><div class="admin-layout"><aside class="admin-sidebar" id="sidebar"><a class="admin-brand" href="dashboard.php"><img src="assets/images/jazro-logo.png" alt="JAZRO"><span>ADMIN PORTAL</span></a><p class="nav-caption">MAIN MENU</p><?php include __DIR__.'/learning_activities_menu.php'; ?><div class="sidebar-bottom"><a class="logout-link" href="assessments.php?logout=1"><span class="nav-icon">↪</span> Log Out</a><small>JAZRO ROBOTIC ACADEMY · 2026</small></div></aside><main class="admin-main"><header class="admin-topbar">
    <div class="topbar-left">
        <button class="mobile-menu-button topbar-menu-button" id="mobileMenu" type="button" aria-label="Open navigation">☰</button>
        <div class="topbar-page"><?= e($title) ?><span><?= e($subtitle) ?></span></div>
    </div>
    <div class="topbar-right">
        <button class="icon-button" type="button" aria-label="Notifications" title="Notifications">♧<span class="notification-dot"></span></button>
        <div class="admin-profile">
            <div class="admin-avatar">A</div>
            <div><div class="admin-name">Admin</div><div class="admin-role">Administrator</div></div>
        </div>
    </div>
</header><?php }
function assessment_shell_end(): void { ?><footer class="page-footer"><span>© 2026 JAZRO Robotic Academy</span><span>Empowering Young Innovators</span></footer></main></div><script src="assets/js/app.js"></script><script>document.getElementById('mobileMenu')?.addEventListener('click',()=>document.getElementById('sidebar')?.classList.toggle('sidebar-open'));</script></body></html><?php }
?>
<?php
$msg=''; if(isset($_GET['logout'])){$_SESSION=[];session_destroy();header('Location: index.php');exit;}
$modules=$pdo->query("SELECT module_id,module_code,module_name,module_category,level FROM module WHERE UPPER(module_code) LIKE '%-REV' ORDER BY CASE module_code
    WHEN 'JR-REV' THEN 1 WHEN 'IM1-REV' THEN 2 WHEN 'IM2-REV' THEN 3
    WHEN 'ADV-REV' THEN 4 WHEN 'JAZ-REV' THEN 5
    WHEN 'GM1-REV' THEN 6 WHEN 'GM2-REV' THEN 7
    WHEN 'DJ-REV' THEN 8 WHEN 'DI-REV' THEN 9 WHEN 'DA-REV' THEN 10
    WHEN 'AI-S1-L3-REV' THEN 11 WHEN 'SE-S2-L3-REV' THEN 12
    WHEN 'JTC-L1-REV' THEN 13 WHEN 'JTC-L2-REV' THEN 14
    WHEN 'JTC-L3-REV' THEN 15 WHEN 'JTC-L4-REV' THEN 16 WHEN 'JTC-L5-REV' THEN 17
    ELSE 99 END, module_name")->fetchAll(PDO::FETCH_ASSOC);

// Load every existing assessment with its question count. Empty legacy placeholder
// rows remain in the database, but are not presented as assessments in the library.
$sql="SELECT a.*,m.module_name,m.module_code,
      (SELECT COUNT(*) FROM assessment_question q WHERE q.assessment_id=a.assessment_id) question_count,
      (SELECT COUNT(*) FROM assessment_access x WHERE x.assessment_id=a.assessment_id AND x.access_status='GRANTED') access_count
      FROM assessment a JOIN module m ON m.module_id=a.module_id
      WHERE UPPER(m.module_code) LIKE '%-REV'
      ORDER BY CASE m.module_code
        WHEN 'JR-REV' THEN 1 WHEN 'IM1-REV' THEN 2 WHEN 'IM2-REV' THEN 3
        WHEN 'ADV-REV' THEN 4 WHEN 'JAZ-REV' THEN 5
        WHEN 'GM1-REV' THEN 6 WHEN 'GM2-REV' THEN 7
        WHEN 'DJ-REV' THEN 8 WHEN 'DI-REV' THEN 9 WHEN 'DA-REV' THEN 10
        WHEN 'AI-S1-L3-REV' THEN 11 WHEN 'SE-S2-L3-REV' THEN 12
        WHEN 'JTC-L1-REV' THEN 13 WHEN 'JTC-L2-REV' THEN 14
        WHEN 'JTC-L3-REV' THEN 15 WHEN 'JTC-L4-REV' THEN 16 WHEN 'JTC-L5-REV' THEN 17
        ELSE 99 END, a.assessment_id DESC";
$allAssessments=$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Keep up to two assessments for Jazrobot Revision (JR-REV).
// Other Revision modules continue to have one assessment each.
// Existing assessments with questions/access or published status are retained;
// empty legacy placeholder rows remain hidden and are not counted.
$assessmentLimitByModule = [];
foreach ($modules as $moduleRow) {
    $assessmentLimitByModule[(int)$moduleRow['module_id']] =
        (strtoupper((string)$moduleRow['module_code']) === 'JAZ-REV') ? 2 : 1;
}

$assessmentsByModule = [];
foreach ($allAssessments as $row) {
    $mid = (int)$row['module_id'];
    $isRealAssessment =
        (int)$row['question_count'] > 0 ||
        (int)$row['access_count'] > 0 ||
        $row['status'] === 'PUBLISHED' ||
        (int)$row['assessment_id'] > 23;

    if (!$isRealAssessment) {
        continue;
    }

    if (!isset($assessmentsByModule[$mid])) {
        $assessmentsByModule[$mid] = [];
    }

    $limit = $assessmentLimitByModule[$mid] ?? 1;
    if (count($assessmentsByModule[$mid]) < $limit) {
        $assessmentsByModule[$mid][] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    verify_assessment_csrf();
    $mid = (int)($_POST['module_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $date = trim($_POST['date'] ?? '');

    $validModule = $pdo->prepare(
        "SELECT module_id, module_code FROM module
         WHERE module_id = ? AND UPPER(module_code) LIKE '%-REV'
         LIMIT 1"
    );
    $validModule->execute([$mid]);
    $selectedModule = $validModule->fetch(PDO::FETCH_ASSOC);

    if (!$selectedModule || $title === '') {
        $msg = 'Please select a valid Revision module and enter an assessment title.';
    } else {
        $currentCount = count($assessmentsByModule[$mid] ?? []);
        $limit = (strtoupper((string)$selectedModule['module_code']) === 'JAZ-REV') ? 2 : 1;

        if ($currentCount >= $limit) {
            $msg = ($limit === 2)
                ? 'Both Jazrobot Revision assessments (Jazrobot 1 and Jazrobot 2) have already been created.'
                : 'An assessment already exists for this Revision module.';
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO assessment
                 (admin_id, module_id, title, description, total_marks, date, status)
                 VALUES (?, ?, ?, ?, 0, ?, 'DRAFT')"
            );
            $ins->execute([$adminId, $mid, $title, $desc ?: null, $date ?: null]);
            $newId = (int)$pdo->lastInsertId();
            header('Location: assessment-builder.php?id=' . $newId);
            exit;
        }
    }
}

$totalAssessments = 0;
$totalQuestions = 0;
$publishedAssessments = 0;
$draftAssessments = 0;

foreach ($assessmentsByModule as $moduleAssessments) {
    foreach ($moduleAssessments as $assessmentRow) {
        $totalAssessments++;
        $totalQuestions += (int)$assessmentRow['question_count'];
        if ($assessmentRow['status'] === 'PUBLISHED') {
            $publishedAssessments++;
        } else {
            $draftAssessments++;
        }
    }
}

// Flatten the module-grouped assessments for the library summary and empty-state check.
$activeAssessments = [];
foreach ($assessmentsByModule as $moduleAssessmentRows) {
    foreach ($moduleAssessmentRows as $assessmentRow) {
        $activeAssessments[] = $assessmentRow;
    }
}

$modulesWithCapacity = [];
foreach ($modules as $moduleRow) {
    $mid = (int)$moduleRow['module_id'];
    $limit = $assessmentLimitByModule[$mid] ?? 1;
    $count = count($assessmentsByModule[$mid] ?? []);
    if ($count < $limit) {
        $moduleRow['remaining_assessments'] = $limit - $count;
        $modulesWithCapacity[] = $moduleRow;
    }
}
assessment_shell_start('Assessments','Create and manage Revision assessments',$adminName,$avatarInitial); ?>
<div class="assessment-content">
<section class="assessment-intro"><div><div class="assessment-eyebrow">ASSESSMENT MANAGEMENT</div><h1>Assessments</h1><p>Create, organise and manage MCQ assessments for all Revision modules. Prepare questions, control student access and monitor assessment readiness in one place.</p></div></section>
<section class="assessment-stats">
  <article class="assessment-stat blue"><div class="assessment-stat-copy"><div class="assessment-stat-label">Total Assessments</div><h3><?= $totalAssessments ?></h3><small>Revision assessments in library</small></div><span class="assessment-stat-icon">📋</span></article>
  <article class="assessment-stat cyan"><div class="assessment-stat-copy"><div class="assessment-stat-label">Total Questions</div><h3><?= $totalQuestions ?></h3><small>Questions prepared</small></div><span class="assessment-stat-icon">❓</span></article>
  <article class="assessment-stat green"><div class="assessment-stat-copy"><div class="assessment-stat-label">Published</div><h3><?= $publishedAssessments ?></h3><small>Available to assigned students</small></div><span class="assessment-stat-icon">✓</span></article>
  <article class="assessment-stat amber"><div class="assessment-stat-copy"><div class="assessment-stat-label">Draft</div><h3><?= $draftAssessments ?></h3><small>Still being prepared</small></div><span class="assessment-stat-icon">✎</span></article>
</section>
<?php if($msg): ?><div class="a-alert error"><?=e($msg)?></div><?php endif; ?>
<section class="a-card" id="create-assessment"><div class="a-card-heading"><div><span class="a-section-tag">＋ BUILD NEW</span><h2>Create New Assessment</h2><p>Choose a Revision module, then create its assessment before adding questions. Jazrobot Revision supports two separate assessments.</p></div><span class="a-count-tag"><?= count($modulesWithCapacity) ?> modules available</span></div>
<form method="post" class="assessment-create-form"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_assessment'])?>"><input type="hidden" name="action" value="create">
<div class="a-form-grid"><div class="a-field"><label for="module_id">Revision Module *</label><select id="module_id" name="module_id" required><option value="">Select module</option><?php foreach($modulesWithCapacity as $m): ?><?php if(strtoupper((string)$m['module_code']) === 'JAZ-REV'): ?><?php $usedSlots=count($assessmentsByModule[(int)$m['module_id']]??[]); for($slot=$usedSlots+1;$slot<=2;$slot++): ?><option value="<?=(int)$m['module_id']?>"><?=e($m['module_name'])?> <?=$slot?></option><?php endfor; ?><?php else: ?><option value="<?=(int)$m['module_id']?>"><?=e($m['module_name'])?></option><?php endif; ?><?php endforeach; ?></select></div>
<div class="a-field"><label for="assessment_title">Assessment Title *</label><input id="assessment_title" name="title" type="text" required placeholder="e.g. Mbot Junior Revision Assessment"></div>
<div class="a-field full"><label for="assessment_description">Description</label><textarea id="assessment_description" name="description" rows="3" placeholder="Brief assessment description..."></textarea></div>
<div class="a-field"><label for="assessment_date">Assessment Date</label><input id="assessment_date" name="date" type="date"></div>
<div class="a-field submit-field"><button class="a-btn" type="submit">＋ Create Assessment</button></div></div></form></section>
<section class="a-card"><div class="a-card-heading"><div><span class="a-section-tag">▤ ASSESSMENT LIBRARY</span><h2>Manage Your Assessments</h2><p>Only assessments created by the admin or containing saved questions are shown here.</p></div><span class="a-count-tag"><?= count($activeAssessments) ?> assessments</span></div>
<?php if(!$activeAssessments): ?><div class="a-empty"><strong>No assessments created yet</strong><p>Create an assessment using the form above. Jazrobot Revision can have two separate assessment sets.</p></div><?php else: ?><div class="a-table-wrap"><table class="a-table"><thead><tr><th>Revision Module</th><th>Assessment</th><th>Questions</th><th>Marks</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($modules as $m): $moduleAssessments=$assessmentsByModule[(int)$m['module_id']]??[]; foreach($moduleAssessments as $index=>$a): ?><tr><td><strong><?=e($m['module_name'])?></strong><br><small><?=e($m['module_code'])?></small></td><td><strong><?=e($a['title'])?></strong><br><small><?=e($a['date']?:'No date set')?><?= strtoupper((string)$m['module_code']) === 'JAZ-REV' ? ' · Assessment '.($index+1) : '' ?></small></td><td><?= (int)$a['question_count']?></td><td><?=e($a['total_marks'])?></td><td><span class="a-pill <?= $a['status']==='PUBLISHED'?'published':''?>"><?=e($a['status'])?></span></td><td><a class="a-btn secondary" href="assessment-builder.php?id=<?=(int)$a['assessment_id']?>">Edit</a> <a class="a-btn secondary" href="assessment-access.php?id=<?=(int)$a['assessment_id']?>">Give Access</a></td></tr><?php endforeach; endforeach;?></tbody></table></div><?php endif; ?></section>
</div>
<?php assessment_shell_end(); ?>