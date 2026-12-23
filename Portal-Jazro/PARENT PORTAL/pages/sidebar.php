<?php
/* JAZRO shared sidebar component.
   Usage from pages in this folder:
   sidebar.php?type=parent  or  sidebar.php?type=student
*/
$type = isset($_GET['type']) ? strtolower(trim($_GET['type'])) : 'parent';
if (!in_array($type, ['parent', 'student'], true)) {
    http_response_code(400);
    exit('Invalid sidebar type.');
}
?>
<style>
:root { --jazro-sidebar-width: 245px; }
.sidebar {
  position: fixed !important; inset: 0 auto 0 0 !important; z-index: 1000 !important;
  width: var(--jazro-sidebar-width) !important; height: 100vh !important; height: 100dvh !important;
  min-height: 0 !important; box-sizing: border-box !important;
  display: flex !important; flex-direction: column !important; overflow: hidden !important;
  padding: clamp(5px,1vh,10px) 13px clamp(8px,1.2vh,14px) !important;
  background: linear-gradient(165deg,#0800a4 0%,#1116ac 52%,#1915ad 100%) !important;
  box-shadow: 8px 0 32px rgba(8,0,164,.22) !important; color: #fff !important;
  font-family: inherit !important;
}
.sidebar * { box-sizing: border-box; }
.sidebar-brand { height: clamp(78px,15vh,128px) !important; flex: 0 0 auto !important; display:flex !important; align-items:center !important; justify-content:center !important; margin:0 !important; padding:2px 5px !important; border:0 !important; background:transparent !important; }
.sidebar-logo { display:block !important; width:100% !important; max-width:250px !important; height:100% !important; object-fit:contain !important; object-position:center !important; margin:0 auto !important; filter:drop-shadow(0 0 7px rgba(125,190,255,.34)) drop-shadow(0 5px 12px rgba(0,0,0,.2)) !important; }
.sidebar-divider { width:100% !important; height:1px !important; flex:0 0 auto !important; margin:clamp(12px,2.1vh,20px) 0 clamp(8px,1.4vh,14px) !important; background:rgba(255,255,255,.18) !important; }
.sidebar-nav { display:flex !important; flex:1 1 auto !important; min-height:0 !important; flex-direction:column !important; gap:clamp(5px,.9vh,11px) !important; justify-content:space-evenly !important; margin:0 !important; padding:0 0 2px !important; overflow:visible !important; }
.sidebar-nav .nav-section-label { display:block !important; flex:0 0 auto !important; margin:clamp(4px,.7vh,8px) 0 clamp(3px,.6vh,7px) !important; padding:5px 15px !important; color:#c9d8ff !important; font-size:10px !important; font-weight:900 !important; letter-spacing:1.8px !important; line-height:1.2 !important; white-space:nowrap !important; }
.sidebar-nav .section-divider { margin:clamp(3px,.65vh,7px) 0 !important; }
.sidebar .nav-item { position:relative !important; width:calc(100% - 16px) !important; min-height:clamp(42px,6.5vh,56px) !important; flex:0 0 auto !important; display:flex !important; align-items:center !important; gap:12px !important; margin:1px 8px !important; padding:8px 13px !important; border:1px solid transparent !important; border-radius:15px !important; background:transparent !important; color:#f4f7ff !important; text-align:left !important; font-family:inherit !important; font-size:13px !important; font-weight:800 !important; line-height:1.2 !important; text-decoration:none !important; cursor:pointer !important; white-space:nowrap !important; transition:background .2s ease,box-shadow .2s ease,transform .2s ease !important; }
.sidebar .nav-item.active { color:#fff !important; background:linear-gradient(105deg,#0753bf 0%,#1116ac 58%,#1915ad 100%) !important; border-color:rgba(184,218,255,.78) !important; box-shadow:0 0 0 1px rgba(255,255,255,.12),0 7px 18px rgba(3,15,116,.3),inset 0 1px 0 rgba(255,255,255,.34) !important; }
.sidebar .nav-item.active::before { content:""; position:absolute; left:0; top:50%; width:4px; height:26px; transform:translateY(-50%); border-radius:0 4px 4px 0; background:#a8e65c; box-shadow:0 0 12px rgba(168,230,92,.65); }
.sidebar .nav-item:not(.active):hover { background:rgba(255,255,255,.12) !important; border-color:rgba(184,213,255,.18) !important; }
.sidebar .nav-icon { width:27px !important; height:27px !important; flex:0 0 27px !important; display:grid !important; place-items:center !important; color:#e5f2ff !important; }
.sidebar .nav-icon svg { display:block !important; width:23px !important; height:23px !important; fill:none !important; stroke:currentColor !important; stroke-width:1.8 !important; stroke-linecap:round !important; stroke-linejoin:round !important; }
.sidebar .nav-item[hidden], .sidebar [hidden] { display:none !important; }
.sidebar-bottom { flex:0 0 auto !important; margin-top:auto !important; }
.sidebar-bottom .sidebar-divider { margin:4px 0 7px !important; }
.sidebar-backdrop { position:fixed !important; inset:0 !important; z-index:999 !important; border:0 !important; background:rgba(8,15,55,.42) !important; }
.sidebar-backdrop[hidden] { display:none !important; }
.app-main { margin-left:var(--jazro-sidebar-width) !important; min-width:0 !important; }
@media (max-height:700px) {
 .sidebar-brand { height:clamp(62px,11vh,84px) !important; }
 .sidebar-nav { gap:clamp(7px,1vh,10px) !important; justify-content:flex-start !important; }
 .sidebar-nav .nav-section-label { margin:1px 0 2px !important; padding:4px 15px !important; font-size:9px !important; }
 .sidebar .nav-item { min-height:clamp(34px,5.2vh,42px) !important; padding:5px 10px !important; font-size:12px !important; }
 .sidebar .nav-icon { width:24px !important; height:24px !important; flex-basis:24px !important; }
 .sidebar .nav-icon svg { width:21px !important; height:21px !important; }
 .sidebar .section-divider { margin:2px 0 !important; }
}
@media (max-width:700px) {
 .sidebar { width:245px !important; transform:translateX(-102%); transition:transform .25s ease; }
 .sidebar.open { transform:translateX(0); }
 .app-main { margin-left:0 !important; }
}
/* Keep menu items grouped naturally; never distribute them across the full sidebar height. */
.sidebar .sidebar-nav { justify-content:flex-start !important; align-content:flex-start !important; }
.sidebar .sidebar-nav > .nav-section-label { margin-top:8px !important; margin-bottom:8px !important; }
.sidebar .sidebar-nav > .nav-item { flex:0 0 auto !important; }
.sidebar .sidebar-nav > .section-divider { flex:0 0 1px !important; }
@media (max-height:700px) {
  .sidebar .sidebar-nav { gap:8px !important; }
  .sidebar .sidebar-nav > .nav-section-label { margin-top:3px !important; margin-bottom:4px !important; }
}

/* Compact-height layout: keep every student menu item visible above logout. */
@media (max-height:560px) {
  .sidebar {
    padding: 4px 11px 5px !important;
  }
  .sidebar-brand {
    height: 64px !important;
    max-height: 64px !important;
    padding: 0 8px !important;
  }
  .sidebar-logo {
    max-width: 190px !important;
  }
  .sidebar > .sidebar-divider {
    margin: 5px 0 4px !important;
  }
  .sidebar-nav {
    gap: 2px !important;
    justify-content: flex-start !important;
    overflow: visible !important;
  }
  .sidebar-nav .nav-section-label {
    margin: 2px 0 !important;
    padding: 3px 12px !important;
    font-size: 9px !important;
    line-height: 1.1 !important;
  }
  .sidebar-nav .section-divider {
    margin: 3px 0 !important;
  }
  .sidebar .nav-item {
    min-height: 32px !important;
    height: 32px !important;
    padding: 4px 10px !important;
    margin: 0 6px !important;
    gap: 9px !important;
    font-size: 11px !important;
    border-radius: 11px !important;
  }
  .sidebar .nav-icon {
    width: 22px !important;
    height: 22px !important;
    flex-basis: 22px !important;
  }
  .sidebar .nav-icon svg {
    width: 19px !important;
    height: 19px !important;
  }
  .sidebar-bottom {
    margin-top: 3px !important;
  }
  .sidebar-bottom .sidebar-divider {
    margin: 3px 0 4px !important;
  }
  .sidebar-bottom .nav-item {
    min-height: 31px !important;
    height: 31px !important;
  }
  .sidebar-footer {
    margin: 2px 0 0 !important;
    font-size: 9px !important;
    line-height: 1.1 !important;
  }
}


/* Final menu alignment fix: each link/button occupies its own row. */
.sidebar .sidebar-nav {
  display: flex !important;
  flex-direction: column !important;
  align-items: stretch !important;
  justify-content: flex-start !important;
  gap: 5px !important;
  overflow: visible !important;
  position: relative !important;
}
.sidebar .sidebar-nav > .nav-item,
.sidebar .sidebar-nav > a.nav-item,
.sidebar .sidebar-nav > button.nav-item {
  display: flex !important;
  position: relative !important;
  float: none !important;
  clear: both !important;
  inset: auto !important;
  transform: none !important;
  width: calc(100% - 12px) !important;
  min-width: 0 !important;
  height: 42px !important;
  min-height: 42px !important;
  max-height: 42px !important;
  flex: 0 0 42px !important;
  margin: 0 6px !important;
  padding: 5px 10px !important;
  line-height: 1.15 !important;
  white-space: nowrap !important;
  overflow: visible !important;
}
.sidebar .sidebar-nav > .nav-item > span:last-child {
  display: block !important;
  position: static !important;
  min-width: 0 !important;
  white-space: nowrap !important;
  line-height: 1.15 !important;
}
.sidebar .sidebar-nav > .section-divider {
  display: block !important;
  position: static !important;
  width: 100% !important;
  height: 1px !important;
  flex: 0 0 1px !important;
  margin: 3px 0 !important;
}
.sidebar .sidebar-nav > .nav-section-label {
  display: block !important;
  position: static !important;
  flex: 0 0 auto !important;
  height: auto !important;
  line-height: 1.2 !important;
  margin: 3px 0 !important;
  white-space: nowrap !important;
}
.sidebar .sidebar-nav > #recordingSidebar[hidden] {
  display: none !important;
}
@media (max-height:560px) {
  .sidebar .sidebar-nav { gap: 3px !important; }
  .sidebar .sidebar-nav > .nav-item,
  .sidebar .sidebar-nav > a.nav-item,
  .sidebar .sidebar-nav > button.nav-item {
    height: 34px !important;
    min-height: 34px !important;
    max-height: 34px !important;
    flex-basis: 34px !important;
    padding: 4px 9px !important;
    font-size: 11px !important;
  }
  .sidebar .sidebar-nav > .nav-section-label { margin: 2px 0 !important; }
  .sidebar .sidebar-nav > .section-divider { margin: 2px 0 !important; }
}

@media (prefers-reduced-motion:reduce) { .sidebar, .sidebar .nav-item { transition:none !important; } }
</style>
<?php if ($type === 'parent'): ?>
<aside class="sidebar" id="sidebar" aria-label="Parent navigation">
  <div class="sidebar-brand"><img src="../assets/images/branding/logo-jazro.png" alt="JAZRO Learning &amp; Student Progress Portal" class="sidebar-logo"></div>
  <div class="sidebar-divider"></div>
  <nav class="sidebar-nav parent-sidebar-nav" aria-label="Main navigation">
    <span class="nav-section-label">MAIN MENU</span>
    <a href="dashboard.php" class="nav-item" data-sidebar-page="dashboard"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg></span><span>Dashboard</span></a>
    <a href="my-children.html" class="nav-item" data-sidebar-page="my-children"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/><path d="M2.8 20v-1.2a6.2 6.2 0 0 1 12.4 0V20zM16 5.2a3.1 3.1 0 0 1 0 5.9M18 14.2a5.2 5.2 0 0 1 3.2 4.8V20h-3"/></svg></span><span>My Children</span></a>
    <a href="attendance-records.php" class="nav-item" data-sidebar-page="attendance"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 9h18M8 14l2.2 2.2L16 12"/></svg></span><span>Attendance</span></a>
  </nav>
  <div class="sidebar-bottom"><div class="sidebar-divider"></div>
    <button type="button" class="nav-item logout-item" id="sidebarLogout"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M12 3h6a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3h-6"/></svg></span><span>Log Out</span></button>
    <p class="sidebar-footer">JAZRO © <span id="sidebarYear"></span></p>
  </div>
</aside>
<?php else: ?>
<aside class="sidebar" id="sidebar" aria-label="Student learning navigation">
  <div class="sidebar-brand"><img src="../assets/images/branding/logo-jazro.png" alt="JAZRO Learning &amp; Student Progress Portal" class="sidebar-logo"></div>
  <div class="sidebar-divider"></div>
  <nav class="sidebar-nav student-sidebar-nav" aria-label="Student learning navigation">
    <span class="nav-section-label">MAIN MENU</span>
    <a href="dashboard.php" class="nav-item" data-sidebar-page="dashboard"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg></span><span>Dashboard</span></a>
    <a href="my-children.html" class="nav-item" data-sidebar-page="my-children"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/><path d="M2.8 20v-1.2a6.2 6.2 0 0 1 12.4 0V20zM16 5.2a3.1 3.1 0 0 1 0 5.9M18 14.2a5.2 5.2 0 0 1 3.2 4.8V20h-3"/></svg></span><span>My Children</span></a>
    <a href="attendance-records.php" class="nav-item" data-sidebar-page="attendance"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 9h18M8 14l2.2 2.2L16 12"/></svg></span><span>Attendance</span></a>
    <div class="sidebar-divider section-divider"></div>
    <span class="nav-section-label">STUDENT LEARNING</span>
    <a href="child-dashboard.html" class="nav-item" data-sidebar-page="student-progress"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 11h8M8 15h5"/></svg></span><span>Student Progress</span></a>
    <button type="button" class="nav-item module-nav" data-module="notes" data-sidebar-page="class-notes"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5zM4 4.5v17M8 6h8M8 10h8M8 14h6"/></svg></span><span>Class Notes</span></button>
    <button type="button" class="nav-item module-nav" data-module="assessments" data-sidebar-page="assessments"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="18" rx="2"/><path d="M9 4V2h6v2M8 10l1.5 1.5L12 9M14 11h2M8 16l1.5 1.5L12 15M14 17h2"/></svg></span><span>Assessments</span></button>
    <button type="button" class="nav-item module-nav" data-module="achievements" data-sidebar-page="achievements"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 3h10v5a5 5 0 0 1-10 0zM7 5H4v2a4 4 0 0 0 4 4M17 5h3v2a4 4 0 0 1-4 4M12 13v4M8 21h8M9 17h6"/></svg></span><span>Achievements</span></button>
    <button type="button" class="nav-item module-nav" data-module="recordings" data-sidebar-page="online-recordings" id="recordingSidebar" hidden><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="13" height="14" rx="2"/><path d="m16 10 5-3v10l-5-3z"/></svg></span><span>Online Recordings</span></button>
  </nav>
  <div class="sidebar-bottom"><div class="sidebar-divider"></div>
    <button type="button" class="nav-item logout-item" id="sidebarLogout"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M12 3h6a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3h-6"/></svg></span><span>Log Out</span></button>
    <p class="sidebar-footer">JAZRO © <span id="sidebarYear"></span></p>
  </div>
</aside>
<?php endif; ?>
