<?php
require_once __DIR__ . '/db.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$types = ['SB'=>'SB Certificate', 'SP'=>'SP Certificate', 'RC'=>'Robotik Certificate'];
$uploadDir = __DIR__ . '/uploads/certificates/';
$uploadUrl = 'uploads/certificates/';
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);

function e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function go($msg, $kind='success') {
    header('Location: certificates.php?msg='.urlencode($msg).'&kind='.$kind);
    exit;
}
function storePdf($field, $dir, $url, $old=null) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return $old;
    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('PDF upload failed.');
    if ($_FILES[$field]['size'] > 10*1024*1024) throw new RuntimeException('PDF must be 10 MB or smaller.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$field]['tmp_name']);
    if ($mime !== 'application/pdf') throw new RuntimeException('Only PDF files are allowed.');
    $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($_FILES[$field]['name'], PATHINFO_FILENAME));
    $filename = trim($base, '-') . '-' . bin2hex(random_bytes(5)) . '.pdf';
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir.$filename)) throw new RuntimeException('Could not save PDF. Check uploads folder permissions.');
    if ($old && is_file(__DIR__.'/'.$old)) @unlink(__DIR__.'/'.$old);
    return $url.$filename;
}

$pageError = '';
try {
    // Current database dump contains admin_id 1. Use session admin_id if login sets it.
    $adminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($adminId < 1) $adminId = (int)$pdo->query("SELECT MIN(admin_id) FROM admin")->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $id = (int)($_POST['certificate_id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $classId = (int)($_POST['class_id'] ?? 0);
            $type = $_POST['certificate_type'] ?? '';
            $name = trim($_POST['certificate_name'] ?? '');
            $date = trim($_POST['issue_date'] ?? '');
            if (!$studentId || !$classId || !isset($types[$type]) || $name === '') throw new RuntimeException('Please complete all required fields.');

            if ($id) {
                $q = $pdo->prepare("SELECT certificate_url FROM certificate WHERE certificate_id=?");
                $q->execute([$id]); $old = $q->fetchColumn();
                if ($old === false) throw new RuntimeException('Certificate record not found.');
                $file = storePdf('certificate_file', $uploadDir, $uploadUrl, $old ?: null);
                $q = $pdo->prepare("UPDATE certificate SET student_id=?, class_id=?, certificate_type=?, certificate_name=?, certificate_url=?, issue_date=? WHERE certificate_id=?");
                $q->execute([$studentId,$classId,$type,$name,$file,$date ?: null,$id]);
                go('Certificate updated successfully.');
            } else {
                $file = storePdf('certificate_file', $uploadDir, $uploadUrl);
                $q = $pdo->prepare("INSERT INTO certificate (student_id,class_id,admin_id,certificate_type,certificate_name,certificate_url,issue_date) VALUES (?,?,?,?,?,?,?)");
                $q->execute([$studentId,$classId,$adminId,$type,$name,$file,$date ?: null]);
                go('Certificate added successfully.');
            }
        }
        if ($action === 'delete') {
            $id = (int)($_POST['certificate_id'] ?? 0);
            $q = $pdo->prepare("SELECT certificate_url FROM certificate WHERE certificate_id=?");
            $q->execute([$id]); $file = $q->fetchColumn();
            if ($file === false) throw new RuntimeException('Certificate record not found.');
            $pdo->prepare("DELETE FROM certificate WHERE certificate_id=?")->execute([$id]);
            if ($file && is_file(__DIR__.'/'.$file)) @unlink(__DIR__.'/'.$file);
            go('Certificate deleted successfully.');
        }
    }

    $students = $pdo->query("SELECT student_id, student_name FROM student ORDER BY student_name")->fetchAll(PDO::FETCH_ASSOC);
    $classes = $pdo->query("SELECT class_id, class_code, class_name FROM classes ORDER BY class_id")->fetchAll(PDO::FETCH_ASSOC);
    $qText = trim($_GET['q'] ?? '');
    $filterType = $_GET['type'] ?? '';
    $sql = "SELECT c.*,s.student_name,cl.class_code,cl.class_name FROM certificate c
            JOIN student s ON s.student_id=c.student_id
            JOIN classes cl ON cl.class_id=c.class_id WHERE 1=1";
    $params = [];
    if ($qText !== '') {
        $sql .= " AND (c.certificate_name LIKE ? OR s.student_name LIKE ? OR cl.class_code LIKE ? OR cl.class_name LIKE ?)";
        $like = '%'.$qText.'%'; array_push($params,$like,$like,$like,$like);
    }
    if (isset($types[$filterType])) { $sql .= " AND c.certificate_type=?"; $params[]=$filterType; }
    $sql .= " ORDER BY c.issue_date DESC,c.certificate_id DESC";
    $stmt=$pdo->prepare($sql); $stmt->execute($params); $certificates=$stmt->fetchAll(PDO::FETCH_ASSOC);
    $total=(int)$pdo->query("SELECT COUNT(*) FROM certificate")->fetchColumn();
    $counts=['SB'=>0,'SP'=>0,'RC'=>0];
    foreach($pdo->query("SELECT certificate_type,COUNT(*) total FROM certificate GROUP BY certificate_type")->fetchAll(PDO::FETCH_ASSOC) as $r) $counts[$r['certificate_type']]=(int)$r['total'];
} catch (Throwable $ex) {
    $pageError=$ex->getMessage();
    $students=$students??[]; $classes=$classes??[]; $certificates=$certificates??[];
    $total=$total??0; $counts=$counts??['SB'=>0,'SP'=>0,'RC'=>0];
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Certificates | JAZRO Admin Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<style>
:root{--blue:#2878f5;--navy:#163664;--muted:#7c8eaa;--line:#e4edfa;--bg:#f5f9ff}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--navy);font:13px Inter,Arial,sans-serif}button,input,select{font:inherit}a{text-decoration:none}
.admin-sidebar{position:fixed;inset:0 auto 0 0;z-index:50;display:flex;flex-direction:column;width:245px;padding:24px 15px 17px;border-right:1px solid #e3edfb;background:#fff}.admin-brand{display:flex;align-items:center;gap:11px;min-height:72px;padding:0 7px 20px;border-bottom:1px solid var(--line)}.admin-brand img{width:59px;height:59px;object-fit:contain}.admin-brand span{color:var(--blue);font-size:10px;font-weight:800;letter-spacing:1.6px}.nav-caption{margin:26px 10px 12px;color:#91a2bb;font-size:9px;font-weight:800;letter-spacing:1.6px}.admin-nav{display:grid;gap:6px}.admin-nav a,.logout-link{display:flex;align-items:center;gap:12px;min-height:43px;padding:11px 13px;border-radius:10px;color:#60738f;font-size:12px;font-weight:600}.admin-nav a:hover,.logout-link:hover{background:#f0f6ff;color:var(--blue)}.admin-nav a.active{background:#e8f2ff;color:var(--blue);box-shadow:inset 3px 0 var(--blue)}.nav-icon{display:grid;width:23px;height:23px;place-items:center;border-radius:7px;background:#f0f6ff;font-size:14px}.sidebar-bottom{margin-top:auto;padding-top:15px;border-top:1px solid var(--line)}.sidebar-bottom small{display:block;padding:14px 12px 0;color:#9aaac0;font-size:9px}
.main{margin-left:245px;min-height:100vh}.topbar{position:sticky;top:0;z-index:40;min-height:72px;padding:12px 30px;background:#fffffff7;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:15px}.top-title strong{display:block;font-size:15px}.top-title small{display:block;margin-top:4px;color:var(--muted);font-size:10px}.top-right{display:flex;align-items:center;gap:13px}.bell{width:39px;height:39px;border:1px solid var(--line);border-radius:12px;background:#fff;color:var(--blue)}.avatar{width:39px;height:39px;border-radius:50%;display:grid;place-items:center;background:linear-gradient(145deg,#55baff,#2870f4);color:#fff;font-weight:800}.account strong{display:block;font-size:11px}.account small{display:block;margin-top:4px;color:var(--muted);font-size:10px}.mobile-menu{display:none}
.content{max-width:1700px;margin:auto;padding:24px 30px}.intro{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;flex-wrap:wrap;margin-bottom:20px}.eyebrow{margin-bottom:9px;color:var(--blue);font-size:9px;font-weight:800;letter-spacing:1.6px}.intro h1{margin:0;font-size:27px}.intro p{margin:8px 0 0;color:var(--muted);font-size:12px;line-height:1.7}.primary{padding:12px 16px;border:0;border-radius:10px;background:var(--blue);color:#fff;font-size:11px;font-weight:700;cursor:pointer}.secondary{padding:10px 13px;border:1px solid var(--line);border-radius:9px;background:#fff;color:#627590;font-size:11px;font-weight:600;cursor:pointer}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:20px}.stat{padding:17px;border:1px solid var(--line);border-radius:14px;background:#fff}.stat small{color:var(--muted);font-size:10px;font-weight:700}.stat strong{display:block;margin-top:12px;font-size:27px}.stat .symbol{float:right;font-size:22px}.toolbar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px}.search{position:relative;flex:1 1 230px}.search span{position:absolute;left:13px;top:11px;color:#8b9ab1}.search input,.filter{height:43px;border:1px solid var(--line);border-radius:10px;background:#fff;font-size:11px}.search input{width:100%;padding:0 13px 0 37px}.filter{min-width:160px;padding:0 12px;color:#627590}
.table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:14px;background:#fff}table{width:100%;border-collapse:collapse;min-width:760px}th{text-align:left;padding:14px 16px;background:#f8fbff;color:#8293ab;font-size:9px;letter-spacing:.8px;text-transform:uppercase}td{padding:14px 16px;border-top:1px solid #edf2fa;color:#526985;font-size:11px;vertical-align:middle}tbody tr:hover{background:#fbfdff}.student{display:flex;align-items:center;gap:10px}.student-avatar{width:34px;height:34px;display:grid;place-items:center;border-radius:10px;background:#eaf2ff;color:var(--blue);font-weight:800}.student strong{display:block;color:var(--navy)}.student small{display:block;margin-top:4px;color:var(--muted);font-size:9px}.type{display:inline-block;margin-top:5px;padding:6px 9px;border-radius:20px;font-size:9px;font-weight:800}.type-SB{background:#eaf2ff;color:#2878f5}.type-SP{background:#f1eaff;color:#8052dc}.type-RC{background:#e3f8ef;color:#159b69}.file-link{color:var(--blue);font-weight:700}.actions{display:flex;gap:6px}.icon-btn{width:30px;height:30px;border:1px solid var(--line);border-radius:8px;background:#fff;color:#60738f;cursor:pointer}.icon-btn.delete:hover{background:#fff0f1;color:#e05262}.empty{text-align:center;padding:40px;color:var(--muted)}.empty strong{display:block;color:var(--navy);font-size:14px;margin-bottom:5px}
.alert{padding:12px 15px;margin-bottom:16px;border-radius:10px;font-size:11px}.success{background:#e8f8f0;color:#13794f}.error{background:#fff0f1;color:#b83e4d}.modal{position:fixed;inset:0;z-index:900;display:none;place-items:center;padding:20px;background:#16315766}.modal.show{display:grid}.modal-card{width:100%;max-width:590px;max-height:90vh;overflow:auto;padding:25px;border:1px solid var(--line);border-radius:18px;background:#fff}.modal-head{display:flex;justify-content:space-between;margin-bottom:22px}.modal-head h2{margin:0;font-size:19px}.modal-head p{margin:6px 0 0;color:var(--muted);font-size:11px}.close-modal{width:32px;height:32px;border:0;border-radius:9px;background:#f0f6ff;color:#56708f;font-size:20px;cursor:pointer}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.form-group{display:flex;flex-direction:column;gap:8px}.full{grid-column:1/-1}.form-group label{font-size:11px;font-weight:700;color:#425976}.control{width:100%;min-height:42px;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--navy);font-size:11px}.help{color:var(--muted);font-size:9px;line-height:1.5}.form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:23px}.backdrop{display:none}
@media(max-width:1100px){.stats{grid-template-columns:repeat(2,1fr)}}@media(max-width:760px){.admin-sidebar{width:245px;height:100dvh;transform:translateX(-105%);transition:.2s;box-shadow:12px 0 35px #1941781a}.admin-sidebar.open{transform:translateX(0)}.backdrop{position:fixed;inset:0;z-index:45;display:block;background:#142d5040;opacity:0;pointer-events:none}.backdrop.show{opacity:1;pointer-events:auto}.main{margin-left:0}.mobile-menu{display:block;width:38px;height:38px;border:1px solid var(--line);border-radius:10px;background:#fff;color:var(--blue)}.topbar{padding:10px 15px;min-height:62px}.top-title{flex:1}.account{display:none}.content{padding:20px 15px}.form-grid{grid-template-columns:1fr}.full{grid-column:auto}.modal-card{padding:20px}}@media(max-width:420px){.stats{grid-template-columns:1fr}.modal{padding:10px}}
</style></head>
<body>
<aside class="admin-sidebar" id="sidebar">
<a class="admin-brand" href="dashboard.php"><img src="assets/images/jazro-logo.png" alt="JAZRO"><span>ADMIN PORTAL</span></a>
<p class="nav-caption">MAIN MENU</p><nav class="admin-nav">
<a href="dashboard.php"><span class="nav-icon">⌂</span>Dashboard</a><a href="classes.php"><span class="nav-icon">▦</span>Classes</a><a href="students.php"><span class="nav-icon">♧</span>Students</a><a href="attendance.php"><span class="nav-icon">✓</span>Attendance</a><a href="#" data-soon="Assessments"><span class="nav-icon">☷</span>Assessments</a><a class="active" href="certificates.php"><span class="nav-icon">♜</span>Certificates</a><a href="learning_materials.php"><span class="nav-icon">▤</span>Learning Materials</a><a href="#" data-soon="Online Recordings"><span class="nav-icon">▷</span>Online Recordings</a><a href="#" data-soon="Reports"><span class="nav-icon">▥</span>Reports</a><a href="#" data-soon="Settings"><span class="nav-icon">⚙</span>Settings</a>
</nav><div class="sidebar-bottom"><a href="index.php" class="logout-link"><span class="nav-icon">↪</span>Log Out</a><small>JAZRO ROBOTIC ACADEMY · 2026</small></div></aside>
<div class="backdrop" id="backdrop"></div>
<main class="main"><header class="topbar"><button class="mobile-menu" id="mobileMenu">☰</button><div class="top-title"><strong>Certificate Management</strong><small>Manage and organise student certificates</small></div><div class="top-right"><button class="bell" id="notifications">♧</button><div class="avatar">A</div><div class="account"><strong>Admin</strong><small>Administrator</small></div></div></header>
<section class="content">
<div class="intro"><div><div class="eyebrow">STUDENT ACHIEVEMENT</div><h1>Certificates</h1><p>Upload, view and manage certificates issued to JAZRO students.</p></div><button class="primary" id="addBtn">＋ Add Certificate</button></div>
<?php if (!empty($_GET['msg'])): ?><div class="alert <?= ($_GET['kind']??'')==='error'?'error':'success' ?>"><?=e($_GET['msg'])?></div><?php endif; ?>
<?php if ($pageError): ?><div class="alert error">Unable to load or save certificates: <?=e($pageError)?></div><?php endif; ?>
<div class="stats">
<div class="stat"><span class="symbol">🏆</span><small>TOTAL CERTIFICATES</small><strong><?=$total?></strong></div>
<div class="stat"><span class="symbol">🎓</span><small>SB CERTIFICATES</small><strong><?=$counts['SB']?></strong></div>
<div class="stat"><span class="symbol">🌟</span><small>SP CERTIFICATES</small><strong><?=$counts['SP']?></strong></div>
<div class="stat"><span class="symbol">🤖</span><small>RC CERTIFICATES</small><strong><?=$counts['RC']?></strong></div>
</div>
<form class="toolbar" method="get"><label class="search"><span>⌕</span><input type="search" name="q" value="<?=e($qText??'')?>" placeholder="Search student, certificate or class..."></label><select class="filter" name="type"><option value="">All Certificate Types</option><?php foreach($types as $k=>$v):?><option value="<?=e($k)?>" <?=($filterType??'')===$k?'selected':''?>><?=e($k.' - '.$v)?></option><?php endforeach;?></select><button class="secondary">Search / Filter</button><a class="secondary" href="certificates.php">Reset</a></form>
<div class="table-wrap"><table><thead><tr><th>Student</th><th>Certificate</th><th>Class</th><th>Issue Date</th><th>PDF File</th><th>Actions</th></tr></thead><tbody>
<?php if(!$certificates):?><tr><td colspan="6"><div class="empty"><strong>No certificates found</strong>No certificate records match your search. Add a certificate to get started.</div></td></tr><?php else:foreach($certificates as $r):?>
<tr><td><div class="student"><span class="student-avatar"><?=e(strtoupper(substr($r['student_name'],0,1)))?></span><div><strong><?=e($r['student_name'])?></strong><small>Student ID: <?=$r['student_id']?></small></div></div></td>
<td><strong><?=e($r['certificate_name'])?></strong><br><span class="type type-<?=e($r['certificate_type'])?>"><?=e($r['certificate_type'])?></span></td><td><?=e($r['class_code'])?><br><small><?=e($r['class_name'])?></small></td><td><?=$r['issue_date']?e(date('d M Y',strtotime($r['issue_date']))):'—'?></td>
<td><?php if($r['certificate_url']):?><a class="file-link" href="<?=e($r['certificate_url'])?>" target="_blank" rel="noopener">↗ View PDF</a><?php else:?><span style="color:#9aaac0">No file uploaded</span><?php endif;?></td>
<td><div class="actions"><button type="button" class="icon-btn" title="Edit" data-edit="<?=e(json_encode($r,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP))?>">✎</button><form method="post" onsubmit="return confirm('Delete this certificate and its PDF file?')"><input type="hidden" name="action" value="delete"><input type="hidden" name="certificate_id" value="<?=$r['certificate_id']?>"><button class="icon-btn delete" title="Delete">×</button></form></div></td></tr>
<?php endforeach;endif;?></tbody></table></div>
</section></main>
<div class="modal" id="modal"><div class="modal-card"><div class="modal-head"><div><h2 id="modalTitle">Add Certificate</h2><p>Enter certificate details and attach a PDF file.</p></div><button type="button" class="close-modal" id="closeModal">×</button></div>
<form method="post" enctype="multipart/form-data" id="certForm"><input type="hidden" name="action" value="save"><input type="hidden" name="certificate_id" id="certId"><div class="form-grid">
<div class="form-group full"><label>Student *</label><select class="control" name="student_id" id="studentId" required><option value="">Select student</option><?php foreach($students as $s):?><option value="<?=$s['student_id']?>"><?=e($s['student_name'])?> (ID: <?=$s['student_id']?>)</option><?php endforeach;?></select></div>
<div class="form-group full"><label>Class *</label><select class="control" name="class_id" id="classId" required><option value="">Select class</option><?php foreach($classes as $c):?><option value="<?=$c['class_id']?>"><?=e($c['class_code'].' - '.$c['class_name'])?></option><?php endforeach;?></select></div>
<div class="form-group"><label>Certificate Type *</label><select class="control" name="certificate_type" id="certType" required><option value="">Select type</option><?php foreach($types as $k=>$v):?><option value="<?=e($k)?>"><?=e($k.' - '.$v)?></option><?php endforeach;?></select></div>
<div class="form-group"><label>Issue Date</label><input class="control" type="date" name="issue_date" id="issueDate"></div>
<div class="form-group full"><label>Certificate Name *</label><input class="control" name="certificate_name" id="certName" maxlength="200" required placeholder="e.g. Certificate of Completion"></div>
<div class="form-group full"><label>Certificate PDF</label><input class="control" type="file" name="certificate_file" accept=".pdf,application/pdf"><span class="help" id="fileHelp">PDF only, maximum 10 MB. File is optional.</span></div>
</div><div class="form-actions"><button type="button" class="secondary" id="cancelBtn">Cancel</button><button class="primary">Save Certificate</button></div></form></div></div>
<script>
const $=id=>document.getElementById(id),modal=$('modal');
function openModal(){modal.classList.add('show');document.body.style.overflow='hidden'}
function closeModal(){modal.classList.remove('show');document.body.style.overflow=''}
function resetForm(){$('certForm').reset();$('certId').value='';$('modalTitle').textContent='Add Certificate';$('fileHelp').textContent='PDF only, maximum 10 MB. File is optional.'}
$('addBtn').onclick=()=>{resetForm();openModal()};$('closeModal').onclick=closeModal;$('cancelBtn').onclick=closeModal;modal.onclick=e=>{if(e.target===modal)closeModal()};
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeModal()});
document.querySelectorAll('[data-edit]').forEach(b=>b.addEventListener('click',()=>{const r=JSON.parse(b.dataset.edit);resetForm();$('certId').value=r.certificate_id;$('studentId').value=r.student_id;$('classId').value=r.class_id;$('certType').value=r.certificate_type;$('certName').value=r.certificate_name;$('issueDate').value=r.issue_date||'';$('modalTitle').textContent='Edit Certificate';$('fileHelp').textContent=r.certificate_url?'Current PDF attached. Select a new file only to replace it.':'No PDF currently attached.';openModal()}));
$('mobileMenu').onclick=()=>{$('sidebar').classList.toggle('open');$('backdrop').classList.toggle('show')};$('backdrop').onclick=()=>{$('sidebar').classList.remove('open');$('backdrop').classList.remove('show')};
document.querySelectorAll('[data-soon]').forEach(a=>a.onclick=e=>{e.preventDefault();alert(a.dataset.soon+' page is not connected yet.')});$('notifications').onclick=()=>alert('No new notifications.');
</script></body></html>
