<?php
require_once __DIR__ . '/db.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$role = strtoupper((string)($_SESSION['role'] ?? ''));
if (empty($_SESSION['user_id']) || !in_array($role, ['ADMIN', 'ADMINISTRATOR'], true)) {
    http_response_code(403); exit('Access denied. Please log in as an administrator.');
}
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_generate') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $classId = (int)($_POST['class_id'] ?? 0);
        $year = (int)($_POST['academic_year'] ?? 0);
        $level = trim((string)($_POST['report_level'] ?? ''));
        $module = trim((string)($_POST['module'] ?? ''));
        $stage = trim((string)($_POST['stage'] ?? ''));
        $stageLevel = trim((string)($_POST['stage_level'] ?? ''));
        $studentIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['student_ids'] ?? [])), fn($v) => $v > 0)));
        $topicNames = (array)($_POST['topic_name'] ?? []);
        $topicScores = (array)($_POST['topic_score'] ?? []);
        $softNames = (array)($_POST['soft_skill_name'] ?? []);
        $softScores = (array)($_POST['soft_skill_score'] ?? []);
        $date = trim((string)($_POST['report_date'] ?? date('Y-m-d')));
        $comment = trim((string)($_POST['comment'] ?? ''));
        if ($classId < 1 || $year < 2000 || $year > 2100 || $level === '' || !$studentIds) throw new RuntimeException('Please select a class, level, academic year and at least one student.');
        $classCheck = $pdo->prepare('SELECT class_id FROM classes WHERE class_id=?');
        $classCheck->execute([$classId]); if (!$classCheck->fetchColumn()) throw new RuntimeException('Selected class was not found.');
        $topics=[]; foreach ($topicNames as $i=>$name) { $name=trim((string)$name); if ($name==='') continue; $score=(int)($topicScores[$i]??0); if($score<1||$score>5) throw new RuntimeException('Every class topic rating must be between 1 and 5 stars.'); $topics[]=['name'=>$name,'score'=>$score]; }
        $soft=[]; foreach ($softNames as $i=>$name) { $name=trim((string)$name); if($name==='') continue; $score=(int)($softScores[$i]??0); if($score<1||$score>5) throw new RuntimeException('Every soft-skill rating must be between 1 and 5 stars.'); $soft[]=['name'=>$name,'score'=>$score]; }
        if (!$topics || !$soft) throw new RuntimeException('Please provide at least one class topic and one soft-skill rating.');
        $valid= $pdo->prepare("SELECT s.student_id, s.student_name FROM student s INNER JOIN enrollment en ON en.student_id=s.student_id WHERE en.class_id=? AND en.status='Active' AND s.student_id=? LIMIT 1");
        $attendanceStmt=$pdo->prepare("SELECT SUM(CASE WHEN a.attendance_status='Present' THEN 1 ELSE 0 END) present_count, SUM(CASE WHEN a.attendance_status='Absent' THEN 1 ELSE 0 END) absent_count FROM attendance a INNER JOIN class_session cs ON cs.session_id=a.session_id WHERE a.student_id=? AND cs.class_id=? AND YEAR(cs.session_date)=? AND cs.status='Completed' AND a.attendance_status IN ('Present','Absent')");
        // Average each student's latest completed portal-assessment attempt in the selected academic year.
        $assessmentStmt=$pdo->prepare("SELECT AVG(COALESCE(ra.percentage, (ra.score / NULLIF(a.total_marks,0))*100)) FROM result_assessment ra INNER JOIN assessment a ON a.assessment_id=ra.assessment_id INNER JOIN assessment_access aa ON aa.assessment_id=ra.assessment_id AND aa.student_id=ra.student_id AND aa.access_status='GRANTED' WHERE ra.student_id=? AND ra.status='Completed' AND YEAR(COALESCE(ra.completed_date,a.date))=? AND ra.attempt_number=(SELECT MAX(r2.attempt_number) FROM result_assessment r2 WHERE r2.student_id=ra.student_id AND r2.assessment_id=ra.assessment_id AND r2.status='Completed')");
        $insert=$pdo->prepare('INSERT INTO report_card (student_id,class_id,academic_term,academic_year,attendance_score,skills_score,softskills_score,portal_assessment_score,overall_score,grade,report_date,comment) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $insertItem=$pdo->prepare('INSERT INTO report_card_topic (reportcard_id,topic_name,item_type,achievement_score) VALUES (?,?,?,?)');
        $topicAvg=array_sum(array_column($topics,'score'))/count($topics)/5*100;
        $softAvg=array_sum(array_column($soft,'score'))/count($soft)/5*100;
        $pdo->beginTransaction(); $created=[]; $skipped=[];
        foreach($studentIds as $sid){
            $valid->execute([$classId,$sid]); $student=$valid->fetch(PDO::FETCH_ASSOC);
            if(!$student){$skipped[]=$sid;continue;}
            $attendanceStmt->execute([$sid,$classId,$year]); $ar=$attendanceStmt->fetch(PDO::FETCH_ASSOC)?:[];
            $present=(int)($ar['present_count']??0); $absent=(int)($ar['absent_count']??0); $count=$present+$absent;
            $attendance=$count?round($present/$count*100,2):0;
            $assessmentStmt->execute([$sid,$year]); $assessmentRaw=$assessmentStmt->fetchColumn();
            $assessment=$assessmentRaw!==false && $assessmentRaw!==null ? max(0,min(100,(float)$assessmentRaw)) : 0;
            $overall=round($attendance*.10+$topicAvg*.30+$softAvg*.10+$assessment*.50,2);
            $grade=$overall>=80?'A':($overall>=60?'B':($overall>=30?'C':'D'));
            $insert->execute([$sid,$classId,$level,$year,$attendance,$topicAvg,$softAvg,$assessment,$overall,$grade,$date?:date('Y-m-d'),$comment?:null]);
            $rid=(int)$pdo->lastInsertId();
            foreach($topics as $it)$insertItem->execute([$rid,$it['name'],'TOPIC',$it['score']]);
            foreach($soft as $it)$insertItem->execute([$rid,$it['name'],'SOFT_SKILL',$it['score']]);
            $created[]=['id'=>$rid,'student_id'=>$sid,'student_name'=>$student['student_name']];
        }
        if(!$created) throw new RuntimeException('No eligible active students were selected for this class.');
        $pdo->commit();
        echo json_encode(['success'=>true,'created'=>$created,'skipped'=>$skipped,'message'=>count($created).' report card(s) generated.']);
    } catch(Throwable $ex) { if($pdo->inTransaction())$pdo->rollBack(); http_response_code(400); echo json_encode(['success'=>false,'message'=>$ex->getMessage()]); }
    exit;
}
// Use the same curriculum source and label normalization as the individual report-card form.
$curriculumOptions = [];
try {
    $curriculumRows = $pdo->query(
        "SELECT stage_name, stage_level, curriculum_module, material_title
         FROM learning_material
         WHERE stage_name IS NOT NULL AND stage_name <> '' AND stage_name <> 'Online'
           AND stage_level IS NOT NULL AND stage_level <> ''
           AND curriculum_module IS NOT NULL AND curriculum_module <> ''
         ORDER BY material_id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($curriculumRows as $row) {
        $stage = trim((string)$row['stage_name']);
        $stageLevel = trim((string)$row['stage_level']);
        $module = trim((string)$row['curriculum_module']);
        $title = trim((string)$row['material_title']);
        if ($stage === '' || $stageLevel === '' || $module === '') continue;
        $subModule = $title;
        if (preg_match('/Mbot\\s+Junior\\s+Level/i', $title)) $subModule = 'Junior Level';
        elseif (preg_match('/Mbot\\s+Intermediate\\s+1/i', $title)) $subModule = 'Intermediate 1 Level';
        elseif (preg_match('/Mbot\\s+Intermediate\\s+2/i', $title)) $subModule = 'Intermediate 2 Level';
        elseif (preg_match('/Mbot\\s+Advance/i', $title)) $subModule = 'Advance Level';
        elseif (preg_match('/Mbot\\s+2\\s*\\(Junior/i', $title)) $subModule = 'Junior Level';
        elseif (preg_match('/Mbot\\s+2\\s*\\(Intermediate/i', $title)) $subModule = 'Intermediate Level';
        elseif (preg_match('/Mbot\\s+2\\s*\\(Advance/i', $title)) $subModule = 'Advance Level';
        else {
            $subModule = preg_replace('/\\s*-\\s*C\\d{1,2}\\s+Notes$/i', '', $title);
            $subModule = preg_replace('/\\s+Revision$/i', '', $subModule);
        }
        $normalized = strtoupper(trim(preg_replace('/\\s+/', ' ', $subModule)));
        $aliases = [
            'ADVANCE'=>'Advance Level','ADVANCED'=>'Advance Level','ADVANCE LEVEL'=>'Advance Level',
            'JUNIOR'=>'Junior Level','JUNIOR LEVEL'=>'Junior Level',
            'INTERMEDIATE 1'=>'Intermediate 1 Level','INTERMEDIATE 1 LEVEL'=>'Intermediate 1 Level','IM1'=>'Intermediate 1 Level',
            'INTERMEDIATE 2'=>'Intermediate 2 Level','INTERMEDIATE 2 LEVEL'=>'Intermediate 2 Level','IM2'=>'Intermediate 2 Level'
        ];
        if (isset($aliases[$normalized])) $subModule = $aliases[$normalized];
        $key = $stage.'|'.$stageLevel.'|'.$module.'|'.$subModule;
        $curriculumOptions[$key] = ['stage'=>$stage,'stage_level'=>$stageLevel,'module'=>$module,'submodule'=>$subModule];
    }
    $curriculumOptions = array_values($curriculumOptions);
    foreach (range(1, 5) as $onlineLevel) $curriculumOptions[] = ['stage'=>'Online','stage_level'=>'Level '.$onlineLevel,'module'=>'','submodule'=>''];
} catch (Throwable $e) { $curriculumOptions = []; }
$classes=$pdo->query("SELECT class_id,class_code,class_name FROM classes ORDER BY class_code")->fetchAll(PDO::FETCH_ASSOC);
$enrolments=$pdo->query("SELECT s.student_id,s.student_name,en.class_id FROM enrollment en INNER JOIN student s ON s.student_id=en.student_id WHERE en.status='Active' ORDER BY s.student_name")->fetchAll(PDO::FETCH_ASSOC);
$studentsByClass=[]; foreach($enrolments as $r){$studentsByClass[(string)$r['class_id']][]=['id'=>(int)$r['student_id'],'name'=>$r['student_name']];}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Generate Report Cards</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"><style>
*{box-sizing:border-box}
:root{--navy:#12345b;--blue:#2477e8;--blue2:#4c9cf5;--ink:#193b63;--muted:#7185a2;--line:#dce8f6;--pale:#f1f7ff;--green:#16845e}
body{margin:0;background:linear-gradient(135deg,#f4f8ff 0%,#edf5ff 48%,#f8fbff 100%);color:var(--ink);font:14px Inter,Arial,sans-serif}
.wrap{max-width:1240px;margin:30px auto;padding:0 24px 42px}
.top{position:relative;overflow:hidden;display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:24px;padding:27px 30px;border-radius:20px;background:linear-gradient(115deg,#12345b 0%,#18539a 58%,#287ce0 100%);box-shadow:0 14px 30px #16477c24}
.top:after{content:"";position:absolute;width:260px;height:260px;border:36px solid #ffffff12;border-radius:50%;right:145px;top:-165px;pointer-events:none}
.top h1{position:relative;z-index:1;font-size:25px;letter-spacing:-.5px;margin:0;color:#fff;font-weight:800}
.top p{position:relative;z-index:1;color:#d9eaff;margin:8px 0 0;font-size:13px;line-height:1.6;max-width:720px}
.top .btn.alt{position:relative;z-index:1;white-space:nowrap;background:#fff;color:#205da8;border:1px solid #ffffffaa;box-shadow:0 5px 14px #092b5026}
.card{position:relative;background:#fff;border:1px solid var(--line);border-radius:17px;padding:25px;margin-bottom:18px;box-shadow:0 8px 25px #173e6b0b;transition:box-shadow .2s,border-color .2s}
.card:hover{box-shadow:0 12px 30px #173e6b12;border-color:#c8dcf4}
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:19px 20px}
.field label{display:block;font-weight:700;margin-bottom:8px;color:#24476f;font-size:13px}
.field input,.field select,.row input,.row select{width:100%;min-height:46px;padding:12px 14px;border:1px solid #d5e2f1;border-radius:10px;color:var(--ink);background:#fbfdff;font:inherit;outline:none;transition:border-color .18s,box-shadow .18s,background .18s}
.field input:focus,.field select:focus,.row input:focus,.row select:focus{border-color:#5b9bed;box-shadow:0 0 0 3px #2477e81a;background:#fff}
.field select:disabled{background:#f2f5f9;color:#9aa8b9;cursor:not-allowed}
.hint{display:block;color:var(--muted);font-size:12px;margin-top:7px;line-height:1.5}
.curriculum-summary{padding:14px 16px;border:1px solid #cfe1f8;border-left:4px solid var(--blue);border-radius:10px;background:linear-gradient(90deg,#eff6ff,#f8fbff);color:#31577f;line-height:1.65;min-height:48px}
.btn{border:0;border-radius:10px;padding:12px 18px;background:linear-gradient(135deg,#2477e8,#1763cc);color:#fff;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:7px;box-shadow:0 5px 13px #2477e82b;transition:transform .15s,box-shadow .15s,filter .15s}
.btn:hover{filter:brightness(1.04);transform:translateY(-1px);box-shadow:0 8px 18px #2477e833}
.btn.alt{background:#eef5ff;color:#2467b8;border:1px solid #d8e8fb;box-shadow:none}
.btn.alt:hover{background:#e4f0ff}
.btn:disabled{opacity:.55;cursor:wait;transform:none}
.students{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;max-height:300px;overflow:auto;margin-top:16px;padding:2px 5px 2px 2px}
.student{display:flex;align-items:center;gap:11px;padding:13px 14px;border:1px solid #e0eaf6;border-radius:11px;background:#fbfdff;color:#315276;cursor:pointer;transition:background .15s,border-color .15s,box-shadow .15s}
.student:hover{background:#f0f7ff;border-color:#9fc5f2;box-shadow:0 3px 10px #1c5fa00d}
.student:has(input:checked){background:#edf5ff;border-color:#6da9ed;box-shadow:inset 0 0 0 1px #6da9ed}
.student input{width:17px;height:17px;accent-color:var(--blue);flex:0 0 auto}
.tools{display:flex;gap:9px;flex-wrap:wrap;align-items:center}
.rows{display:grid;gap:10px}
.row{display:grid;grid-template-columns:1fr 180px 40px;gap:10px;padding:10px;border:1px solid #e4edf8;border-radius:12px;background:#f9fbff}
.remove{border:0;border-radius:9px;background:#fff0f0;color:#c33;font-size:20px;cursor:pointer}
.section{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:-3px -3px 17px;padding-bottom:14px;border-bottom:1px solid #e8eff8}
.section h3{margin:0;color:#173d69;font-size:17px;font-weight:800;letter-spacing:-.2px}
.section .hint{margin-top:5px}
#selectedCount{font-weight:700;color:#2868b7;background:#edf5ff;padding:8px 11px;border-radius:20px}
.status{margin-top:15px;padding:13px 15px;border-radius:10px;background:#edf6ff;color:#24578e;border:1px solid #d4e7fb;display:none;line-height:1.5}
.status.error{background:#fff1f1;color:#b42318;border-color:#ffd7d7}
.actions{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
.actions .small{max-width:760px;font-size:12px;line-height:1.65;color:#7185a2}
#generate{min-width:230px;background:linear-gradient(135deg,#16845e,#0e9a6a);box-shadow:0 6px 16px #16845e2b}
#generate:hover{box-shadow:0 9px 20px #16845e38}
.card:has(#generate){background:linear-gradient(110deg,#f7fbff,#fff);border-color:#d6e6f8}
@media(max-width:760px){.wrap{margin:16px auto;padding:0 13px 28px}.top{align-items:flex-start;flex-direction:column;padding:22px;border-radius:15px}.top h1{font-size:21px}.grid,.students{grid-template-columns:1fr}.card{padding:18px}.section{align-items:flex-start;flex-direction:column}.row{grid-template-columns:1fr 125px 34px}.actions{align-items:stretch}.actions #generate{width:100%}}
</style></head><body><main class="wrap"><div class="top"><div><h1>Bulk Generate Report Cards</h1><p>Create and save report cards for one student or multiple students. Saved records will appear in Student Achievements.</p></div><a class="btn alt" href="student_achievements.php?tab=reports">← Back to Report Cards</a></div>
<div class="card"><div class="grid"><div class="field"><label>Class *</label><select id="classId"><option value="">Select Class</option><?php foreach($classes as $c):?><option value="<?= (int)$c['class_id']?>"><?=e($c['class_code'].' - '.$c['class_name'])?></option><?php endforeach;?></select></div><div class="field" id="bulkStageGroup"><label>Stage *</label><select id="bulkStage"><option value="">Select Stage</option></select></div><div class="field"><label>Stage Level *</label><select id="bulkStageLevel" disabled><option value="">Select Stage Level</option></select></div><div class="field" id="bulkModuleGroup"><label>Module *</label><select id="bulkModule" disabled><option value="">Select Module</option></select></div><div class="field" id="bulkSubmoduleGroup"><label>Sub-module *</label><select id="bulkSubmodule" disabled><option value="">Select Sub-module</option></select></div><input type="hidden" id="level" value=""><div class="field" style="grid-column:1/-1"><label>Selected Sub-module / Programme</label><div id="curriculumSummary" class="curriculum-summary">Please select Stage and Stage Level.</div></div><div class="field"><label>Academic Year *</label><input id="year" type="number" min="2000" max="2100" value="<?=date('Y')?>"></div><div class="field"><label>Report Date *</label><input id="date" type="date" value="<?=date('Y-m-d')?>"></div></div><small class="hint">Select the same Stage, Stage Level, Module and Sub-module as the individual report-card form. Stage 1 Level 3 loads its combined topics without Module or Sub-module.</small></div>
<div class="card"><div class="section"><div><h3>Select Students</h3><small class="hint">Only students with active enrolment in the selected class are listed.</small></div><div class="tools"><span id="selectedCount" class="small">0 selected</span><button type="button" class="btn alt" id="selectAll">Select All</button><button type="button" class="btn alt" id="clearAll">Clear Selection</button></div></div><div id="studentList" class="students"><div class="small">Select a class to load students.</div></div></div>
<div class="card"><div class="section"><div><h3>Class Topics & Achievement</h3><small class="hint">Ratings entered here will be copied to every selected student.</small></div><button class="btn alt" type="button" id="addTopic">+ Add Topic</button></div><div id="topicRows" class="rows"><div class="small">Select a class, level and student to load topics.</div></div></div>
<div class="card"><div class="section"><div><h3>Soft Skills Assessment</h3><small class="hint">Same soft-skill ratings will be applied to all selected students.</small></div><button class="btn alt" type="button" id="addSoft">+ Add Skill</button></div><div id="softRows" class="rows"></div><div class="field" style="margin-top:16px"><label>Teacher's Comment</label><input id="comment" type="text" placeholder="Enter common teacher's comment (optional)"></div></div>
<div class="card"><div class="actions"><div class="small">Attendance and portal assessment are calculated separately for each student. Report cards are saved to the database and will appear in Student Achievements. No PDF or ZIP is downloaded from this page.</div><button class="btn" id="generate" type="button">Generate Report Cards</button></div><div id="status" class="status"></div></div></main>

<script>
const reportCurriculumOptions = <?=json_encode($curriculumOptions,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
const bulkStage=document.getElementById('bulkStage'), bulkStageLevel=document.getElementById('bulkStageLevel'), bulkModule=document.getElementById('bulkModule'), bulkSubmodule=document.getElementById('bulkSubmodule');
function fillBulkSelect(select, placeholder, values){select.innerHTML='';const first=document.createElement('option');first.value='';first.textContent=placeholder;select.appendChild(first);[...new Set(values)].forEach(value=>{const option=document.createElement('option');option.value=value;option.textContent=value;select.appendChild(option)});select.disabled=values.length===0;}
function isBulkOnline(){return isJtcOnlineBulkClass()||/^Online$/i.test((bulkStage.value||'').trim());}
function isBulkOnlineLevel(){return isBulkOnline()&&/^Level\s*[1-5]$/i.test((bulkStageLevel.value||'').trim());}
function isBulkStage1L3(){return /^Stage\s*1$/i.test((bulkStage.value||'').trim()) && /^Level\s*3$/i.test((bulkStageLevel.value||'').trim());}
function isBulkStage2L1(){return /^Stage\s*2$/i.test((bulkStage.value||'').trim()) && /^Level\s*1$/i.test((bulkStageLevel.value||'').trim());}
function isBulkStage2L3(){return /^Stage\s*2$/i.test((bulkStage.value||'').trim()) && /^Level\s*3$/i.test((bulkStageLevel.value||'').trim());}
function isBulkS2L2DroneCoding(){return /^Stage\s*2$/i.test((bulkStage.value||'').trim())&&/^Level\s*2$/i.test((bulkStageLevel.value||'').trim())&&/DRONE\s*CODING/i.test(bulkModule.value||'');}
function isBulkS3L1Mbot2(){return /^Stage\s*3$/i.test((bulkStage.value||'').trim())&&/^Level\s*1$/i.test((bulkStageLevel.value||'').trim())&&/MBOT\s*2/i.test(bulkModule.value||'');}
function isBulkS3L2RoboMaster(){return /^Stage\s*3$/i.test((bulkStage.value||'').trim())&&/^Level\s*2$/i.test((bulkStageLevel.value||'').trim())&&/ROBO\s*MASTER/i.test(bulkModule.value||'');}
function isBulkS3L3(){return /^Stage\s*3$/i.test((bulkStage.value||'').trim())&&/^Level\s*3$/i.test((bulkStageLevel.value||'').trim());}
function isBulkS3L3Programme(){return isBulkS3L3()&&['3D Printing Class','Game Making + Virtual Robotic + Arduino','Space Innovator + AI + IoT'].includes(bulkModule.value);}
function updateCurriculumSummary(){const box=document.getElementById('curriculumSummary');if(isBulkOnlineLevel()){const c=classId.options[classId.selectedIndex]?.text||'';const g=(c.match(/\bG\s*(14|15|16)\b/i)||[])[0]||'group detected from selected JTC class';box.textContent='Online '+bulkStageLevel.value+' · '+g+'. Topics are loaded automatically from the selected class.';return;}if(isBulkStage1L3()){box.textContent='Stage 1 Level 3 combined programme: Drone Simulation, Space Discoverer, Introduction to AI and Introduction to IoT. All six official topics will be included in one report card.';return;}if(isBulkStage2L1()){box.textContent='Stage 2 Level 1: The same 12 official topics will be used for Game Making, 3D Design, Arduino, Microbit and Virtual Robotic.';return;}if(isBulkS2L2DroneCoding()){box.textContent='Stage 2 Level 2 – Drone Coding: choose Drone Pilot Class (12 topics), Drone Surveyor Class (16 topics) or Drone Cargo Class (12 topics).';return;}if(isBulkStage2L3()){box.textContent='Stage 2 Level 3: One combined report card covering Space Explorer (4 classes), 3D Design (4 classes), AI (4 classes) and IoT (4 classes) — 16 classes in total.';return;}if(isBulkS3L1Mbot2()){box.textContent='Stage 3 Level 1 – MBOT 2.0: choose MBOT 2.0 Junior (12 topics), MBOT 2.0 Intermediate (8 topics) or MBOT 2.0 Advance (8 topics).';return;}if(isBulkS3L2RoboMaster()){box.textContent='Stage 3 Level 2 – RoboMaster Class: one programme with 12 official topics.';return;}if(isBulkS3L3()){box.textContent='Stage 3 Level 3: choose 3D Printing Class (16 topics), Game Making + Virtual Robotic + Arduino (12 topics), or Space Innovator + AI + IoT (16 topics).';return;}if(!bulkStage.value||!bulkStageLevel.value){box.textContent='Please select Stage and Stage Level.';return;}if(!bulkModule.value){box.textContent='Stage: '+bulkStage.value+' · Stage Level: '+bulkStageLevel.value+' · Select a Module.';return;}if(!bulkSubmodule.value){box.textContent='Stage: '+bulkStage.value+' · Stage Level: '+bulkStageLevel.value+' · Module: '+bulkModule.value+' · Select a Sub-module.';return;}box.textContent='Stage: '+bulkStage.value+' · Stage Level: '+bulkStageLevel.value+' · Module: '+bulkModule.value+' · Sub-module: '+bulkSubmodule.value;}
function syncBulkLevel(){const hidden=document.getElementById('level');if(isBulkOnlineLevel()){document.getElementById('bulkModuleGroup').style.display='none';document.getElementById('bulkSubmoduleGroup').style.display='none';bulkModule.required=false;bulkSubmodule.required=false;bulkModule.disabled=true;bulkSubmodule.disabled=true;hidden.value='ONLINE '+bulkStageLevel.value.toUpperCase();updateCurriculumSummary();return;}else{document.getElementById('bulkModuleGroup').style.display='';document.getElementById('bulkSubmoduleGroup').style.display='';}const stage1Combined=isBulkStage1L3();const stage2Combined=isBulkStage2L1();const stage2Level3Combined=isBulkStage2L3();const s3l2RoboMaster=isBulkS3L2RoboMaster();const s3l3=isBulkS3L3();const combined=stage1Combined||stage2Combined||stage2Level3Combined;document.getElementById('bulkModuleGroup').style.display=combined?'none':'';document.getElementById('bulkSubmoduleGroup').style.display=(combined||s3l2RoboMaster||s3l3)?'none':'';bulkModule.required=!combined;bulkSubmodule.required=!(combined||s3l2RoboMaster||s3l3);bulkModule.disabled=combined||bulkModule.options.length<=1;bulkSubmodule.disabled=combined||s3l2RoboMaster||s3l3||bulkSubmodule.options.length<=1;if(stage1Combined){hidden.value='STAGE 1 LEVEL 3';}else if(stage2Combined){hidden.value='STAGE 2 LEVEL 1';}else if(stage2Level3Combined){hidden.value='STAGE 2 LEVEL 3';}else if(s3l2RoboMaster){hidden.value='ROBO MASTER CLASS';}else if(s3l3){hidden.value=bulkModule.value||'';}else{hidden.value=bulkSubmodule.value||'';}updateCurriculumSummary();}
fillBulkSelect(bulkStage,'Select Stage',reportCurriculumOptions.filter(x=>!/^Online$/i.test(x.stage)).map(x=>x.stage));
bulkStage.addEventListener('change',()=>{const rows=reportCurriculumOptions.filter(x=>x.stage===bulkStage.value);fillBulkSelect(bulkStageLevel,'Select Stage Level',rows.map(x=>x.stage_level));fillBulkSelect(bulkModule,'Select Module',[]);fillBulkSelect(bulkSubmodule,'Select Sub-module',[]);document.getElementById('level').value='';syncBulkLevel();loadTopics();});
bulkStageLevel.addEventListener('change',()=>{if(isBulkOnlineLevel()){fillBulkSelect(bulkModule,'Not required',[]);fillBulkSelect(bulkSubmodule,'Not required',[]);syncBulkLevel();loadTopics();return;}const rows=reportCurriculumOptions.filter(x=>x.stage===bulkStage.value&&x.stage_level===bulkStageLevel.value);if(isBulkS3L3()){fillBulkSelect(bulkModule,'Select Programme',['3D Printing Class','Game Making + Virtual Robotic + Arduino','Space Innovator + AI + IoT']);}else{fillBulkSelect(bulkModule,'Select Module',rows.map(x=>x.module));}fillBulkSelect(bulkSubmodule,'Select Sub-module',[]);document.getElementById('level').value='';syncBulkLevel();loadTopics();});
bulkModule.addEventListener('change',()=>{if(isBulkS3L3()){fillBulkSelect(bulkSubmodule,'Not required',[]);document.getElementById('level').value=bulkModule.value||'';syncBulkLevel();loadTopics();return;}const rows=reportCurriculumOptions.filter(x=>x.stage===bulkStage.value&&x.stage_level===bulkStageLevel.value&&x.module===bulkModule.value);const choices=isBulkS2L2DroneCoding()?['Drone Pilot Class','Drone Surveyor Class','Drone Cargo Class']:(isBulkS3L1Mbot2()?['MBOT 2.0 Junior','MBOT 2.0 Intermediate','MBOT 2.0 Advance']:(isBulkS3L2RoboMaster()?['RoboMaster Class']:rows.map(x=>x.submodule)));fillBulkSelect(bulkSubmodule,(isBulkS2L2DroneCoding()?'Select Drone Coding Class':(isBulkS3L1Mbot2()?'Select MBOT 2.0 Programme':(isBulkS3L2RoboMaster()?'Select RoboMaster Programme':'Select Sub-module'))),choices);document.getElementById('level').value='';syncBulkLevel();loadTopics();});
bulkSubmodule.addEventListener('change',()=>{document.getElementById('level').value=bulkSubmodule.value;loadTopics();});
const studentsByClass=<?=json_encode($studentsByClass,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
const classId=document.getElementById('classId'), level=document.getElementById('level'), year=document.getElementById('year'), studentList=document.getElementById('studentList'), topicRows=document.getElementById('topicRows'), softRows=document.getElementById('softRows'), statusBox=document.getElementById('status');
function showStatus(msg,error=false){statusBox.style.display='block';statusBox.className='status'+(error?' error':'');statusBox.textContent=msg;}
function addRow(container,name='',score=5){const row=document.createElement('div');row.className='row';const n=document.createElement('input');n.value=name;n.placeholder=container===topicRows?'Class topic':'Soft skill description';n.required=true;const s=document.createElement('select');[1,2,3,4,5].forEach(v=>{const o=document.createElement('option');o.value=v;o.textContent='★'.repeat(v)+' ('+v+'/5)';if(v===Number(score))o.selected=true;s.appendChild(o)});const rm=document.createElement('button');rm.type='button';rm.className='remove';rm.textContent='×';rm.onclick=()=>row.remove();row.append(n,s,rm);container.appendChild(row);}
function updateSelectedCount(){const count=studentList.querySelectorAll('input[type=checkbox]:checked').length;document.getElementById('selectedCount').textContent=count+' selected';const generateButton=document.getElementById('generate');if(generateButton){generateButton.textContent=count===1?'Generate & Save Report Card':count>1?'Generate & Save '+count+' Report Cards':'Generate Report Cards';}}
function loadStudents(){const arr=studentsByClass[String(classId.value)]||[];studentList.innerHTML='';if(!arr.length){studentList.textContent='No active students found for this class.';updateSelectedCount();return;}arr.forEach(st=>{const label=document.createElement('label');label.className='student';const cb=document.createElement('input');cb.type='checkbox';cb.value=st.id;cb.checked=false;cb.addEventListener('change',updateSelectedCount);const span=document.createElement('span');span.textContent=st.name+' (ID: '+st.id+')';label.append(cb,span);studentList.appendChild(label)});updateSelectedCount();}
function isJtcOnlineBulkClass(){const label=classId.options[classId.selectedIndex]?.text||'';return /\bJTC\s*G\s*(14|15|16)\b/i.test(label)||(/\bG\s*(14|15|16)\b/i.test(label)&&/BAU\s+VIRTUAL/i.test(label));}
function setupBulkOnlineClassMode(){const online=isJtcOnlineBulkClass();document.getElementById('bulkStageGroup').style.display=online?'none':'';if(online)bulkStage.value='Online';const levelLabel=bulkStageLevel.closest('.field')?.querySelector('label');if(levelLabel)levelLabel.textContent=online?'Level *':'Stage Level *';if(online){bulkStage.value='Online';fillBulkSelect(bulkStageLevel,'Select Level',['Level 1','Level 2','Level 3','Level 4','Level 5']);fillBulkSelect(bulkModule,'Not required',[]);fillBulkSelect(bulkSubmodule,'Not required',[]);bulkModule.required=false;bulkSubmodule.required=false;document.getElementById('bulkModuleGroup').style.display='none';document.getElementById('bulkSubmoduleGroup').style.display='none';document.getElementById('level').value='';}else{fillBulkSelect(bulkStage,'Select Stage',reportCurriculumOptions.filter(x=>!/^Online$/i.test(x.stage)).map(x=>x.stage));bulkStage.value='';fillBulkSelect(bulkStageLevel,'Select Stage Level',[]);document.getElementById('bulkModuleGroup').style.display='';document.getElementById('bulkSubmoduleGroup').style.display='';bulkModule.required=true;bulkSubmodule.required=true;document.getElementById('level').value='';}syncBulkLevel();loadTopics();updateCurriculumSummary();}
classId.addEventListener('change',()=>{loadStudents();setupBulkOnlineClassMode()});
// Populate the student list for the initially selected class before loading topics.
// Without this, loadTopics() finds no student checkbox and exits with the placeholder message.
loadStudents();
// Apply Online Class mode on initial load too, not only after changing Class.
setupBulkOnlineClassMode();
level.addEventListener('change',loadTopics);year.addEventListener('change',loadTopics);
async function loadTopics(){topicRows.innerHTML='';const selected=studentList.querySelector('input[type=checkbox]:checked')||studentList.querySelector('input[type=checkbox]');if(!classId.value||!level.value||!selected){topicRows.innerHTML='<div class="small">Select class and report level to load topics.</div>';return;}
if(isBulkOnlineLevel()){const fd=new FormData();fd.append('action','fetch_report_data');fd.append('student_id',selected.value);fd.append('class_id',classId.value);fd.append('academic_year',year.value);fd.append('level',level.value);fd.append('stage','Online');fd.append('stage_level',bulkStageLevel.value);try{const r=await fetch('student_achievements.php',{method:'POST',body:fd});const d=await r.json();if(!d.success)throw new Error(d.message);(d.topics||[]).forEach(t=>addRow(topicRows,t,5));if(!d.topics?.length)addRow(topicRows);showStatus(d.message||'Online topics loaded.');}catch(e){showStatus('Could not load Online topics: '+e.message,true);}return;}
if(isBulkStage2L1()){
 const stage2Level1Topics = ["LED Control and Buzzer Activation", "Learn circuit basics, simulate in Tinkercad, and explore Arduino Uno", "Apply flowcharts and Tinkercad to build circuits with digital and analog inputs.", "Learn circuit basics, simulate in Tinkercad, and program LED", "Explore Microbit basics, code navigation, and create projects", "Utilize advanced Microbit features and coding techniques", "Explore sound wave conversion, tone programming, and interactive music", "Learn Microbit basics, servo integration, and use conditional logic", "Discover coding basics through simple analogies and learn game-building", "Learn coding fundamentals while programming a robot for navigation.", "Explore coding fundamentals through analogies and learn detect colors", "Discover robotics basics, program robots for challenges"];
 stage2Level1Topics.forEach(t=>addRow(topicRows,t,5));
 showStatus('12 Stage 2 Level 1 topics loaded.');
 return;
}
if(isBulkS2L2DroneCoding() && ['Drone Pilot Class','Drone Surveyor Class','Drone Cargo Class'].includes(bulkSubmodule.value)){
 const s2l2Topics={
 'Drone Pilot Class':['First Drone Flight using Mobile Applications.','Basic Drone Navigation from Point A to Point B (Part 1).','Practising Drone Navigation and Direction Control (Part 2).','Drone Stabilisation through Press-and-Release Movement.','Drone Troubleshooting: Understanding and Replacing Propellers.','Revision and Hands-on Drone Flying Activities.','Advanced Point-to-Point Drone Navigation (Part 3).','Drone Safety Rules and Flying Precautions.','Aerial Photography using a Drone Camera.','Improving Point-to-Point Flight Skills (Part 4).','Basic Aviation Concepts and Technical Terminology.','Remote Control Junior Challenge I: Applying Drone Flying Skills.'],
 'Drone Surveyor Class':['Introduction to Micro:bit and its basic functions.','Micro:bit Programming Fundamentals (Part 1).','Micro:bit Programming and Basic Coding (Part 2).','Micro:bit Programming and Interactive Functions (Part 3).','Controlling Drones using Micro:bit (Part 1).','Drone Control Programming using Micro:bit (Part 2).','Single-Hand Micro:bit Drone Control.','Two-Hand Micro:bit Drone Control.','Revision and Hands-on Programming Activities.','Creating Tables and Entering Data in Spreadsheets (Part 1).','Organising Spreadsheet Data and Values (Part 2).','Integrating Spreadsheets with Drone Operations.','Collecting Micro:bit Data and Recording it in Spreadsheets.','Controlling Drones using Spreadsheet Values (Part 1).','Advanced Spreadsheet-Based Drone Control (Part 2).','Intermediate Drone Racing Challenge.'],
 'Drone Cargo Class':['Understanding Coordinates for drone navigation.','Introduction to 3D Design using Tinkercad.','Creating a First 3D Design using Tinkercad.','Designing a Custom Drone Hook using 3D Modelling.','Introduction to Drone Cargo Systems and Applications.','Revision and Hands-on Design Activities.','Understanding Communication for Drone Traffic Control.','Introduction to 3D Printing and its Applications.','3D Printing Drone Hooks and Setting Up Payload Cargo.','Testing Drone Cargo Delivery and Payload Handling.','Calculating Drone Performance and Delivery Efficiency.','Advanced Drone Racing Challenge.']};
 s2l2Topics[bulkSubmodule.value].forEach(t=>addRow(topicRows,t,5));
 showStatus(s2l2Topics[bulkSubmodule.value].length+' official topics loaded for '+bulkSubmodule.value+'.');return;
}
if(isBulkStage2L3()){
 const stage2Level3Topics = [
  'Mechanical Design in Robotics',
  'Energy Concepts in Space Robotics',
  'Integrating Temperature Sensors in Space Robotics',
  'The Role of Robots in Space Exploration',
  'Getting Started with CodeBlocks: Basics of Shape Manipulation',
  'Creating Gears with CodeBlocks: Advanced Shape Manipulation',
  'Arduino Prototyping Essentials',
  '3D Printing Your Prototype',
  'AI in Everyday Life: Understanding and Exploring Artificial Intelligence',
  'AI Recognition',
  'Introduction to AI Images: Tools and Concepts',
  'Mastering AI Image Generation: Ethics, Creativity, and Projects',
  'Connecting Blynk with Microcontrollers: ESP8266 Basics',
  'Reading Sensor Data and Sending to Blynk App',
  'Automating LEDs with Blynk App: Timers and Conditions',
  'Automated Light Control: IoT with LDR and Blynk'
 ];
 stage2Level3Topics.forEach(t=>addRow(topicRows,t,5));
 showStatus('16 Stage 2 Level 3 topics loaded for Space Explorer, 3D Design, AI and IoT.');
 return;
}
if(isBulkS3L1Mbot2() && ['MBOT 2.0 Junior','MBOT 2.0 Intermediate','MBOT 2.0 Advance'].includes(bulkSubmodule.value)){
 const s3l1Topics={
  'MBOT 2.0 Junior':['Introduction of the components on Mbot2, Mbolck5, and reset button','Basic Movements','Introduction of light sensor, and sound sensor','Introduction of gyroscope & accelerometer, and ultrasonic sensor','Introduction of Quad RGB sensor, and timer','Line diagram, and table diagram.','Voice recording using Mbot2','Obstacle detection','Follow line and detect color','Challenge Follow line and detect color','Gyroscope and accelerometer','Coding Mbot2 based on Map given'],
  'MBOT 2.0 Intermediate':['Introduction LAN connection between Mbot2','Communication between Mbot2','Communication between Mbot2 and sprite','Speech recognition and wifi connection','Mbot2 as a waiter','Mbot2 as a waiter and customer','Picture recognition','Mbot2 as a tourist guide'],
  'MBOT 2.0 Advance':['Introduction and installation of gripper','Introduction of Bluetooth controller and basic movement (button)','Joystick movement and gripper coding','Combination of Gripper and Mbot2 movement','Introduction to Autonomous Line Movement','Autonomous movement coding','Combination Autonomous and Manual','Test run MakeX competition (Inspire smart logistics)']
 };
 s3l1Topics[bulkSubmodule.value].forEach(t=>addRow(topicRows,t,5));
 showStatus(s3l1Topics[bulkSubmodule.value].length+' official topics loaded for '+bulkSubmodule.value+'.');return;
}
if(isBulkS3L3Programme()){
 const s3l3Topics={
 '3D Printing Class':['Introduction to 3D Printing Technology and Its Applications','Exploring the 17 Sustainable Development Goals Through Technology','Understanding 3D Printer Components, Materials and Safety Procedures','Tinkercad Revision and Sustainable 3D Design Principles','3D Modelling and Designing a Functional Desk Organizer','Understanding 3D Printing Settings for Quality and Material Efficiency','Preparing and Printing 3D Models Using a 3D Printer','Introduction to Mechanical Hand Fan Design and Sustainable Innovation','Designing and Modelling Gears for Mechanical Rotation','Designing and Modelling Axles for Mechanical Support and Rotation','Designing and Modelling Cranks for Manual Mechanical Operation','Designing and Constructing Frames for Mechanical Support','Introduction to GSP Project Objectives and Design Challenges','Developing and Modelling the Initial GSP Project Prototype','GSP Project Documentation and Final Presentation Preparation','GSP Project Final Presentation and Design Demonstration'],
 'Game Making + Virtual Robotic + Arduino':['Building a Brick Breaker Game with mBlock5','Creating a Soccer Game in mBlock5','Basketball Game Development in mBlock5','Basketball Game Development in mBlock5: Advanced Features','Intro to Robotics and Coding with Virtual Robots','Puzzle Game Development with VEX Code','Hour of Code: Create a Computer Game with Lightbox and VEX Code','Platform Game Development with VEX Code','Smart Systems with Arduino: Serial Monitor and Servo Basics','Smart Irrigation System Project: Understanding Plants and Technology','Coin Bank Project: Saving Money with MicroBits and 3D Design','Solar Installation Session: Exploring Renewable Energy with a DIY Solar Car'],
 'Space Innovator + AI + IoT':['Designing a Stable Robot Chassis Plate Using Tinkercad','Designing an Extendable Bogie Arm for Uneven Terrain Navigation','Designing Side Arms for Improved Robot Articulation and Stability','Designing Strong Interlocking Triangle Blocks for Robot Assembly','Designing Axle Mounts and Centre Pivot Joints for Modular Connections','DC Motor Wiring and Motion Control Programming Using JAZROBOT C02','Robot Assembly and Space Terrain Simulation Setup','Robot Movement Testing, Troubleshooting and Performance Improvements','Introduction to AI-Powered Note-Taking and Video Content Summarization','Advanced Note-Taking Techniques Using AI Tools and Critical Analysis','Introduction to AI Video Generation Tools and Creative Storyboarding','AI Video Production: Scriptwriting, Storyboarding, Editing and Final Project','Developing IoT Light Detection and Blynk Notifications Using LDR Sensors','Building an IoT Digital Thermometer with Temperature Sensors and Blynk','Creating an IoT Smart Alarm Clock with RTC Module and Blynk Integration','Developing an IoT Push-Button Lock System with Blynk Remote Control']};
 s3l3Topics[bulkModule.value].forEach(t=>addRow(topicRows,t,5));
 showStatus(s3l3Topics[bulkModule.value].length+' official topics loaded for '+bulkModule.value+'.');return;
}
if(isBulkS3L2RoboMaster()){
 const s3l2RoboMasterTopics=[
  'Introduction to DJI RoboMaster S1 & Scratch Programming',
  'Mastering RoboMaster: Drifting & Directional Control',
  'Advanced Movement Patterns: Zig-Zag & Twister',
  'Programming Action Sequences: Sequence Attack',
  'Dynamic Navigation: Orbital Movement & Obstacle Dodging',
  'Movement Programming: Revision & Practical Assessment',
  'Smart Response: Counter-Attack Programming',
  'Omnidirectional Navigation: Multi-Directional Movement Control',
  'Autonomous Navigation: Target Detection & Tracking',
  'Sensor-Based Navigation: Autonomous Line Following',
  'Intelligent Vision: Object Recognition & Spotting',
  'Robotics Integration: Final Revision & Practical Assessment'
 ];
 s3l2RoboMasterTopics.forEach(t=>addRow(topicRows,t,5));
 showStatus('12 official topics loaded for RoboMaster Class.');return;
}
const fd=new FormData();fd.append('action','fetch_report_data');fd.append('student_id',selected.value);fd.append('class_id',classId.value);fd.append('academic_year',year.value);fd.append('level',level.value);fd.append('module',bulkModule.value||'');fd.append('stage',bulkStage.value||'');fd.append('stage_level',bulkStageLevel.value||'');try{const r=await fetch('student_achievements.php',{method:'POST',body:fd});const d=await r.json();if(!d.success)throw new Error(d.message);(d.topics||[]).forEach(t=>addRow(topicRows,t,5));if(!d.topics?.length)addRow(topicRows);showStatus(d.message||'Topics loaded.');}catch(e){addRow(topicRows);showStatus('Could not auto-load topics: '+e.message,true);}}
classId.addEventListener('change',loadTopics);
document.getElementById('selectAll').onclick=()=>{studentList.querySelectorAll('input[type=checkbox]').forEach(x=>x.checked=true);updateSelectedCount();};document.getElementById('clearAll').onclick=()=>{studentList.querySelectorAll('input[type=checkbox]').forEach(x=>x.checked=false);updateSelectedCount();};
document.getElementById('addTopic').onclick=()=>addRow(topicRows);document.getElementById('addSoft').onclick=()=>addRow(softRows);
addRow(softRows,'Ability to develop teamwork skills with other students.',5);addRow(softRows,'Ability to communicate and respond well during learning session.',5);addRow(softRows,'Attitude and behavior during class session.',5);
function rowsData(container){return [...container.querySelectorAll('.row')].map(r=>({name:r.querySelector('input').value.trim(),score:r.querySelector('select').value})).filter(x=>x.name);}
document.getElementById('generate').onclick=async()=>{
 const selected=[...studentList.querySelectorAll('input[type=checkbox]:checked')].map(x=>x.value);
 const topics=rowsData(topicRows), soft=rowsData(softRows);
 if(!classId.value||!level.value||!selected.length||!topics.length||!soft.length){showStatus('Please select class, report level, at least one student, class topics and soft skills.',true);return;}
 const btn=document.getElementById('generate');btn.disabled=true;
 try{
  showStatus('Saving report cards to the database...');
  const fd=new FormData();fd.append('action','bulk_generate');fd.append('class_id',classId.value);fd.append('academic_year',year.value);fd.append('report_level',level.value);fd.append('stage',bulkStage.value);fd.append('stage_level',bulkStageLevel.value);fd.append('report_date',document.getElementById('date').value);fd.append('comment',document.getElementById('comment').value);
  selected.forEach(x=>fd.append('student_ids[]',x));
  topics.forEach(x=>{fd.append('topic_name[]',x.name);fd.append('topic_score[]',x.score)});
  soft.forEach(x=>{fd.append('soft_skill_name[]',x.name);fd.append('soft_skill_score[]',x.score)});
  const resp=await fetch('bulk_generate_report_cards.php',{method:'POST',body:fd,credentials:'same-origin'});
  const data=await resp.json();
  if(!resp.ok||!data.success)throw new Error(data.message||'Unable to save report cards.');
  let message=data.message||((data.created||[]).length+' report card(s) saved successfully.');
  if(data.skipped?.length)message+=' '+data.skipped.length+' student(s) skipped because they are not actively enrolled in this class.';
  showStatus(message+' Returning to Student Achievements...');
  btn.textContent='Saved Successfully';
  setTimeout(()=>{window.location.href='student_achievements.php?tab=reports';},1800);
 }catch(e){showStatus(e.message||'Unable to save report cards.',true);btn.disabled=false;}
};
</script></body></html>
