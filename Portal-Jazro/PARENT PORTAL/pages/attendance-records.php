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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Attendance | JAZRO Parent Portal</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    :root {
      --navy:#10266f; --navy2:#183c91; --blue:#2678e8; --blue2:#55c9f5;
      --ice:#e8f2ff; --green:#12b978; --green-dark:#087a50;
      --ink:#172b63; --muted:#71809e; --line:#e5ebf5; --white:#fff;
      --shadow:0 14px 34px rgba(34,66,132,.10);
      --radius:24px;
    }
    *{box-sizing:border-box}
    body{margin:0;background:linear-gradient(135deg,#f5f8ff 0%,#edf4ff 48%,#f7fbff 100%);font-family:'Nunito',sans-serif;color:var(--ink)}
    button,a{font:inherit}
    .app-layout{min-height:100vh;display:flex}
    .sidebar{width:248px;flex:0 0 248px;background:linear-gradient(180deg,#11118e 0%,#10106f 58%,#071d69 100%);color:#fff;padding:25px 17px 18px;display:flex;flex-direction:column;position:sticky;top:0;height:100vh;z-index:20}
    .sidebar-brand{height:112px;display:flex;align-items:center;justify-content:center;margin-bottom:20px}
    .sidebar-logo{width:100%;max-width:205px;max-height:92px;object-fit:contain;background:#fff;border-radius:15px;padding:8px}
    .sidebar-divider{height:1px;background:rgba(255,255,255,.16);margin:12px 0 23px}
    .nav-label{font-size:11px;font-weight:900;letter-spacing:1.5px;color:#aabaff;padding:0 14px;margin-bottom:12px}
    .nav-item{display:flex;align-items:center;gap:13px;padding:13px 14px;margin:4px 0;border-radius:14px;text-decoration:none;color:#eef3ff;font-weight:800;transition:.2s}
    .nav-item svg{width:21px;height:21px;flex:none}
    .nav-item:hover,.nav-item.active{background:linear-gradient(105deg,#188eea,#4b59e8);box-shadow:0 8px 20px rgba(22,123,236,.27);color:#fff}
    .sidebar-bottom{margin-top:auto}
    .sidebar-footer{text-align:center;color:#b7c7ff;font-size:11px;font-weight:700;margin:14px 0 0}
    .app-main{min-width:0;flex:1;padding:0 34px 28px}
    .top-header{height:82px;display:flex;align-items:center;justify-content:space-between;gap:18px}
    .header-left{display:flex;align-items:center;gap:14px}
    .mobile-menu-btn{display:none;border:0;background:#fff;border-radius:12px;padding:9px;color:var(--navy);box-shadow:var(--shadow)}
    .mobile-menu-btn svg{width:22px;height:22px}
    .header-title h1{margin:0;font-size:21px;font-weight:1000;color:var(--navy)}
    .header-title span{font-size:12px;color:var(--muted);font-weight:700}
    .header-profile{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid #e7edfa;padding:8px 14px;border-radius:999px;box-shadow:0 5px 16px rgba(30,62,130,.08)}
    .profile-dot{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;color:#fff;background:linear-gradient(145deg,#287fe9,#554be1);font-weight:1000}
    .header-profile strong{font-size:12px;color:var(--navy)}
    .page-wrap{max-width:1500px;margin:0 auto}
    .hero{position:relative;overflow:hidden;border-radius:28px;padding:27px 32px;background:linear-gradient(112deg,#122b89 0%,#236de0 55%,#61d5f2 100%);color:#fff;box-shadow:0 18px 35px rgba(29,91,190,.22);margin:8px 0 23px}
    .hero:before,.hero:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.12)}
    .hero:before{width:260px;height:260px;right:5%;top:-170px}
    .hero:after{width:170px;height:170px;right:22%;bottom:-135px}
    .hero-content{position:relative;z-index:1;max-width:720px}
    .eyebrow{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.25);padding:6px 12px;border-radius:999px;font-size:10px;letter-spacing:1.4px;font-weight:1000}
    .hero h2{font-size:clamp(25px,3vw,36px);line-height:1.12;margin:13px 0 7px;font-weight:1000}
    .hero p{margin:0;color:#e4f3ff;font-weight:700;font-size:14px}
    .hero-art{position:absolute;right:35px;bottom:-15px;font-size:105px;opacity:.22;transform:rotate(-9deg);user-select:none}
    .section-head{display:flex;align-items:end;justify-content:space-between;gap:16px;margin:22px 2px 13px}
    .section-head h2{margin:0;color:var(--navy);font-size:20px;font-weight:1000}
    .section-head p{margin:3px 0 0;color:var(--muted);font-size:12px;font-weight:700}
    .period-chip{background:#fff;border:1px solid #dce8fa;color:#2457a7;padding:9px 14px;border-radius:999px;font-size:12px;font-weight:900;box-shadow:0 5px 14px rgba(35,77,150,.07)}
    .period-controls{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
    .period-select{min-width:125px;padding:11px 14px;background:linear-gradient(135deg,#fff,#edf5ff);border-color:#cbdcf6;color:#173d83;box-shadow:0 6px 16px rgba(35,77,150,.09);cursor:pointer}
    .sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
    .stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
    .stat-card{position:relative;overflow:hidden;border-radius:22px;padding:18px 19px;min-height:128px;box-shadow:var(--shadow);border:1px solid rgba(255,255,255,.9)}
    .stat-card:after{content:"";position:absolute;width:105px;height:105px;border-radius:50%;right:-35px;top:-48px;background:rgba(255,255,255,.35)}
    .stat-card.blue{background:linear-gradient(135deg,#e3f2ff,#a9caff)}
    .stat-card.green{background:linear-gradient(135deg,#e0fff0,#9be9c5)}
    .stat-card.rose{background:linear-gradient(135deg,#fff0f0,#ffd0d8)}
    .stat-card.amber{background:linear-gradient(135deg,#fff7df,#ffe0a1)}
    .stat-top{display:flex;align-items:center;justify-content:space-between;position:relative;z-index:1}
    .stat-icon{width:43px;height:43px;border-radius:15px;display:grid;place-items:center;background:rgba(255,255,255,.68);box-shadow:0 5px 12px rgba(31,69,130,.10);color:#2468c7}
    .stat-icon svg{width:24px;height:24px;stroke:currentColor;stroke-width:2}
    .stat-card.green .stat-icon{color:#07945b}.stat-card.rose .stat-icon{color:#d94c65}.stat-card.amber .stat-icon{color:#bd790c}
    .stat-number{font-size:31px;font-weight:1000;line-height:1.05;margin-top:12px;color:var(--navy);position:relative;z-index:1}
    .stat-label{font-size:12px;font-weight:900;color:#405781;position:relative;z-index:1}
    .content-grid{display:grid;grid-template-columns:minmax(280px,.82fr) minmax(0,1.5fr);gap:18px;margin-top:19px}
    .panel{background:rgba(255,255,255,.88);border:1px solid #e3ebf8;border-radius:24px;padding:20px;box-shadow:var(--shadow);min-width:0}
    .panel-title{display:flex;align-items:center;gap:11px;margin-bottom:16px}
    .panel-title-icon{width:43px;height:43px;display:grid;place-items:center;border-radius:15px;background:linear-gradient(145deg,#d7efff,#8dc8ff);color:#1764c2;box-shadow:inset 0 1px 0 #fff,0 6px 13px rgba(43,111,197,.12)}
    .panel-title-icon.green{background:linear-gradient(145deg,#d8ffea,#8ce4b7);color:#078c59}
    .panel-title-icon svg{width:23px;height:23px;stroke:currentColor;stroke-width:2}
    .panel-title h3{margin:0;color:var(--navy);font-size:16px;font-weight:1000}
    .panel-title p{margin:2px 0 0;color:var(--muted);font-size:11px;font-weight:700}
    .child-list{display:grid;gap:10px}
    .child-card{display:flex;align-items:center;gap:11px;background:linear-gradient(120deg,#fff,#f4f8ff);border:1px solid #e7edf8;border-radius:17px;padding:12px}
    .child-avatar{width:48px;height:48px;border-radius:14px;background:linear-gradient(145deg,#d6edff,#a9d3ff);display:grid;place-items:center;color:#2365b7;font-size:19px;font-weight:1000;flex:none}
    .child-info{min-width:0;flex:1}
    .child-info strong{display:block;color:#17326f;font-size:12px;font-weight:1000;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .child-info span{display:block;color:#71809e;font-size:10px;font-weight:700;margin-top:3px}
    .child-percent{font-size:14px;font-weight:1000;color:#087a50}
    .child-progress{height:6px;background:#e8eef8;border-radius:999px;overflow:hidden;margin-top:7px}
    .child-progress span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#19c87e,#65dfa9)}
    .empty-note{color:#8290a9;font-size:12px;font-weight:700;text-align:center;padding:24px 8px}
    .recent-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}
    .filter-select{border:1px solid #dce7f7;border-radius:12px;padding:8px 11px;background:#f7faff;color:#31598f;font-size:11px;font-weight:900;outline:none}
    .records-list{display:grid;gap:9px}
    .record-row{display:grid;grid-template-columns:44px minmax(0,1fr) auto;gap:11px;align-items:center;padding:10px 11px;border:1px solid #e8eef8;background:linear-gradient(110deg,#fff,#f7faff);border-radius:16px}
    .record-date{width:42px;height:44px;border-radius:12px;background:linear-gradient(145deg,#e3f1ff,#c5dcff);display:flex;flex-direction:column;align-items:center;justify-content:center;color:#245db0}
    .record-date strong{font-size:15px;line-height:1;font-weight:1000}
    .record-date span{font-size:9px;font-weight:900;text-transform:uppercase}
    .record-info{min-width:0}
    .record-info strong{display:block;color:#1c326b;font-size:11px;font-weight:1000;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .record-info small{display:block;color:#7a88a3;font-size:10px;font-weight:700;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .status{display:inline-flex;align-items:center;justify-content:center;border-radius:999px;padding:6px 9px;font-size:9px;font-weight:1000;white-space:nowrap}
    .status.present{background:#dcf9e9;color:#087d4f}.status.absent{background:#ffe4e8;color:#c83f57}.status.late{background:#fff1d8;color:#a56a08}.status.excused{background:#e6efff;color:#315fb3}
    .view-all{display:inline-flex;align-items:center;gap:8px;text-decoration:none;color:#1c5bb7;font-size:11px;font-weight:1000;padding:10px 14px;border-radius:999px;border:1px solid #cbdcf6;background:linear-gradient(#fff,#edf5ff);box-shadow:0 5px 12px rgba(33,79,155,.10);transition:.2s}
    .view-all:hover{transform:translateY(-2px);box-shadow:0 8px 16px rgba(33,79,155,.16)}
    .table-panel{margin-top:19px}
    .table-wrap{overflow-x:auto}
    .attendance-table{width:100%;border-collapse:separate;border-spacing:0 8px;min-width:650px}
    .attendance-table th{text-align:left;color:#8390a9;font-size:10px;letter-spacing:.6px;text-transform:uppercase;padding:0 12px 4px}
    .attendance-table td{padding:12px;background:#f7faff;border-top:1px solid #e9eff8;border-bottom:1px solid #e9eff8;font-size:11px;font-weight:800;color:#31466f}
    .attendance-table td:first-child{border-left:1px solid #e9eff8;border-radius:12px 0 0 12px}
    .attendance-table td:last-child{border-right:1px solid #e9eff8;border-radius:0 12px 12px 0}
    .remark{color:#8190aa;font-weight:700}
    .loading{padding:24px;text-align:center;color:#71809e;font-size:12px;font-weight:800}
    .error-box{padding:16px;border-radius:15px;background:#fff0f1;color:#b83e50;font-size:12px;font-weight:800}
    .footer{text-align:center;color:#8b98b0;font-size:11px;font-weight:700;padding:24px 0 0}
    @media(max-width:1100px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.content-grid{grid-template-columns:1fr}}
    @media(max-width:760px){.period-controls{width:100%}.period-select{flex:1;min-width:0}.sidebar{position:fixed;left:-260px;transition:left .25s}.sidebar.open{left:0}.app-main{padding:0 16px 22px}.mobile-menu-btn{display:grid;place-items:center}.top-header{height:72px}.hero{padding:23px 21px}.hero-art{right:8px;font-size:75px}.hero-content{max-width:78%}.section-head{align-items:start;flex-direction:column}.stats-grid{gap:10px}.stat-card{padding:15px;min-height:116px}.panel{padding:16px}.header-profile{padding:6px 10px}.header-profile strong{font-size:10px}}
    @media(max-width:430px){.stats-grid{grid-template-columns:1fr 1fr}.stat-number{font-size:26px}.record-row{grid-template-columns:40px minmax(0,1fr);}.record-row .status{grid-column:2;justify-self:start}.hero-content{max-width:100%}.hero-art{display:none}}


/* ==========================================================
   ATTENDANCE — REFINED JAZRO PARENT PORTAL LAYOUT
   Visual-only overrides. Existing data and interactions remain.
   ========================================================== */

/* Header: match the clean My Children page header */
.app-main {
  padding-left: clamp(20px, 2.2vw, 34px);
  padding-right: clamp(20px, 2.2vw, 34px);
}
.top-header {
  min-height: 82px;
  height: auto;
  padding: 13px 0 14px;
  border-bottom: 3px solid transparent;
  border-image: linear-gradient(90deg,#1711a9 0%,#2699dc 55%,#b7ef19 100%) 1;
  margin-bottom: 16px;
}
.header-title h1 {
  font-size: 25px;
  line-height: 1.15;
  letter-spacing: -.35px;
}
.header-title span {
  display: block;
  margin-top: 4px;
  font-size: 12px;
}
.header-profile {
  padding: 8px 15px;
  min-height: 52px;
  background: linear-gradient(145deg,#fff,#f0f7ff);
  border-color: #e1eaf8;
}

/* Hero: cleaner hierarchy, extra room for supplied robot artwork */
.hero {
  min-height: 190px;
  display: flex;
  align-items: center;
  padding: 27px 34px;
  margin: 0 0 22px;
  border-radius: 27px;
  background:
    radial-gradient(circle at 80% 10%,rgba(255,255,255,.14),transparent 22%),
    linear-gradient(112deg,#14258d 0%,#1764d2 55%,#43c5e8 100%);
  box-shadow: 0 16px 30px rgba(28,91,183,.18), inset 0 1px 0 rgba(255,255,255,.22);
}
.hero-content {
  max-width: min(68%, 850px);
  z-index: 2;
}
.eyebrow {
  padding: 7px 13px;
  letter-spacing: 1.25px;
  font-size: 10px;
  background: rgba(255,255,255,.17);
}
.hero h2 {
  margin: 12px 0 7px;
  font-size: clamp(27px,2.5vw,37px);
  letter-spacing: -.55px;
}
.hero p {
  max-width: 680px;
  font-size: 13px;
  line-height: 1.55;
}
.hero-art {
  position: absolute;
  right: 26px;
  bottom: -7px;
  width: clamp(155px,17vw,225px);
  height: 180px;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  opacity: 1;
  transform: none;
  pointer-events: none;
}
.hero-art img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center bottom;
  filter: drop-shadow(0 10px 13px rgba(4,25,95,.22));
}

/* Overview controls and stat cards */
.section-head {
  margin: 20px 2px 13px;
}
.section-head h2 {
  font-size: 21px;
  letter-spacing: -.25px;
}
.period-controls {
  justify-content: flex-end;
}
.period-select {
  min-height: 43px;
  border-radius: 14px;
  padding: 10px 14px;
}
.stats-grid {
  gap: 13px;
}
.stat-card {
  min-height: 116px;
  padding: 16px 18px;
  border-radius: 21px;
  box-shadow: 0 10px 24px rgba(34,66,132,.08), inset 0 1px 0 rgba(255,255,255,.85);
}
.stat-number {
  margin-top: 9px;
  font-size: 30px;
}

/* Two-column content area: equal visual weight, no clipped panels */
.content-grid {
  grid-template-columns: minmax(0,.92fr) minmax(0,1.58fr);
  align-items: stretch;
  gap: 16px;
  margin-top: 17px;
}
.panel {
  padding: 18px;
  border-radius: 23px;
  min-width: 0;
  overflow: hidden;
  background: linear-gradient(145deg,rgba(255,255,255,.97),rgba(247,251,255,.94));
  box-shadow: 0 12px 26px rgba(34,66,132,.075), inset 0 1px 0 #fff;
}
.panel-title {
  gap: 10px;
  margin-bottom: 14px;
  min-width: 0;
}
.panel-title-icon {
  width: 42px;
  height: 42px;
  flex: 0 0 42px;
}
.panel-title h3 {
  font-size: 15px;
  line-height: 1.2;
}
.panel-title p {
  font-size: 10.5px;
  line-height: 1.35;
}

/* Child attendance row: explicit columns prevent percentage overflow */
.child-list {
  gap: 9px;
  min-width: 0;
}
.child-card {
  display: grid;
  grid-template-columns: 46px minmax(0,1fr) auto;
  align-items: center;
  gap: 10px;
  min-width: 0;
  padding: 10px 11px;
  border-radius: 16px;
  background: linear-gradient(115deg,#fff 0%,#f4f9ff 100%);
  border: 1px solid #e4edf9;
  box-shadow: 0 4px 11px rgba(36,79,143,.045), inset 0 1px 0 #fff;
}
.child-avatar {
  width: 44px;
  height: 44px;
  border-radius: 13px;
  font-size: 18px;
  background: linear-gradient(145deg,#dff2ff,#acd5ff);
  box-shadow: inset 0 1px 0 rgba(255,255,255,.9);
}
.child-info {
  min-width: 0;
  overflow: hidden;
}
.child-info strong {
  font-size: 11.5px;
  line-height: 1.3;
  white-space: normal;
  overflow-wrap: anywhere;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}
.child-info span {
  font-size: 9.5px;
  line-height: 1.25;
  margin-top: 3px;
  white-space: normal;
}
.child-progress {
  height: 5px;
  margin-top: 6px;
}
.child-percent {
  min-width: 48px;
  text-align: center;
  padding: 7px 8px;
  border-radius: 999px;
  background: linear-gradient(145deg,#e4fff0,#c9f7df);
  border: 1px solid #c9f0dc;
  color: #087a50;
  font-size: 12px;
  line-height: 1;
  white-space: nowrap;
}

/* Recent attendance rows: keep date, text and status within the panel */
.recent-head {
  gap: 12px;
  min-width: 0;
}
.recent-head .panel-title {
  min-width: 0;
}
.filter-select {
  max-width: 125px;
  min-width: 105px;
  flex: 0 0 auto;
}
.records-list {
  gap: 8px;
  min-width: 0;
}
.record-row {
  grid-template-columns: 43px minmax(0,1fr) auto;
  gap: 10px;
  padding: 9px 10px;
  min-width: 0;
  border-radius: 15px;
}
.record-date {
  width: 41px;
  height: 43px;
}
.record-info {
  min-width: 0;
}
.record-info strong {
  white-space: normal;
  overflow-wrap: anywhere;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  line-height: 1.25;
}
.record-info small {
  white-space: normal;
  overflow-wrap: anywhere;
  line-height: 1.3;
}
.status {
  padding: 6px 9px;
  font-size: 9px;
}

/* History table */
.table-panel {
  margin-top: 17px;
  overflow: hidden;
}
.table-panel .section-head {
  align-items: center;
}
.table-wrap {
  width: 100%;
  overflow-x: auto;
  overscroll-behavior-x: contain;
}
.attendance-table {
  min-width: 690px;
}
.attendance-table th,
.attendance-table td {
  white-space: normal;
  overflow-wrap: anywhere;
}
.footer {
  padding-top: 19px;
}

/* Mid-size screens: stack panels before they become cramped */
@media (max-width: 1180px) {
  .content-grid {
    grid-template-columns: minmax(0,1fr);
  }
  .child-card {
    grid-template-columns: 48px minmax(0,1fr) auto;
  }
  .hero-content {
    max-width: 70%;
  }
}

/* Tablet and mobile */
@media (max-width: 760px) {
  .app-main {
    padding-left: 15px;
    padding-right: 15px;
  }
  .top-header {
    min-height: 72px;
    margin-bottom: 13px;
  }
  .header-title h1 {
    font-size: 22px;
  }
  .hero {
    min-height: 168px;
    padding: 22px 20px;
    border-radius: 22px;
  }
  .hero-content {
    max-width: 72%;
  }
  .hero h2 {
    font-size: 26px;
  }
  .hero p {
    font-size: 11px;
    max-width: 450px;
  }
  .hero-art {
    right: 8px;
    width: 145px;
    height: 145px;
  }
  .stats-grid {
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 10px;
  }
  .stat-card {
    min-height: 108px;
  }
  .content-grid {
    grid-template-columns: minmax(0,1fr);
    gap: 13px;
  }
  .panel {
    padding: 15px;
  }
  .child-card {
    grid-template-columns: 44px minmax(0,1fr) auto;
    gap: 9px;
  }
  .recent-head {
    flex-wrap: wrap;
  }
  .recent-head .panel-title {
    flex: 1 1 190px;
  }
  .filter-select {
    max-width: 120px;
  }
}
@media (max-width: 480px) {
  .header-profile strong {
    display: none;
  }
  .hero {
    min-height: 155px;
    padding: 19px 16px;
  }
  .hero-content {
    max-width: 100%;
    padding-right: 75px;
  }
  .hero h2 {
    font-size: 23px;
  }
  .hero p {
    font-size: 10px;
  }
  .hero-art {
    width: 95px;
    height: 112px;
    right: 0;
    bottom: -4px;
  }
  .section-head {
    align-items: stretch;
  }
  .period-controls {
    justify-content: stretch;
  }
  .period-select {
    flex: 1 1 0;
    min-width: 0;
  }
  .child-card {
    grid-template-columns: 39px minmax(0,1fr) auto;
    gap: 8px;
    padding: 9px;
  }
  .child-avatar {
    width: 38px;
    height: 38px;
    font-size: 16px;
  }
  .child-percent {
    min-width: 43px;
    padding: 6px 5px;
    font-size: 11px;
  }
  .record-row {
    grid-template-columns: 40px minmax(0,1fr);
  }
  .record-row .status {
    grid-column: 2;
    justify-self: start;
  }
}



/* Header identity — matched to the My Children header reference */
.top-header {
  min-height: 82px;
  height: auto;
  padding: 12px 0 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  border-bottom: 3px solid transparent;
  border-image: linear-gradient(90deg,#1711a9 0%,#2699dc 55%,#b7ef19 100%) 1;
  margin-bottom: 16px;
}
.header-title h1 {
  margin: 0;
  color: #17118f;
  font-size: 25px;
  line-height: 1.15;
  font-weight: 1000;
  letter-spacing: -.35px;
}
.header-title span {
  display: block;
  margin-top: 5px;
  color: #687895;
  font-size: 12px;
  line-height: 1.2;
  font-weight: 700;
}
.header-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 20px;
  flex: 0 0 auto;
}
.notification-btn {
  width: 53px;
  height: 53px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 1px solid #e0eaf8;
  border-radius: 15px;
  background: linear-gradient(145deg,#f7fbff,#eaf3ff);
  color: #17118f;
  box-shadow: 0 5px 14px rgba(31,71,139,.07), inset 0 1px 0 #fff;
  cursor: pointer;
}
.notification-btn svg {
  width: 25px;
  height: 25px;
}
.notification-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 17px rgba(31,71,139,.12), inset 0 1px 0 #fff;
}
.header-divider {
  width: 1px;
  height: 47px;
  background: #e4e9f1;
}
.header-profile {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 155px;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}
.profile-dot {
  width: 54px;
  height: 54px;
  flex: 0 0 54px;
  border-radius: 50%;
  font-size: 20px;
  background: linear-gradient(145deg,#278ce9 0%,#1710a5 100%);
  box-shadow: 0 5px 12px rgba(31,79,169,.16), inset 0 1px 0 rgba(255,255,255,.25);
}
.profile-copy {
  display: flex;
  flex-direction: column;
  gap: 3px;
  line-height: 1.15;
}
.profile-copy span {
  color: #78849a;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}
.profile-copy strong {
  color: #172b63;
  font-size: 15px;
  font-weight: 1000;
  white-space: nowrap;
}
@media (max-width: 760px) {
  .header-actions { gap: 11px; }
  .notification-btn { width: 45px; height: 45px; border-radius: 13px; }
  .header-divider { height: 40px; }
  .header-profile { min-width: 0; gap: 8px; }
  .profile-dot { width: 43px; height: 43px; flex-basis: 43px; font-size: 17px; }
  .profile-copy span { font-size: 9px; }
  .profile-copy strong { font-size: 12px; }
}
@media (max-width: 430px) {
  .header-actions { gap: 8px; }
  .profile-copy { display: none; }
  .header-divider { height: 34px; }
  .profile-dot { width: 39px; height: 39px; flex-basis: 39px; }
}

  </style>
</head>
<body>
<div class="app-layout">
  <?php include __DIR__ . "/sidebar.php"; ?>
  <style>
    /* Attendance page: keep the shared JAZRO logo clean on the blue sidebar. */
    #sidebar .sidebar-brand .sidebar-logo {
      background: transparent !important;
      padding: 0 !important;
      border-radius: 0 !important;
      box-shadow: none !important;
      filter: drop-shadow(0 0 7px rgba(125,190,255,.34)) drop-shadow(0 5px 12px rgba(0,0,0,.2)) !important;
    }
  </style>
  <button type="button" class="sidebar-backdrop" id="sidebarBackdrop" aria-label="Close navigation" hidden></button>

  <div class="app-main">
    <header class="top-header">
      <div class="header-left">
        <button class="mobile-menu-btn" id="menuToggle" type="button" aria-label="Toggle navigation">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div class="header-title"><h1>Attendance</h1><span>Parent view · Read-only records</span></div>
      </div>
      <div class="header-actions">
        <button class="notification-btn" type="button" aria-label="Notifications" title="Notifications">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
            <path d="M10 21h4"/>
          </svg>
        </button>
        <span class="header-divider" aria-hidden="true"></span>
        <div class="header-profile">
          <div class="profile-dot">P</div>
          <div class="profile-copy"><span>Parent Account</span><strong>Parent</strong></div>
        </div>
      </div>
    </header>

    <main class="page-wrap">
      <section class="hero">
        <div class="hero-content">
          <span class="eyebrow">✦ JAZRO STUDENT ATTENDANCE</span>
          <h2>Every Class Counts.</h2>
          <p>Keep track of your children's class attendance and stay connected with their learning journey.</p>
        </div>
        <div class="hero-art" aria-hidden="true">
          <img src="../assets/images/attentrobot.png" alt="">
        </div>
      </section>

      <div class="section-head">
        <div><h2>Attendance Overview</h2><p id="periodLabel">Loading attendance records…</p></div>
        <div class="period-controls">
          <label class="sr-only" for="yearSelect">Select year</label>
          <select class="filter-select period-select" id="yearSelect" aria-label="Select year"></select>
          <label class="sr-only" for="monthSelect">Select month</label>
          <select class="filter-select period-select" id="monthSelect" aria-label="Select month"></select>
        </div>
      </div>

      <section class="stats-grid" aria-label="Monthly attendance summary">
        <article class="stat-card blue">
          <div class="stat-top"><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 5h16v15H4zM8 3v4M16 3v4M7 11h4M7 15h7" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div>
          <div class="stat-number" id="totalCount">—</div><div class="stat-label">Recorded Sessions</div>
        </article>
        <article class="stat-card green">
          <div class="stat-top"><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6M4 3h16v18H4z" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div>
          <div class="stat-number" id="presentCount">—</div><div class="stat-label">Present</div>
        </article>
        <article class="stat-card rose">
          <div class="stat-top"><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none"><path d="m7 7 10 10M17 7 7 17M4 4h16v16H4z" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div>
          <div class="stat-number" id="absentCount">—</div><div class="stat-label">Absent</div>
        </article>
        <article class="stat-card amber">
          <div class="stat-top"><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div>
          <div class="stat-number" id="attendanceRate">—</div><div class="stat-label">Overall Attendance</div>
        </article>
      </section>

      <section class="content-grid">
        <article class="panel">
          <div class="panel-title">
            <span class="panel-title-icon"><svg viewBox="0 0 24 24" fill="none"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M17 9a2 2 0 1 0 0-4M17 14a5 5 0 0 1 4 5"/></svg></span>
            <div><h3>Children's Attendance</h3><p>Monthly attendance by child</p></div>
          </div>
          <div class="child-list" id="childList"><div class="loading">Loading children's attendance…</div></div>
        </article>

        <article class="panel">
          <div class="recent-head">
            <div class="panel-title" style="margin:0">
              <span class="panel-title-icon green"><svg viewBox="0 0 24 24" fill="none"><path d="M5 4h14v17H5zM8 2v4M16 2v4M8 12l2.5 2.5L16 9"/></svg></span>
              <div><h3>Recent Attendance</h3><p>Latest records from all children</p></div>
            </div>
            <select class="filter-select" id="statusFilter" aria-label="Filter attendance status">
              <option value="all">All Status</option><option>Present</option><option>Absent</option><option>Late</option><option>Excused</option>
            </select>
          </div>
          <div class="records-list" id="recentList"><div class="loading">Loading recent records…</div></div>
        </article>
      </section>

      <section class="panel table-panel">
        <div class="section-head" style="margin:0 0 12px">
          <div><h2>Attendance History</h2><p id="historySubtitle">All recorded sessions for the selected month</p></div>
          <span class="period-chip" id="recordCount">0 records</span>
        </div>
        <div class="table-wrap">
          <table class="attendance-table">
            <thead><tr><th>Date</th><th>Student</th><th>Class</th><th>Topic</th><th>Status</th><th>Remark</th></tr></thead>
            <tbody id="historyBody"><tr><td colspan="6" class="loading">Loading attendance history…</td></tr></tbody>
          </table>
        </div>
      </section>
      <div class="footer">JAZRO © <span id="footerYear"></span> · Learning & Student Progress Portal</div>
    </main>
  </div>
</div>

<script>
(() => {
  "use strict";
  const API_URL = "../api/get-attendance.php";
  const $ = (id) => document.getElementById(id);
  let yearRecords = [];
  let selectedMonthRecords = [];
  const now = new Date();
  const currentYear = now.getFullYear();
  const currentMonth = now.getMonth() + 1;

  const sidebarYear = document.getElementById("sidebarYear");
  if (sidebarYear) sidebarYear.textContent = currentYear;
  document.querySelectorAll("[data-sidebar-page]").forEach((item) => {
    const active = item.dataset.sidebarPage === "attendance";
    item.classList.toggle("active", active);
    if (active) item.setAttribute("aria-current", "page");
    else item.removeAttribute("aria-current");
  });
  $("footerYear").textContent = currentYear;

  function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, ch => ({
      "&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"
    }[ch]));
  }
  function statusClass(status) { return String(status || "").trim().toLowerCase(); }
  function formatDate(dateString) {
    if (!dateString) return {day:"—", month:"", full:"—"};
    const date = new Date(dateString + "T00:00:00");
    return {
      day: date.toLocaleDateString("en-MY", {day:"2-digit"}),
      month: date.toLocaleDateString("en-MY", {month:"short"}),
      full: date.toLocaleDateString("en-MY", {day:"2-digit",month:"short",year:"numeric"})
    };
  }
  function monthName(month) {
    return new Date(2000, month - 1, 1).toLocaleDateString("en-MY", {month:"long"});
  }
  function setupPeriodSelectors() {
    $("yearSelect").innerHTML = `<option value="${currentYear}">${currentYear}</option>`;
    $("monthSelect").innerHTML = Array.from({length:12}, (_, i) => {
      const month = i + 1;
      return `<option value="${month}" ${month === currentMonth ? "selected" : ""}>${monthName(month)}</option>`;
    }).join("");
    $("yearSelect").addEventListener("change", loadYear);
    $("monthSelect").addEventListener("change", applyMonth);
  }
  function summarize(records) {
    const summary = {total:records.length, present:0, absent:0, late:0, excused:0, percentage:0};
    const children = new Map();
    records.forEach(record => {
      const status = statusClass(record.attendance_status);
      if (Object.prototype.hasOwnProperty.call(summary, status) && status !== "total") summary[status]++;
      const id = String(record.student_id);
      if (!children.has(id)) children.set(id, {
        student_id:record.student_id, student_name:record.student_name,
        total:0, present:0, absent:0, late:0, excused:0, percentage:0
      });
      const child = children.get(id);
      child.total++;
      if (Object.prototype.hasOwnProperty.call(child, status)) child[status]++;
    });
    summary.percentage = summary.total ? Math.round(summary.present / summary.total * 1000) / 10 : 0;
    const childList = Array.from(children.values()).map(child => {
      child.percentage = child.total ? Math.round(child.present / child.total * 1000) / 10 : 0;
      return child;
    });
    return {summary, children:childList};
  }
  function renderStats(summary) {
    $("totalCount").textContent = summary.total;
    $("presentCount").textContent = summary.present;
    $("absentCount").textContent = summary.absent;
    $("attendanceRate").textContent = `${Number(summary.percentage || 0)}%`;
  }
  function renderChildren(children) {
    const host = $("childList");
    if (!children.length) {
      host.innerHTML = '<div class="empty-note">No attendance records found for your children in this month.</div>';
      return;
    }
    host.innerHTML = children.map(child => {
      const pct = Math.max(0, Math.min(100, Number(child.percentage || 0)));
      const initial = escapeHTML((child.student_name || "S").trim().charAt(0).toUpperCase());
      return `<div class="child-card"><div class="child-avatar">${initial}</div>
        <div class="child-info"><strong title="${escapeHTML(child.student_name)}">${escapeHTML(child.student_name)}</strong>
        <span>${child.present} present · ${child.absent} absent · ${child.total} records</span>
        <div class="child-progress"><span style="width:${pct}%"></span></div></div>
        <div class="child-percent">${pct}%</div></div>`;
    }).join("");
  }
  function renderRecent(records) {
    const host = $("recentList");
    if (!records.length) {
      host.innerHTML = '<div class="empty-note">No attendance records for this month.</div>';
      return;
    }
    host.innerHTML = records.slice(0,6).map(record => {
      const date = formatDate(record.session_date);
      return `<div class="record-row"><div class="record-date"><strong>${date.day}</strong><span>${date.month}</span></div>
        <div class="record-info"><strong title="${escapeHTML(record.student_name)}">${escapeHTML(record.student_name)}</strong>
        <small>${escapeHTML(record.class_code || record.class_name || "Class")} · ${escapeHTML(record.topic || record.group_topic || "Class session")} · ${date.full}</small></div>
        <span class="status ${statusClass(record.attendance_status)}">${escapeHTML(record.attendance_status)}</span></div>`;
    }).join("");
  }
  function renderHistory(records) {
    $("recordCount").textContent = `${records.length} ${records.length === 1 ? "record" : "records"}`;
    $("historyBody").innerHTML = records.length ? records.map(record => {
      const date = formatDate(record.session_date);
      return `<tr><td>${date.full}</td><td>${escapeHTML(record.student_name)}</td>
        <td>${escapeHTML(record.class_code || record.class_name || "—")}</td>
        <td>${escapeHTML(record.topic || record.group_topic || "—")}</td>
        <td><span class="status ${statusClass(record.attendance_status)}">${escapeHTML(record.attendance_status)}</span></td>
        <td class="remark">${escapeHTML(record.remark || "—")}</td></tr>`;
    }).join("") : '<tr><td colspan="6" class="empty-note">No attendance records available for this month.</td></tr>';
  }
  function applyFilter() {
    const status = $("statusFilter").value.toLowerCase();
    const filtered = status === "all" ? selectedMonthRecords :
      selectedMonthRecords.filter(record => statusClass(record.attendance_status) === status);
    renderRecent(filtered);
    renderHistory(filtered);
  }
  function applyMonth() {
    const month = Number($("monthSelect").value);
    const year = Number($("yearSelect").value);
    selectedMonthRecords = yearRecords.filter(record => {
      const date = new Date(record.session_date + "T00:00:00");
      return date.getFullYear() === year && date.getMonth() + 1 === month;
    });
    const {summary, children} = summarize(selectedMonthRecords);
    const label = `${monthName(month)} ${year}`;
    $("periodLabel").textContent = `Combined attendance for all children · ${label}`;
    $("historySubtitle").textContent = `All recorded sessions for ${label}`;
    renderStats(summary);
    renderChildren(children);
    applyFilter();
  }
  async function loadYear() {
    const year = Number($("yearSelect").value);
    $("periodLabel").textContent = `Loading attendance records for ${year}…`;
    $("childList").innerHTML = '<div class="loading">Loading children’s attendance…</div>';
    $("recentList").innerHTML = '<div class="loading">Loading attendance records…</div>';
    try {
      const response = await fetch(`${API_URL}?year=${encodeURIComponent(year)}`, {
        method:"GET", credentials:"same-origin", headers:{"Accept":"application/json"}
      });
      if (response.status === 401) { window.location.replace("../index.html"); return; }
      const data = await response.json();
      if (!response.ok || !data.success) throw new Error(data.message || "Unable to load attendance.");
      yearRecords = data.records || [];
      applyMonth();
    } catch (error) {
      console.error("Attendance load error:", error);
      const message = escapeHTML(error.message || "Something went wrong while loading attendance.");
      $("childList").innerHTML = `<div class="error-box">${message}</div>`;
      $("recentList").innerHTML = `<div class="error-box">${message}</div>`;
      $("historyBody").innerHTML = `<tr><td colspan="6" class="error-box">${message}</td></tr>`;
    }
  }
  $("statusFilter").addEventListener("change", applyFilter);
  const sidebar = document.getElementById("sidebar");
  const menuToggle = document.getElementById("menuToggle");
  const sidebarBackdrop = document.getElementById("sidebarBackdrop");
  const closeSidebar = () => {
    if (!sidebar || !sidebarBackdrop || !menuToggle) return;
    sidebar.classList.remove("open");
    sidebarBackdrop.hidden = true;
    menuToggle.setAttribute("aria-expanded", "false");
    menuToggle.setAttribute("aria-label", "Open navigation");
  };
  const openSidebar = () => {
    if (!sidebar || !sidebarBackdrop || !menuToggle) return;
    sidebar.classList.add("open");
    sidebarBackdrop.hidden = false;
    menuToggle.setAttribute("aria-expanded", "true");
    menuToggle.setAttribute("aria-label", "Close navigation");
  };
  if (menuToggle) {
    menuToggle.addEventListener("click", () => {
      sidebar && sidebar.classList.contains("open") ? closeSidebar() : openSidebar();
    });
  }
  if (sidebarBackdrop) sidebarBackdrop.addEventListener("click", closeSidebar);
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeSidebar();
  });
  const sidebarLogout = document.getElementById("sidebarLogout");
  if (sidebarLogout) {
    sidebarLogout.addEventListener("click", () => {
      window.location.href = "../logout.php";
    });
  }
  setupPeriodSelectors();
  loadYear();
})();
</script>
</body>
</html>
