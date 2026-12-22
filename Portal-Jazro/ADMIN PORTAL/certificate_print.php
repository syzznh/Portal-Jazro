<?php
require_once __DIR__ . '/db.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$role = strtoupper((string)($_SESSION['role'] ?? ''));
if (empty($_SESSION['user_id']) || !in_array($role, ['ADMIN','ADMINISTRATOR'], true)) {
    http_response_code(403);
    exit('Access denied. Please log in as an administrator.');
}
function ce($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
$id = (int)($_GET['id'] ?? 0);
if ($id < 1) { http_response_code(400); exit('Invalid certificate ID.'); }

$stmt = $pdo->prepare("
    SELECT c.*, s.student_name, cl.class_code, cl.class_name
    FROM certificate c
    INNER JOIN student s ON s.student_id = c.student_id
    INNER JOIN classes cl ON cl.class_id = c.class_id
    WHERE c.certificate_id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$cert = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$cert) { http_response_code(404); exit('Certificate not found.'); }

$type = $cert['certificate_type'];
if (!in_array($type, ['SB', 'SP'], true)) {
    if (!empty($cert['certificate_url'])) {
        header('Location: ' . $cert['certificate_url']);
        exit;
    }
    http_response_code(422);
    exit('This is an older certificate record. Edit it and choose a JAZRO certificate design.');
}

$date = !empty($cert['issue_date']) ? date('j F Y', strtotime($cert['issue_date'])) : date('j F Y');
$studentName = trim((string)$cert['student_name']);
$level = trim((string)($cert['certificate_level'] ?? ''));
$venue = trim((string)($cert['venue'] ?? ''));
$awardTitle = trim((string)($cert['award_title'] ?? ''));
$achievement = trim((string)($cert['achievement_name'] ?? ''));

/* Appreciation certificate: keep the programme title separate from the student's name.
   Older records sometimes stored both together in certificate_name, so use a clean fallback. */
$programmeTitle = trim((string)($cert['certificate_name'] ?? ''));
if ($programmeTitle === '' || stripos($programmeTitle, $studentName) !== false) {
    $programmeTitle = 'JAZRO ROBOTIC CLASS';
}
if ($level === '') $level = 'ROBOTIC CLASS';
if ($venue === '') $venue = 'JAZRO ROBOTIC ACADEMY';

$stars = max(1, min(5, (int)($cert['star_count'] ?? 3)));
$asset = 'uploads/certificates/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= ce($type === 'SP' ? 'Sijil Penghargaan' : ($awardTitle ?: 'Certificate of Award')) ?> - <?= ce($studentName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Allura&family=Lilita+One&family=Montserrat:wght@500;600;700;800;900&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;font-family:Arial,Helvetica,sans-serif;color:#101827}
body{background:#e9eef5;padding:8px 0 12px}
.toolbar{width:min(297mm,calc(100% - 28px));margin:0 auto 8px;display:flex;justify-content:flex-end;gap:9px}
.toolbar a,.toolbar button{border:0;border-radius:8px;padding:11px 16px;font-weight:700;text-decoration:none;font-size:13px;cursor:pointer}
.toolbar a{background:#fff;color:#25466f;border:1px solid #d5dfec}
.toolbar button{background:#1769dc;color:#fff}
.page{width:297mm;height:210mm;margin:0 auto 10px;position:relative;overflow:hidden;background:#fff;box-shadow:0 12px 40px #152c4a24;page-break-after:always}
.page:last-child{page-break-after:auto}
img{display:block}
.student{text-transform:uppercase;font-weight:800}

/* JAZRO SIJIL PENGHARGAAN — fixed-position layout for consistent A4 landscape printing */
.appreciation{background:#fff url('uploads/certificates/jazro-appreciation-bg.png') center center / 100% 100% no-repeat;isolation:isolate;text-align:center}
.app-logo{position:absolute;right:5.4%;top:3.3%;width:16.2%;height:7.7%;object-fit:contain;object-position:center;z-index:5;max-width:none;display:block}
.app-robot{position:absolute;z-index:2;top:16.5%;width:15.5%;height:10.5%;object-fit:contain}
.app-robot.left{left:7.2%}.app-robot.right{right:7.2%;transform:none}
.app-title{position:absolute;z-index:4;top:14%;left:14%;width:72%;margin:0;font-family:'Lilita One','Arial Black',Montserrat,Arial,Helvetica,sans-serif;font-size:39pt;line-height:1.06;font-weight:900;letter-spacing:.1px;color:#ffbd16;-webkit-text-stroke:3.8px #000;-webkit-text-fill-color:#ffbd16;paint-order:stroke fill;text-shadow:1.9px 1.9px 0 #000,-.9px -.9px 0 #000;font-synthesis:none;font-variant-ligatures:none}
.app-ribbon{position:absolute;z-index:4;top:25.2%;left:24%;width:52%;margin:0;padding:1.7mm 3mm 2.2mm;background:#29a8d9;color:#fff;border-radius:0 0 9mm 9mm;font-family:Montserrat,Arial,sans-serif;font-size:14pt;font-weight:800;letter-spacing:1.2px}
.app-recipient{position:absolute;z-index:4;top:33%;left:21.5%;width:57%;margin:0;padding:0 2mm 1.2mm;border-bottom:.3mm solid #1b2534;font-size:13pt;font-weight:800;color:#252525}
.app-attended{position:absolute;z-index:4;top:39%;left:0;right:0;margin:0;font-size:12.5pt;color:#252525}
.app-programme{position:absolute;z-index:4;top:44.2%;left:11%;width:78%;margin:0;font-family:Montserrat,Arial,sans-serif;font-size:24pt;line-height:1.08;font-weight:900;letter-spacing:.15px;color:#050505;text-transform:uppercase}
.app-level{display:block;margin-top:1mm;font-size:16pt;font-weight:900}
.app-venue-label{position:absolute;z-index:4;top:56.2%;left:0;right:0;margin:0;font-size:12.5pt;color:#333}
.app-venue{position:absolute;z-index:4;top:59%;left:10%;width:80%;margin:0;font-family:Montserrat,Arial,sans-serif;font-size:14pt;font-weight:800;letter-spacing:1px;text-transform:uppercase;line-height:1.25}
.app-signatures{position:absolute;z-index:5;left:13%;right:13%;bottom:13.3%;display:grid;grid-template-columns:1fr 1fr;gap:24mm;align-items:end}
.app-signature{height:18mm;width:100%;object-fit:contain;object-position:center bottom;margin:0 auto -1.2mm}
.app-sign-label{border-top:.3mm solid #273244;padding-top:.6mm;font-family:Montserrat,Arial,sans-serif;font-size:8pt;font-weight:800;line-height:1.15;text-transform:uppercase}
.app-sign-label span{display:block;font-size:7.2pt;margin-top:.2mm}

/* JAZRO STAR AWARD — match the supplied reference layout */
.star{background:#fff;isolation:isolate;padding:0;text-align:center}
.star:before{
 content:"";position:absolute;z-index:-1;inset:8mm;
 border:2.2mm solid #e3a53b;outline:.5mm solid #efc66f;outline-offset:2.3mm
}
/* Original background uses very fine, soft horizontal curved lines. */
.star-pattern{position:absolute;z-index:-2;inset:0;background-color:#fff;
 background-image:
  repeating-radial-gradient(ellipse 155% 92% at 50% 43%,transparent 0 2.05mm,rgba(190,190,190,.10) 2.12mm 2.20mm,transparent 2.28mm 4.1mm),
  linear-gradient(#fff,#fff)}
/* Gold base wave and navy wave are kept at the bottom, below all certificate text. */
.star:after{
 content:"";position:absolute;z-index:1;left:0;right:0;bottom:0;height:42mm;
 background:linear-gradient(160deg,#ffe58a 0%,#e3a332 45%,#b87820 60%,#f2bd4e 100%);
 clip-path:polygon(0 30%,14% 42%,30% 57%,48% 64%,66% 60%,83% 43%,100% 27%,100% 100%,0 100%)
}
.star-content{position:absolute;inset:0;z-index:2;text-align:center;padding:0}
.star-content:after{
 content:"";position:absolute;z-index:0;left:0;right:0;bottom:0;height:35mm;
 background:linear-gradient(165deg,#173568 0%,#173568 78%,#214878 100%);
 clip-path:polygon(0 38%,17% 48%,35% 54%,54% 51%,73% 40%,100% 22%,100% 100%,0 100%)
}
.star-stars-image{z-index:2;position:absolute;top:17mm;left:50%;transform:translateX(-50%);width:108mm;height:36mm;object-fit:contain;margin:0}
.star-stars-text{z-index:2;position:absolute;top:19mm;left:0;right:0;font-size:35pt;line-height:1;color:#d49a22;letter-spacing:4mm;text-shadow:1px 1px 0 #8d5c0b;margin:0}
.star-award{z-index:2;position:absolute;top:56mm;left:0;right:0;margin:0;font-family:Playfair Display,Georgia,serif;font-size:30pt;line-height:1.05;font-weight:600;letter-spacing:4mm;text-transform:uppercase;color:#bd861f}
.star-logo{z-index:2;position:absolute;top:72mm;left:50%;transform:translateX(-50%);width:43mm;height:15mm;object-fit:contain;margin:0}
.star-heading{z-index:2;position:absolute;top:91mm;left:0;right:0;margin:0;font-family:Playfair Display,Georgia,serif;font-size:24pt;font-weight:600;color:#201b1b}
.star-label{z-index:2;position:absolute;top:106mm;left:0;right:0;font-size:9.5pt;color:#444;letter-spacing:.5px}
.star-recipient{z-index:2;position:absolute;top:113mm;left:10%;width:80%;margin:0 auto;font-family:Allura,"Brush Script MT",cursive;font-size:29pt;line-height:1.05;font-weight:500;color:#201a1a;white-space:nowrap;overflow:visible;text-align:center}
.star-recognition{z-index:2;position:absolute;top:128mm;left:0;right:0;margin:0;font-size:9.5pt;letter-spacing:.4px;color:#444}
.star-achievement{z-index:2;position:absolute;top:136mm;left:0;right:0;margin:0 auto;font-family:Playfair Display,Georgia,serif;font-size:14pt;font-weight:700;text-transform:uppercase;color:#282222}
.star-level{z-index:2;position:absolute;top:144mm;left:0;right:0;font-family:Playfair Display,Georgia,serif;font-size:11pt;font-weight:700;text-transform:uppercase;color:#282222}
.star-signature{z-index:2;position:absolute;top:151mm;left:50%;transform:translateX(-50%);width:48mm;height:18mm;object-fit:contain;object-position:center bottom;margin:0}
.star-sign-label{z-index:2;position:absolute;top:169mm;left:0;right:0;z-index:3;font-family:Arial,sans-serif;font-size:8pt;font-weight:800;line-height:1.25;color:#222}
.star-date{position:absolute;z-index:3;right:17mm;top:12mm;font-size:8.5pt;color:#5a4b2c}
.print-note{display:none}

/* Final signature placement: keep the signature and name fully above the navy footer. */
.star-signature{top:140mm!important;height:16mm!important;width:48mm!important;z-index:6!important;object-fit:contain!important;object-position:center bottom!important}
.star-sign-label{top:156mm!important;z-index:6!important;color:#222!important;line-height:1.2!important}
.star-content:after{height:29mm!important}
.star:after{height:36mm!important}

@page{size:A4 landscape;margin:0}
@media print{
 html,body{width:297mm;height:210mm;margin:0!important;padding:0!important;background:#fff!important}
 .toolbar{display:none!important}
 .page{width:297mm!important;height:210mm!important;min-width:297mm!important;min-height:210mm!important;margin:0!important;padding:0!important;aspect-ratio:auto!important;overflow:hidden!important;box-shadow:none!important;break-after:page;page-break-after:always;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 .page:last-child{break-after:auto;page-break-after:auto}
 *{-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
}
@media screen{
 .page{width:min(297mm,calc(100vw - 24px),calc((100vh - 82px)*297/210));height:auto;aspect-ratio:297/210;margin:0 auto 8px}
}
@media screen and (max-width:900px){
 body{padding:6px 0}
 .page{width:min(calc(100% - 12px),calc((100vh - 76px)*297/210));height:auto;aspect-ratio:297/210}
 .app-robot{width:15.5%;height:10.5%;top:16.5%}
 .app-title{margin-top:10.1%;width:55%;font-size:clamp(17px,3.7vw,34px)}
 .app-ribbon{width:52%;font-size:clamp(9px,1.8vw,17px)}
 .app-recipient{width:57%;font-size:clamp(9px,1.7vw,16px)}
 .app-attended,.app-venue-label{font-size:clamp(9px,1.5vw,14px)}
 .app-programme{width:78%;font-size:clamp(14px,3vw,28px)}
 .app-level{font-size:clamp(11px,2.1vw,19px)}
 .app-venue{font-size:clamp(10px,2vw,18px)}
}
</style>
</head>
<body>
<div class="toolbar">
  <a href="student_achievements.php?tab=certificates">← Back to Certificates</a>
  <button onclick="window.print()">Print / Save as PDF</button>
</div>

<?php if ($type === 'SP'): ?>
<section class="page appreciation">
  <img class="app-logo" src="<?= ce($asset . 'jazro-logo-appreciation.png') ?>?v=2" alt="JAZRO">
  <img class="app-robot left" src="<?= ce($asset . 'robot-left.png') ?>" alt="">
  <img class="app-robot right" src="<?= ce($asset . 'robot-right.png') ?>" alt="">

  <h1 class="app-title">SIJIL PENGHARGAAN</h1>
  <div class="app-ribbon">Sijil ini dianugerahkan kepada</div>
  <div class="app-recipient student"><?= ce($studentName) ?></div>
  <div class="app-attended">yang telah mengikuti</div>
  <div class="app-programme">
    <?= ce($programmeTitle) ?>
    <span class="app-level">(<?= ce($level) ?>)</span>
  </div>
  <div class="app-venue-label">tempat</div>
  <div class="app-venue"><?= ce($venue) ?></div>

  <div class="app-signatures">
    <div>
      <img class="app-signature" src="<?= ce($asset . 'signature-left.png') ?>" alt="">
      <div class="app-sign-label">NUR AIMI NADHIRAH BINTI ZAINUDIN<span>KETUA OPERASI JAZRO</span></div>
    </div>
    <div>
      <img class="app-signature" src="<?= ce($asset . 'signature-right.png') ?>" alt="">
      <div class="app-sign-label">IR. DZULFARQEISH BIN ZAINUDDIN<span>KETUA PENGURUS JAZRO</span></div>
    </div>
  </div>
</section>
<?php else: ?>
<section class="page star">
  <div class="star-pattern"></div>
  <div class="star-date"><?= ce($date) ?></div>
  <div class="star-content">
    <?php if ($stars === 3): ?>
      <img class="star-stars-image" src="<?= ce($asset . 'award-stars-three.png') ?>" alt="Three gold stars">
    <?php else: ?>
      <div class="star-stars-text"><?= str_repeat('★', $stars) ?></div>
    <?php endif; ?>
    <h1 class="star-award"><?= ce($awardTitle ?: 'ACHIEVER') ?></h1>
    <img class="star-logo" src="<?= ce($asset . 'jazro-logo-appreciation.png') ?>?v=2" alt="JAZRO">
    <h2 class="star-heading">CERTIFICATE OF AWARD</h2>
    <div class="star-label">THIS CERTIFICATE IS PRESENTED TO:</div>
    <div class="star-recipient"><?= ce(ucwords(mb_strtolower($studentName, "UTF-8"))) ?></div>
    <div class="star-recognition">IN RECOGNITION OF ACHIEVEMENT IN</div>
    <div class="star-achievement">“<?= ce($achievement ?: 'STUDENT ACHIEVEMENT') ?>”</div>
    <div class="star-level">(<?= ce($level) ?>)</div>
    <img class="star-signature" src="<?= ce($asset . 'award-signature.png') ?>" alt="Authorized signature">
    <div class="star-sign-label">IR. DZULFARQEISH BIN ZAINUDDIN<br>HEAD OF JAZRO</div>
  </div>
  <div class="print-note">JAZRO ROBOTIC ACADEMY</div>
</section>
<?php endif; ?>
</body>
</html>
