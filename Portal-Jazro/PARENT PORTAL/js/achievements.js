/* JAZRO ACHIEVEMENTS - HTML/CSS CERTIFICATE AND REPORT CARD TEMPLATES
   Frontend templates only. Connect actual certificate/report records before production use. */
let currentClassType = "physical";
let currentPrintTarget = "";
let publishedReportCards = [];

const certificateTemplates = {
  award: {
    title: "Certificate of Award – Innovator",
    type: "award",
    description: "Physical class · Gold Innovator award certificate",
    html: () => `
      <article class="cert-sheet cert-award">
        <div class="award-frame"><div class="award-inner-frame">
          <div class="award-stars" aria-hidden="true"><span>★</span><span>★</span><span>★</span></div>
          <div class="award-innovator">INNOVATOR</div>
          <div class="cert-jazro-logo"><span class="jazro-chip">✺</span><b>JAZRO</b></div>
          <h2>CERTIFICATE OF AWARD</h2>
          <p class="cert-intro">THIS CERTIFICATE IS PRESENTED TO:</p>
          <div class="cert-name-line"></div>
          <p class="cert-intro">IN RECOGNITION OF ACHIEVEMENT IN</p>
          <div class="cert-course-line"></div>
          <div class="cert-signature"><span class="signature-script">〰</span><span class="signature-rule"></span><b>DZULFARQEISH BIN ZAINUDDIN</b><small>JAZRO'S MANAGING DIRECTOR</small></div>
        </div></div>
      </article>`
  },
  physical: {
    title: "Sijil Penghargaan – Physical",
    type: "physical",
    description: "Physical class · Blue robotics appreciation certificate",
    html: () => `
      <article class="cert-sheet cert-physical">
        <div class="physical-circuit circuit-left">✣ · · · ·</div><div class="physical-circuit circuit-right">· · · · ✣</div>
        <div class="physical-logo"><span class="jazro-chip">✺</span><b>JAZRO</b></div>
        <div class="robot-decoration robot-left">🤖</div><div class="robot-decoration robot-right">🤖</div>
        <h2>SIJIL PENGHARGAAN</h2>
        <div class="physical-ribbon">Sijil ini dianugerahkan kepada</div>
        <div class="physical-name-line"></div>
        <p class="physical-copy">yang telah mengikuti</p>
        <div class="physical-course-line"></div>
        <p class="physical-copy organiser">yang dianjurkan oleh</p>
        <strong class="academy-name">JAZRO ROBOTIC ACADEMY</strong>
        <div class="physical-signatures"><div><span></span><b>MOHD YASSER RABANIE B JAMALUDDIN</b><small>KETUA TEKNIKAL JAZRO</small></div><div><span></span><b>DZULFARQEISH BIN ZAINUDDIN</b><small>KETUA PENGURUS JAZRO</small></div></div>
      </article>`
  },
  online: {
    title: "Sijil Penghargaan – Online",
    type: "online",
    description: "Online class · Black, blue and gold appreciation certificate",
    html: () => `
      <article class="cert-sheet cert-online">
        <div class="online-gold-top"></div>
        <div class="online-partners"><b>✺ JAZRO</b><b class="partner-md">MD</b><b class="partner-mdec">MDEC</b></div>
        <h2>SIJIL PENGHARGAAN</h2>
        <div class="online-ribbon">Sekalung tahniah kepada</div>
        <div class="online-name-line"></div>
        <p>kerana telah menunjukkan pencapaian dalam</p>
        <div class="online-course-line"></div>
        <p class="online-date">pada<br><span>________________________</span></p>
        <strong class="online-academy">JAZRO ROBOTIC ACADEMY<br><small>ONLINE PLATFORM</small></strong>
        <div class="online-signatures"><div><span></span><b>NUR AIMI NADHIRAH BINTI ZAINUDIN</b><small>KETUA OPERASI JAZRO</small></div><div><span></span><b>Ir. DZULFARQEISH BIN ZAINUDDIN</b><small>KETUA PENGURUS JAZRO</small></div></div>
        <div class="online-gold-bottom"></div>
      </article>`
  }
};

document.addEventListener("DOMContentLoaded", () => {
  setupTabs();
  setupTermSelector();
  setupCertificatePreview();
  setupPrintButtons();
  setupNavigation();
  setupNotifications();
  setupMobileSidebar();
  setupLogout();
  updateYear();
  loadStudentPreview();
});

async function loadStudentPreview() {
  const selectedId = sessionStorage.getItem("jazroSelectedStudentId");
  const recordingSidebar = document.getElementById("recordingSidebar");
  if (recordingSidebar) recordingSidebar.hidden = true;
  if (!selectedId) {
    setStudentPreview("Selected Student", "Class details unavailable", "../assets/images/pfp-boy.png");
    renderCertificateTemplates("physical");
    return;
  }

  try {
    const childrenResponse = await fetch("../get-children.php", { credentials: "same-origin" });
    if (childrenResponse.status === 401) { window.location.replace("../index.html"); return; }
    if (!childrenResponse.ok) throw new Error("Unable to load student list.");
    const childrenData = await childrenResponse.json();
    const student = Array.isArray(childrenData.children)
      ? childrenData.children.find(item => String(item.student_id) === String(selectedId)) : null;
    if (!childrenData.success || !student) throw new Error("Selected student was not found.");

    const gender = String(student.gender || "").toLowerCase();
    const photo = (gender === "female" || gender === "girl") ? "../assets/images/pfp-girl.png" : "../assets/images/pfp-boy.png";
    setStudentPreview(student.student_name || "Student", student.class_name || "Class not assigned", photo);

    // Reuse the class-type endpoint already used by the Class Notes page.
    try {
      const classResponse = await fetch(`get-class-notes.php?student_id=${encodeURIComponent(selectedId)}`, {
        credentials: "same-origin", headers: { "Accept": "application/json" }
      });
      if (classResponse.status === 401) { window.location.replace("../index.html"); return; }
      if (classResponse.ok) {
        const classData = await classResponse.json();
        currentClassType = String(classData.class_type || "physical").toLowerCase() === "online" ? "online" : "physical";
      }
      if (recordingSidebar) recordingSidebar.hidden = currentClassType !== "online";
    } catch (classError) {
      console.warn("Unable to determine class type; showing physical certificate templates by default.", classError);
    }
    renderCertificateTemplates(currentClassType);
    await loadPublishedReportCards(selectedId);
  } catch (error) {
    console.error("Achievements student preview:", error);
    setStudentPreview("Selected Student", "Unable to load class details", "../assets/images/pfp-boy.png");
    renderCertificateTemplates(currentClassType);
  }
}

function setStudentPreview(name, className, photoPath) {
  const nameEl = document.getElementById("studentName");
  const classEl = document.getElementById("studentClass");
  const photoEl = document.getElementById("studentPhoto");
  const headerEl = document.getElementById("headerStudentTitle");
  if (nameEl) nameEl.textContent = name;
  if (classEl) classEl.textContent = className;
  if (photoEl) { photoEl.src = photoPath; photoEl.alt = name; }
  if (headerEl) headerEl.textContent = name + " · Achievements";
  document.title = name + " Achievements | JAZRO Parent Portal";
}

function renderCertificateTemplates(classType) {
  const grid = document.getElementById("certificateGrid");
  const label = document.getElementById("certificateClassLabel");
  if (!grid) return;
  const keys = classType === "online" ? ["online"] : ["award", "physical"];
  if (label) label.textContent = classType === "online" ? "ONLINE STUDENT CERTIFICATE" : "PHYSICAL STUDENT CERTIFICATES";
  grid.innerHTML = keys.map(key => {
    const item = certificateTemplates[key];
    return `<article class="certificate-card">
      <div class="certificate-thumb">${item.html()}</div>
      <div class="certificate-details"><div><h4>${item.title}</h4><p>${item.description}</p></div><button type="button" class="outline-button preview-certificate" data-template="${key}">Preview</button></div>
    </article>`;
  }).join("");
}

function setupTabs() {
  const certTab = document.getElementById("certificatesTab");
  const reportTab = document.getElementById("reportsTab");
  const certPanel = document.getElementById("certificatesPanel");
  const reportPanel = document.getElementById("reportsPanel");
  if (!certTab || !reportTab || !certPanel || !reportPanel) return;
  function activate(which) {
    const certificates = which === "certificates";
    certTab.classList.toggle("active", certificates);
    reportTab.classList.toggle("active", !certificates);
    certTab.setAttribute("aria-selected", String(certificates));
    reportTab.setAttribute("aria-selected", String(!certificates));
    certPanel.hidden = !certificates;
    reportPanel.hidden = certificates;
  }
  certTab.addEventListener("click", () => activate("certificates"));
  reportTab.addEventListener("click", () => activate("reports"));
}

function setupTermSelector() { /* Report cards are selected from the published list. */ }

async function loadPublishedReportCards(studentId) {
  const status = document.getElementById("reportCardStatus");
  const list = document.getElementById("reportCardList");
  if (!status || !list) return;
  status.className = "report-card-status report-status-loading";
  status.innerHTML = `<span class="status-spinner" aria-hidden="true"></span><span>Loading your child's report cards...</span>`;
  try {
    const response = await fetch(`../get-parent-report-cards.php?student_id=${encodeURIComponent(studentId)}`, { credentials: "same-origin", headers: { "Accept": "application/json" } });
    if (response.status === 401) { window.location.replace("../index.html"); return; }
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || "Unable to load report cards.");
    publishedReportCards = Array.isArray(data.report_cards) ? data.report_cards : [];
    renderPublishedReportCards();
  } catch (error) {
    status.className = "report-card-status report-status-error";
    status.textContent = error.message || "Unable to load report cards right now. Please try again later.";
    list.innerHTML = "";
  }
}

function renderPublishedReportCards() {
  const status = document.getElementById("reportCardStatus");
  const list = document.getElementById("reportCardList");
  const view = document.getElementById("publishedReportView");
  if (!status || !list) return;
  if (!publishedReportCards.length) {
    status.className = "report-card-status report-status-pending";
    status.innerHTML = `
      <div class="pending-status-icon" aria-hidden="true"><img src="../assets/images/achievements/empty-achievements.png" alt=""></div>
      <div class="pending-status-copy">
        <span class="pending-eyebrow">AWAITING PUBLICATION</span>
        <h4>Your report card is not available yet</h4>
        <p>JAZRO Admin is preparing your child's report card. Once it has been reviewed and published, you can view it here.</p>
        <span class="pending-status-foot"><i></i> This section will update when a report card is published.</span>
      </div>`;
    list.innerHTML = "";
    if (view) view.hidden = true;
    return;
  }
  status.className = "report-card-status report-status-ready";
  status.innerHTML = `<span class="ready-status-icon" aria-hidden="true">✓</span><div><strong>Your published report cards are ready.</strong><small>Select a report card below to view the full details.</small></div>`;
  list.innerHTML = publishedReportCards.map((card, index) => {
    const classLabel = card.academic_term || card.class_name || card.class_code || "JAZRO Class";
    const date = card.report_date ? formatReportDate(card.report_date) : "Date not provided";
    const grade = card.grade ? `Grade ${escapeHTML(card.grade)}` : "Official report card";
    const score = card.overall_score !== null && card.overall_score !== undefined ? `${Number(card.overall_score).toFixed(1)}%` : "Score unavailable";
    return `<article class="report-card-list-item">
      <div class="report-card-list-icon" aria-hidden="true"><img src="../assets/images/achievements/report-card-template.png" alt=""></div>
      <div class="report-card-list-info">
        <span class="report-record-eyebrow">OFFICIAL REPORT CARD</span>
        <h4>${escapeHTML(classLabel)}</h4>
        <p><span>◷</span> ${escapeHTML(date)}</p>
        <div class="report-record-meta"><span>${grade}</span><b>${escapeHTML(score)}</b></div>
      </div>
      <button type="button" class="view-published-report" data-report-index="${index}">View Report Card <span aria-hidden="true">→</span></button>
    </article>`;
  }).join("");
 list.querySelectorAll(".view-published-report").forEach(button => {
    button.addEventListener("click", () => {
        const index = Number(button.dataset.reportIndex);
        const card = publishedReportCards[index];
        const studentId = sessionStorage.getItem("jazroSelectedStudentId");

        if (!card || !studentId) return;

        window.location.href =
            `view-report-card.php?student_id=${encodeURIComponent(studentId)}&reportcard_id=${encodeURIComponent(card.reportcard_id)}`;
    });
});
}

function showPublishedReport(index) {
  const card = publishedReportCards[index];
  if (!card) return;
  const set = (id, value) => {
    const el = document.getElementById(id);
    if (el) el.textContent = value === null || value === undefined || value === "" ? "—" : String(value);
  };

  // Official report-card header: academic term below REPORT CARD, then class/level.
  // Do not display the generic "PHYSICAL CLASS" / "ONLINE CLASS" label.
  set("reportClassType", card.academic_term || "—");
  set("reportDate", card.report_date ? formatReportDate(card.report_date) : "—");
  set("reportStudentName", card.student_name || document.getElementById("studentName")?.textContent || "Student");
  set("reportGroup", card.class_code || "—");

  // Overall score is split into grade and percentage to match the official template.
  set("reportGrade", card.grade || "—");
  set("reportOverallPercent", card.overall_score !== null && card.overall_score !== undefined ? `${Number(card.overall_score).toFixed(1)}%` : "—");
  set("reportAttendance", card.attendance_score !== null && card.attendance_score !== undefined ? `${Number(card.attendance_score).toFixed(1)}%` : "—");
  set("reportSkillsScore", renderStars(card.skills_score, true));
  set("reportSoftSkillsScore", renderStars(card.softskills_score, true));
  set("reportPortalScore", card.portal_assessment_score !== null && card.portal_assessment_score !== undefined ? `${Number(card.portal_assessment_score).toFixed(1)}%` : "—");
  set("reportTeacherComment", card.comment || "No teacher comment provided.");

  const topicRows = document.getElementById("reportTopicRows");
  if (topicRows) {
    topicRows.innerHTML = (card.topics || []).length
      ? card.topics.map((item, i) => `<tr><td>${i + 1}</td><td>${escapeHTML(item.name)}</td><td>${renderStars(item.score)}</td></tr>`).join("")
      : '<tr><td colspan="3" class="report-empty-row">No class topic records available.</td></tr>';
  }

  const softRows = document.getElementById("reportSoftSkillRows");
  if (softRows) {
    softRows.innerHTML = (card.soft_skills || []).length
      ? card.soft_skills.map((item, i) => `<tr><td>${i + 1}</td><td>${escapeHTML(item.name)}</td><td>${renderStars(item.score)}</td></tr>`).join("")
      : '<tr><td colspan="3" class="report-empty-row">No soft skill records available.</td></tr>';
  }

  const list = document.getElementById("reportCardList");
  const status = document.getElementById("reportCardStatus");
  const view = document.getElementById("publishedReportView");
  if (list) list.hidden = true;
  if (status) status.hidden = true;
  if (view) view.hidden = false;
  document.querySelector(".achievement-section-grid")?.classList.add("report-view-open");
}

// Database achievement scores are stored on a 0–5 scale. If a future record
// contains a percentage (above 5), convert it to the equivalent 5-star scale.
function renderStars(value, returnTextOnly = false) {
  if (value === null || value === undefined || value === "" || Number.isNaN(Number(value))) return "—";
  const raw = Number(value);
  const normalized = raw > 5 ? raw / 20 : raw;
  const count = Math.max(0, Math.min(5, Math.round(normalized)));
  const stars = "★".repeat(count) + "☆".repeat(5 - count);
  return returnTextOnly ? stars : `<span class="achievement-stars" aria-label="${count} out of 5 stars">${stars}</span>`;
}

function formatReportDate(value) { const date = new Date(`${value}T00:00:00`); return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" }); }
function escapeHTML(value) { return String(value ?? "").replace(/[&<>"']/g, char => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[char])); }

function setupCertificatePreview() {
  const modal = document.getElementById("certificateModal");
  const close = document.getElementById("closeCertificateModal");
  const content = document.getElementById("certificateModalContent");
  const title = document.getElementById("modalTitle");
  if (!modal || !close || !content) return;
  document.addEventListener("click", event => {
    const button = event.target.closest(".preview-certificate");
    if (!button) return;
    const template = certificateTemplates[button.dataset.template];
    if (!template) return;
    title.textContent = template.title;
    content.innerHTML = template.html();
    modal.hidden = false;
    currentPrintTarget = "certificate";
  });
  close.addEventListener("click", () => modal.hidden = true);
  modal.addEventListener("click", event => { if (event.target === modal) modal.hidden = true; });
  document.addEventListener("keydown", event => { if (event.key === "Escape") modal.hidden = true; });
}

function setupPrintButtons() {
  const reportButton = document.getElementById("printReport");
  const certButton = document.getElementById("printCertificate");
  const backReports = document.getElementById("backToReportCards");
  if (backReports) backReports.addEventListener("click", () => { const list = document.getElementById("reportCardList"), status = document.getElementById("reportCardStatus"), view = document.getElementById("publishedReportView"); if (list) list.hidden = false; if (status) status.hidden = false; if (view) view.hidden = true; document.querySelector(".achievement-section-grid")?.classList.remove("report-view-open"); });
  if (reportButton) reportButton.addEventListener("click", () => { document.body.classList.remove("print-certificate"); document.body.classList.add("print-report"); window.print(); });
  if (certButton) certButton.addEventListener("click", () => { document.body.classList.remove("print-report"); document.body.classList.add("print-certificate"); window.print(); });
  window.addEventListener("afterprint", () => document.body.classList.remove("print-report", "print-certificate"));
}

function setupNavigation() {
  document.querySelectorAll("[data-go]").forEach(button => button.addEventListener("click", () => {
    if (button.dataset.go !== "#") window.location.href = button.dataset.go;
  }));
}
function setupNotifications() {
  const button = document.getElementById("notificationBtn");
  const panel = document.getElementById("notificationPanel");
  if (!button || !panel) return;
  button.addEventListener("click", event => {
    event.stopPropagation(); const opening = panel.hidden; panel.hidden = !opening;
    button.setAttribute("aria-expanded", String(opening));
  });
  document.addEventListener("click", event => {
    if (!panel.hidden && !panel.contains(event.target) && !button.contains(event.target)) {
      panel.hidden = true; button.setAttribute("aria-expanded", "false");
    }
  });
}
function setupMobileSidebar() {
  const sidebar = document.getElementById("sidebar"), toggle = document.getElementById("menuToggle"), backdrop = document.getElementById("sidebarBackdrop");
  if (!sidebar || !toggle || !backdrop) return;
  toggle.addEventListener("click", () => {
    const opening = !sidebar.classList.contains("open"); sidebar.classList.toggle("open", opening);
    backdrop.hidden = !opening; toggle.setAttribute("aria-expanded", String(opening));
  });
  backdrop.addEventListener("click", () => { sidebar.classList.remove("open"); backdrop.hidden = true; toggle.setAttribute("aria-expanded", "false"); });
}
function setupLogout() {
  const button = document.getElementById("sidebarLogout");
  if (!button) return;
  button.addEventListener("click", async () => {
    try { await fetch("../logout.php", { method: "POST", credentials: "same-origin" }); }
    catch (error) { console.error("Logout Error:", error); }
    ["jazroDemoLoggedIn", "jazroDemoParent", "jazroSelectedStudentId", "jazroSelectedChild"].forEach(key => sessionStorage.removeItem(key));
    window.location.replace("../index.html");
  });
}
function updateYear() {
  const year = new Date().getFullYear();
  const current = document.getElementById("currentYear"), sidebar = document.getElementById("sidebarYear");
  if (current) current.textContent = year;
  if (sidebar) sidebar.textContent = year;
}
