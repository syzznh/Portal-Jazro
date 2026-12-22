<?php
require_once __DIR__ . '/db.php';

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$message = '';
$messageType = 'success';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_blooket') {
            $id = (int)($_POST['blooket_id'] ?? 0);
            $name = trim($_POST['blooket_name'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $level = trim($_POST['level'] ?? '');
            $url = trim($_POST['blooket_url'] ?? '');
            if ($name === '') throw new RuntimeException('Please enter the Blooket game name.');
            if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('Please enter a valid URL starting with https://.');

            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE blooket SET blooket_name=?, category=?, level=?, blooket_url=? WHERE blooket_id=?');
                $stmt->execute([$name, $category ?: null, $level ?: null, $url ?: null, $id]);
                $message = 'Blooket game updated successfully.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO blooket (blooket_name, category, level, blooket_url) VALUES (?, ?, ?, ?)');
                $stmt->execute([$name, $category ?: null, $level ?: null, $url ?: null]);
                $message = 'Blooket game added successfully.';
            }
        } elseif ($action === 'delete_blooket') {
            $id = (int)($_POST['blooket_id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM blooket WHERE blooket_id=?');
            $stmt->execute([$id]);
            $message = $stmt->rowCount() ? 'Blooket game deleted.' : 'Blooket game was not found.';

        }
    }
} catch (Throwable $e) {
    $message = $e->getMessage();
    $messageType = 'error';
}

$blookets = [];
try {
    $blookets = $pdo->query('SELECT blooket_id, blooket_name, category, level, blooket_url FROM blooket ORDER BY blooket_name')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $message = 'Unable to load Blooket data. Please check the blooket table.';
    $messageType = 'error';
}

$editItem = null;
if (isset($_GET['edit'])) {
    foreach ($blookets as $game) if ((int)$game['blooket_id'] === (int)$_GET['edit']) $editItem = $game;
}
$totalGames = count($blookets);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Blooket | JAZRO Admin Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<style>
:root{--blue:#2878f5;--navy:#163664;--muted:#7c8eaa;--line:#e4edfa;--bg:#f5f9ff}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--navy);font:13px Inter,Arial,sans-serif}button,input,select{font:inherit}a{text-decoration:none}
.admin-sidebar{position:fixed;inset:0 auto 0 0;z-index:5;display:flex;flex-direction:column;width:245px;padding:24px 15px 17px;border-right:1px solid var(--line);background:#fff}.admin-brand{display:flex;align-items:center;gap:11px;min-height:72px;padding:0 7px 20px;border-bottom:1px solid var(--line)}.admin-brand img{width:59px;height:59px;object-fit:contain}.admin-brand span{color:var(--blue);font-size:10px;font-weight:800;letter-spacing:1.6px}.nav-caption{margin:26px 10px 12px;color:#91a2bb;font-size:9px;font-weight:800;letter-spacing:1.6px}.admin-nav{display:grid;gap:6px;flex:1 1 auto;min-height:0;overflow-y:auto;overflow-x:hidden;align-content:start;padding-bottom:15px}.admin-nav a{display:flex;align-items:center;gap:12px;min-height:43px;padding:11px 13px;border-radius:10px;color:#60738f;font-size:12px;font-weight:600}.admin-nav a.active,.admin-nav a:hover{background:#e8f2ff;color:var(--blue)}.nav-icon{display:grid;width:23px;height:23px;place-items:center;border-radius:7px;background:#f0f6ff}.sidebar-bottom{margin-top:auto;padding-top:15px;border-top:1px solid var(--line)}.sidebar-bottom small{display:block;padding:14px 12px 0;color:#9aaac0;font-size:9px}.logout-link{display:flex;align-items:center;gap:12px;min-height:43px;padding:11px 13px;border-radius:10px;color:#60738f;font-size:12px;font-weight:600}.logout-link:hover{background:#f0f6ff;color:var(--blue)}
.main{margin-left:245px;min-height:100vh}.topbar{position:sticky;top:0;z-index:4;min-height:72px;padding:12px 30px;background:#ffffffed;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between}.top-title strong{display:block;font-size:15px}.top-title small{display:block;margin-top:4px;color:var(--muted);font-size:10px}.avatar{width:39px;height:39px;border-radius:50%;display:grid;place-items:center;background:linear-gradient(145deg,#55baff,#2870f4);color:#fff;font-weight:800}.account{display:flex;align-items:center;gap:10px}.account small{display:block;color:var(--muted);font-size:10px}.content{max-width:1700px;margin:auto;padding:26px 30px}.intro{display:flex;align-items:center;justify-content:space-between;min-height:155px;margin-bottom:20px;padding:27px 32px;border-radius:19px;background:linear-gradient(115deg,#173d78,#286de0 65%,#849ff2);color:white;box-shadow:0 12px 28px #235bb426}.eyebrow{margin-bottom:9px;color:#c9dcff;font-size:9px;font-weight:800;letter-spacing:1.7px}.intro h1{margin:0;font-size:27px}.intro p{max-width:600px;color:#e1ebff;font-size:12px;line-height:1.7}.hero-icon{margin-right:30px;font-size:70px}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px}.stat-card,.panel{border:1px solid var(--line);border-radius:14px;background:#fff}.stat-card{padding:18px}.stat-top{display:flex;justify-content:space-between;color:var(--muted);font-size:10px;font-weight:700}.stat-icon{width:39px;height:39px;display:grid;place-items:center;border-radius:11px;background:#eaf2ff;font-size:18px}.stat-number{display:block;margin-top:12px;font-size:27px;font-weight:800}.stat-note{margin-top:4px;color:var(--muted);font-size:10px}.panel{margin-bottom:18px;padding:21px}.panel-head{display:flex;justify-content:space-between;gap:12px;margin-bottom:17px}.panel-head h2{margin:0;font-size:15px}.panel-head p{margin:5px 0 0;color:var(--muted);font-size:10px}.kicker{display:block;margin-bottom:7px;color:var(--blue);font-size:9px;font-weight:800;letter-spacing:1.3px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.field{display:flex;flex-direction:column;gap:7px}.field label{font-size:10px;font-weight:800;color:#425976}.control{width:100%;min-height:42px;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:#fff;color:#425976;font-size:11px;outline:none}.control:focus,.search:focus{border-color:#8db6ff;box-shadow:0 0 0 3px #2878f510}.hint{color:var(--muted);font-size:9px}.actions{display:flex;justify-content:flex-end;gap:9px;margin-top:16px}.primary{min-height:40px;padding:0 17px;border:0;border-radius:9px;background:var(--blue);color:white;font-size:11px;font-weight:700}.secondary,.action-link{display:inline-flex;align-items:center;justify-content:center;min-height:30px;padding:0 10px;border:1px solid var(--line);border-radius:8px;background:white;color:#60738f;font-size:10px;font-weight:700}.danger{color:#c74655;border-color:#ffe0e3}.notice{margin-bottom:16px;padding:12px 15px;border-radius:10px;font-size:11px}.success{background:#e5f8ef;color:#13885a}.error{background:#fff0f1;color:#c74655}.toolbar{display:flex;gap:10px;margin-bottom:13px}.search{flex:1;height:41px;padding:0 13px;border:1px solid var(--line);border-radius:9px;font-size:11px;outline:none}.table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:12px}table{width:100%;min-width:760px;border-collapse:collapse}th,td{padding:13px 14px;text-align:left;border-bottom:1px solid #edf2fa}th{background:#f8fbff;color:#71839d;font-size:9px;text-transform:uppercase;letter-spacing:.7px}td{color:#425976;font-size:11px}tbody tr:last-child td{border-bottom:0}.main-name{font-weight:700;color:var(--navy)}.sub{display:block;margin-top:4px;color:var(--muted);font-size:10px}.pill{display:inline-flex;padding:5px 8px;border-radius:20px;background:#f0f3f8;color:#75849a;font-size:9px;font-weight:800}.pill.completed{background:#e5f8ef;color:#13885a}.pill.progress{background:#fff5e8;color:#c47b1e}.inline-form{display:flex;align-items:center;gap:5px;flex-wrap:wrap}.inline-form select,.inline-form input{min-height:29px;max-width:125px;padding:4px 6px;border:1px solid var(--line);border-radius:7px;font-size:9px}.empty{padding:30px;text-align:center;color:var(--muted);font-size:11px}
@media(max-width:760px){.admin-sidebar{position:relative;width:100%;height:auto;padding:12px}.admin-brand{min-height:48px;padding-bottom:10px}.admin-brand img{width:40px;height:40px}.nav-caption,.sidebar-bottom{display:none}.admin-nav{grid-template-columns:repeat(2,1fr)}.main{margin-left:0}.topbar{position:static;padding:12px 15px}.account{display:none}.content{padding:18px 13px}.stats{grid-template-columns:1fr}.form-grid{grid-template-columns:1fr}.intro{padding:22px}.intro h1{font-size:23px}.hero-icon{font-size:45px;margin:0}}

/* ===== MATCH ASSIGN TO SESSION PAGE DIMENSIONS ===== */
.content{width:100%;max-width:1750px;padding:30px 34px}
.intro{position:relative;overflow:hidden;min-height:178px;padding:30px 36px;margin-bottom:25px;border:0;border-radius:20px;background:linear-gradient(118deg,#173d78 0%,#286de0 62%,#789cf4 100%);align-items:center;box-shadow:0 12px 30px rgba(35,91,180,.15)}
.intro>div:first-child{position:relative;z-index:2}
.intro::after{display:none}
.intro .eyebrow{color:#c9dcff;letter-spacing:2px;margin-bottom:12px}
.intro h1{color:#fff;font-size:30px;letter-spacing:-.8px}
.intro p{color:#e0ebff;max-width:620px;line-height:1.8}
.hero-mark{position:absolute;right:55px;top:50%;transform:translateY(-50%) rotate(-10deg);display:grid;place-items:center;width:126px;height:126px;border:1px solid rgba(255,255,255,.2);border-radius:32px;background:rgba(255,255,255,.12);font-size:68px;box-shadow:0 15px 35px rgba(13,42,91,.12)}
.stats{gap:18px;margin-bottom:25px}
.stat-card{position:relative;overflow:hidden;padding:23px;border:1px solid #e8eef9;border-radius:17px;background:#fff;box-shadow:0 5px 18px rgba(35,70,120,.045);transition:transform .2s ease,box-shadow .2s ease}
.stat-card:hover{transform:translateY(-4px);box-shadow:0 12px 25px rgba(35,70,120,.09)}
.stat-top{color:#7183a1;font-size:10px;letter-spacing:.7px}
.stat-icon{width:44px;height:44px;border-radius:13px;font-size:20px}
.stat-card:nth-child(1) .stat-icon{background:#e9f1ff}
.stat-card:nth-child(2) .stat-icon{background:#eeeaff}
.stat-card:nth-child(3) .stat-icon{background:#e4f8f1}
.stat-number{margin-top:17px;color:#173d78;font-size:32px;font-weight:800}
.stat-note{color:#8493ad;font-size:11px}
.panel{padding:24px;border-radius:17px;box-shadow:0 5px 18px rgba(35,70,120,.035)}
.panel-head{margin-bottom:21px}
.panel-head h2{font-size:16px;letter-spacing:-.2px}
.toolbar input,.toolbar select{border-color:#e0e9f6;border-radius:10px}
.table-wrap{border-color:#e5edf8;border-radius:12px}
th{background:#f6f9ff;color:#7588a5}
.pill{padding:6px 10px}
@media(max-width:760px){.content{padding:20px 15px}.intro{min-height:160px;padding:25px}.intro h1{font-size:24px}.hero-mark{right:18px;width:75px;height:75px;border-radius:20px;font-size:39px;opacity:.8}.panel{padding:17px}}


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




/* Blooket header: match Learning Materials screenshot */
.admin-topbar{
    height:86px!important;
    min-height:86px!important;
    padding:0 30px!important;
    box-sizing:border-box!important;
    display:flex!important;
    align-items:center!important;
}
.content{
    width:100%!important;
    max-width:1700px!important;
    margin:0 auto!important;
    padding:28px 30px 35px!important;
    box-sizing:border-box!important;
}
.intro{
    display:flex!important;
    justify-content:space-between!important;
    align-items:flex-end!important;
    gap:18px!important;
    flex-wrap:wrap!important;
    min-height:0!important;
    margin:0 0 19px!important;
    padding:0!important;
    border:0!important;
    border-radius:0!important;
    background:transparent!important;
    color:var(--navy)!important;
    box-shadow:none!important;
    overflow:visible!important;
}
.intro>div:first-child{
    position:static!important;
    z-index:auto!important;
    display:block!important;
    margin:0!important;
    padding:0!important;
}
.eyebrow{
    display:inline-flex!important;
    align-items:center!important;
    justify-content:center!important;
    height:39px!important;
    min-height:39px!important;
    margin:0 0 11px!important;
    padding:0 18px!important;
    border:0!important;
    border-radius:999px!important;
    background:#fff!important;
    color:var(--blue)!important;
    font-size:9px!important;
    font-weight:800!important;
    letter-spacing:1.6px!important;
    line-height:1!important;
    box-sizing:border-box!important;
    box-shadow:none!important;
}
.intro h1{
    margin:0!important;
    padding:0!important;
    color:var(--navy)!important;
    font-size:27px!important;
    font-weight:800!important;
    letter-spacing:-.8px!important;
    line-height:1.2!important;
    text-shadow:none!important;
}
.intro p{
    max-width:none!important;
    margin:8px 0 0!important;
    padding:0!important;
    color:var(--muted)!important;
    font-size:12px!important;
    font-weight:400!important;
    line-height:1.7!important;
}
.hero-mark{display:none!important}
@media(max-width:900px){
    .admin-topbar{height:66px!important;min-height:66px!important;padding:0 15px!important}
    .content{padding:22px 15px 30px!important}
}
@media(max-width:760px){
    .intro{align-items:flex-start!important;margin-bottom:19px!important}
    .intro h1{font-size:23px!important}
}
@media(max-width:650px){
    .admin-topbar{padding:0 14px!important}
    .content{padding:20px 14px 28px!important}
}

/* Blooket game cards – visual layout inspired by the Recording module */
.game-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.game-card{overflow:hidden;min-width:0;border:1px solid #e3ecf9;border-radius:19px;background:#fff;box-shadow:0 5px 18px rgba(35,70,120,.045);transition:transform .2s ease,box-shadow .2s ease}
.game-card:hover{transform:translateY(-3px);box-shadow:0 12px 25px rgba(35,70,120,.09)}
.game-card[hidden]{display:none!important}
.game-card-cover{position:relative;display:flex;align-items:center;justify-content:center;height:180px;overflow:hidden;background:linear-gradient(135deg,#d8eaff 0%,#acd9ff 58%,#dff5ff 100%)}
.game-card-cover:before,.game-card-cover:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.25)}
.game-card-cover:before{width:190px;height:190px;left:-65px;top:-105px}
.game-card-cover:after{width:135px;height:135px;right:-38px;bottom:-75px}
.game-label{position:absolute;top:15px;left:15px;z-index:1;padding:8px 12px;border-radius:30px;background:rgba(255,255,255,.88);color:#2878f5;font-size:9px;font-weight:800;letter-spacing:.5px}
.game-cover-icon{position:relative;z-index:1;display:grid;place-items:center;width:70px;height:70px;border-radius:50%;background:rgba(255,255,255,.85);font-size:31px;box-shadow:0 7px 18px rgba(36,105,190,.1)}
.game-card-body{padding:19px 19px 16px}
.game-card-body h3{min-height:40px;margin:0 0 13px;color:#163664;font-size:14px;line-height:1.45;font-weight:800}
.game-meta{display:flex;align-items:center;gap:8px;margin:8px 0;color:#7185a4;font-size:10px;line-height:1.4}
.meta-icon{width:15px;color:#5684c5;text-align:center}
.game-card-footer{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:17px;padding-top:13px;border-top:1px solid #eaf0f9}
.play-game-link{color:#2878f5;font-size:10px;font-weight:800}
.play-game-link:hover{text-decoration:underline}
.no-game-link{color:#91a0b5;font-size:9px}
.game-actions{display:flex;align-items:center;gap:6px}
.game-actions form{margin:0}
.game-empty{grid-column:1/-1}
@media(max-width:1100px){.game-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:650px){.game-grid{grid-template-columns:1fr}.game-card-cover{height:155px}.panel-head{flex-wrap:wrap}}



/* Slightly lighter Blooket page title */
.intro h1{
    font-weight:700!important;
}


/* Refreshed, playful Blooket game cards */
.library-count{display:inline-flex;align-items:center;gap:7px;padding:9px 13px;border:1px solid #e5edfb;border-radius:30px;background:#f7faff;color:#42648f;font-size:10px;font-weight:800;white-space:nowrap}
.game-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:19px}
.game-card{position:relative;overflow:hidden;border:1px solid #e4ecf8;border-radius:20px;background:#fff;box-shadow:0 7px 22px rgba(38,77,133,.065);transition:transform .22s ease,box-shadow .22s ease,border-color .22s ease}
.game-card:hover{transform:translateY(-5px);border-color:#c8dcfb;box-shadow:0 16px 32px rgba(38,95,170,.13)}
.game-card-cover{height:176px;position:relative;display:flex;align-items:center;justify-content:center;overflow:hidden;background:linear-gradient(135deg,#5c9cff 0%,#7b8cf7 48%,#a17bf4 100%)}
.game-card:nth-child(6n+2) .game-card-cover{background:linear-gradient(135deg,#27b9c9,#4c9fea 55%,#7c9cf7)}
.game-card:nth-child(6n+3) .game-card-cover{background:linear-gradient(135deg,#ffb45f,#ff8d91 55%,#ee83bd)}
.game-card:nth-child(6n+4) .game-card-cover{background:linear-gradient(135deg,#35c9a4,#65c9d7 55%,#78a7f7)}
.game-card:nth-child(6n+5) .game-card-cover{background:linear-gradient(135deg,#8c7cf4,#ba83e8 55%,#ef91bd)}
.game-card:nth-child(6n) .game-card-cover{background:linear-gradient(135deg,#f3bd55,#f18e70 55%,#ed7eaa)}
.game-card-cover:before{content:"";position:absolute;width:230px;height:230px;left:-100px;top:-145px;border-radius:50%;background:rgba(255,255,255,.17)}
.game-card-cover:after{content:"";position:absolute;width:170px;height:170px;right:-70px;bottom:-112px;border-radius:50%;background:rgba(255,255,255,.16)}
.game-label{position:absolute;top:15px;left:15px;z-index:3;display:flex;align-items:center;gap:7px;padding:8px 12px;border:1px solid rgba(255,255,255,.55);border-radius:30px;background:rgba(255,255,255,.92);color:#3675d9;font-size:9px;font-weight:900;letter-spacing:.65px}
.live-dot{width:6px;height:6px;border-radius:50%;background:#43c994;box-shadow:0 0 0 3px #43c99422}
.game-cover-icon{position:relative;z-index:2;display:grid;place-items:center;width:82px;height:82px;border:1px solid rgba(255,255,255,.7);border-radius:27px;background:rgba(255,255,255,.92);box-shadow:0 12px 28px rgba(37,60,120,.18);transform:rotate(-5deg)}
.game-cover-icon span{font-size:39px;filter:drop-shadow(0 4px 3px rgba(30,50,100,.12));transform:rotate(5deg)}
.cover-spark{position:absolute;z-index:2;color:#fff;font-size:27px;text-shadow:0 3px 8px #315ba655}
.spark-one{left:23%;top:42px}.spark-two{right:22%;bottom:35px;font-size:35px}
.cover-orbit{position:absolute;border:1px solid rgba(255,255,255,.28);border-radius:50%;transform:rotate(-25deg)}
.orbit-one{width:210px;height:75px}.orbit-two{width:260px;height:105px;transform:rotate(35deg)}
.cover-caption{position:absolute;bottom:13px;z-index:2;color:rgba(255,255,255,.9);font-size:8px;font-weight:900;letter-spacing:2px}
.game-card-body{padding:18px 19px 16px}
.game-card-body h3{min-height:42px;margin:0 0 13px;color:#173d78;font-size:14px;line-height:1.5;font-weight:800}
.game-meta{display:flex;align-items:center;gap:9px;margin:9px 0;color:#7185a4;font-size:10px;line-height:1.4}
.meta-icon{display:grid;place-items:center;width:23px;height:23px;border-radius:7px;background:#f0f5ff;color:#4d83d3;font-size:12px}
.game-card-footer{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:16px;padding-top:13px;border-top:1px solid #edf2fa}
.play-game-link{display:inline-flex;align-items:center;gap:7px;padding:9px 12px;border-radius:9px;background:#edf5ff;color:#2878f5;font-size:10px;font-weight:900;transition:background .2s ease}
.play-game-link:hover{background:#dcecff;text-decoration:none}
.game-actions{display:flex;align-items:center;gap:6px}
.game-actions form{margin:0}
.game-actions .action-link{min-height:31px;padding:0 9px}
@media(max-width:1100px){.game-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:650px){.game-grid{grid-template-columns:1fr}.game-card-cover{height:155px}.panel-head{flex-wrap:wrap}.library-count{margin-top:4px}}

</style>
</head>
<body>
<aside class="admin-sidebar" id="sidebar">
  <a class="admin-brand" href="dashboard.php"><img src="assets/images/jazro-logo.png" alt="JAZRO Robotic Academy"><span>ADMIN PORTAL</span></a>
  <p class="nav-caption">MAIN MENU</p>
  <?php include __DIR__ . '/learning_activities_menu.php'; ?>
  <div class="sidebar-bottom"><a href="index.php" class="logout-link"><span class="nav-icon">↪</span>Log Out</a><small>JAZRO ROBOTIC ACADEMY · 2026</small></div>
</aside>
<main class="main">
<header class="admin-topbar">
    <div class="topbar-left">
        <div class="topbar-page">Blooket Management<span>Manage the Blooket game library for students to play anytime</span></div>
    </div>
    <div class="topbar-right">
        <button class="icon-button" type="button" aria-label="Notifications" title="Notifications">♧<span class="notification-dot"></span></button>
        <div class="admin-profile">
            <div class="admin-avatar">A</div>
            <div><div class="admin-name">Admin</div><div class="admin-role">Administrator</div></div>
        </div>
    </div>
</header>
<section class="content">
  <div class="intro"><div><div class="eyebrow">ACADEMIC MANAGEMENT</div><h1>Blooket Management</h1><p>Manage Blooket games in one place so students can choose and play activities anytime.</p></div></div>
  <?php if ($message): ?><div class="notice <?= $messageType ?>"><?= h($message) ?></div><?php endif; ?>
  <div class="stats" style="grid-template-columns:minmax(220px,320px)">
    <article class="stat-card"><div class="stat-top"><span>AVAILABLE BLOOKET GAMES</span><span class="stat-icon">🎮</span></div><strong class="stat-number"><?= $totalGames ?></strong><div class="stat-note">Games available in the library</div></article>
  </div>
  <section class="panel" id="game-form">
    <div class="panel-head"><div><span class="kicker">BLOOKET LIBRARY</span><h2><?= $editItem ? 'Edit Blooket Game' : '＋ Add Blooket Game' ?></h2><p>Save the game title, category, level and link for the game library.</p></div></div>
    <form method="post"><input type="hidden" name="action" value="save_blooket"><input type="hidden" name="blooket_id" value="<?= (int)($editItem['blooket_id'] ?? 0) ?>">
      <div class="form-grid">
        <div class="field"><label for="blooket_name">BLOOKET GAME NAME *</label><input class="control" id="blooket_name" name="blooket_name" required maxlength="200" placeholder="e.g. Introduction to Robotics" value="<?= h($editItem['blooket_name'] ?? '') ?>"></div>
        <div class="field"><label for="category">CATEGORY</label><input class="control" id="category" name="category" maxlength="100" placeholder="e.g. Robotics, Coding, AI" value="<?= h($editItem['category'] ?? '') ?>"></div>
        <div class="field"><label for="level">LEVEL</label><input class="control" id="level" name="level" maxlength="50" placeholder="e.g. JTC Level 1" value="<?= h($editItem['level'] ?? '') ?>"></div>
        <div class="field"><label for="blooket_url">BLOOKET URL</label><input class="control" id="blooket_url" name="blooket_url" type="url" placeholder="https://..." value="<?= h($editItem['blooket_url'] ?? '') ?>"><span class="hint">Paste the share or play link for the activity.</span></div>
      </div><div class="actions"><?php if ($editItem): ?><a class="secondary" href="blooket.php">Cancel Edit</a><?php endif; ?><button class="primary" type="submit"><?= $editItem ? 'Save Changes' : 'Add Blooket Game' ?></button></div>
    </form>
  </section>
  <section class="panel">
    <div class="panel-head"><div><span class="kicker">GAME LIBRARY</span><h2>Available Blooket Games</h2><p>Choose a game and start learning through fun activities.</p></div><span class="library-count">🎮 <?= $totalGames ?> Games</span></div>
    <div class="toolbar"><input class="search" id="gameSearch" type="search" placeholder="Search game, category or level..."></div>
    <div class="game-grid" id="gameRows">
      <?php if (!$blookets): ?><div class="empty game-empty">No Blooket games added yet. Use the form above to add one.</div><?php endif; ?>
      <?php foreach ($blookets as $game): ?>
        <article class="game-card" data-search="<?= h(strtolower(($game['blooket_name'] ?? '') . ' ' . ($game['category'] ?? '') . ' ' . ($game['level'] ?? ''))) ?>">
          <div class="game-card-cover">
            <span class="game-label"><span class="live-dot"></span> BLOOKET GAME</span>
            <span class="cover-spark spark-one">✦</span>
            <span class="cover-spark spark-two">✧</span>
            <span class="cover-orbit orbit-one"></span>
            <span class="cover-orbit orbit-two"></span>
            <span class="game-cover-icon"><span>🎮</span></span>
            <span class="cover-caption">LEARN • PLAY • EXPLORE</span>
          </div>
          <div class="game-card-body">
            <h3><?= h($game['blooket_name']) ?></h3>
            <div class="game-meta"><span class="meta-icon">▦</span><span><?= h($game['category'] ?: 'Category not set') ?></span></div>
            <div class="game-meta"><span class="meta-icon">♙</span><span><?= h($game['level'] ?: 'Level not set') ?></span></div>
            <div class="game-card-footer">
              <?php if ($game['blooket_url']): ?>
                <a class="play-game-link" href="<?= h($game['blooket_url']) ?>" target="_blank" rel="noopener noreferrer">▶ Play Game ↗</a>
              <?php else: ?>
                <span class="no-game-link">No game link added</span>
              <?php endif; ?>
              <div class="game-actions">
                <a class="action-link" href="blooket.php?edit=<?= (int)$game['blooket_id'] ?>#game-form">Edit</a>
                <form method="post" onsubmit="return confirm('Delete this Blooket game?')"><input type="hidden" name="action" value="delete_blooket"><input type="hidden" name="blooket_id" value="<?= (int)$game['blooket_id'] ?>"><button class="action-link danger" type="submit">Delete</button></form>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <div class="empty" id="noSearchResults" style="display:none">No games match your search.</div>
  </section>

</section>
</main>
<script>
const gameSearch = document.getElementById('gameSearch');
const gameCards = Array.from(document.querySelectorAll('#gameRows .game-card'));
const noSearchResults = document.getElementById('noSearchResults');
if (gameSearch) {
    gameSearch.addEventListener('input', () => {
        const query = gameSearch.value.toLowerCase().trim();
        let visibleCount = 0;
        gameCards.forEach(card => {
            const matches = (card.dataset.search || '').includes(query);
            card.hidden = !matches;
            if (matches) visibleCount++;
        });
        if (noSearchResults) noSearchResults.style.display = visibleCount === 0 && gameCards.length > 0 ? 'block' : 'none';
    });
}
</script>
</body>
</html>
