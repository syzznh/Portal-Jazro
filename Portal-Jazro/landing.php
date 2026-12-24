<?php
// JAZRO Robotic Academy Portal — public landing page.
// Login destinations will be renamed to admin_login.php and parent_login.php.
$adminLoginUrl = 'admin_login.php';
$parentLoginUrl = 'parent_login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>JAZRO Robotic Academy | Learning Portal</title>
<meta name="description" content="JAZRO Robotic Academy learning portal for parents and administrators.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{--navy:#082653;--blue:#1769ed;--sky:#55c7f5;--ink:#12345d;--muted:#657d9e;--line:#e3edfb;--white:#fff;--green:#159b69}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;font-family:Inter,Arial,sans-serif;color:var(--ink);background:#f5f9ff}
a{text-decoration:none;color:inherit}
button{font:inherit}
.site-header{position:absolute;top:0;left:0;width:100%;z-index:20;padding:22px 5.5%}
.navbar{max-width:1400px;margin:auto;display:flex;align-items:center;justify-content:space-between;gap:24px}
.brand{display:flex;align-items:center;gap:11px;color:#fff}
.brand img{width:58px;height:58px;object-fit:contain;filter:drop-shadow(0 5px 12px rgba(0,0,0,.12))}
.brand-name{font-size:15px;font-weight:900;letter-spacing:2px}
.brand-sub{font-size:9px;letter-spacing:1.6px;color:#c4ddff;margin-top:4px;font-weight:700}
.nav-links{display:flex;align-items:center;gap:30px;color:#e7f2ff;font-size:12px;font-weight:600}
.nav-links a{opacity:.86;transition:.2s}
.nav-links a:hover{opacity:1;color:#fff}
.nav-cta{padding:11px 18px;border:1px solid rgba(255,255,255,.38);border-radius:25px;background:rgba(255,255,255,.12);color:#fff;font-size:11px;font-weight:800;backdrop-filter:blur(8px)}
.hero{position:relative;overflow:hidden;min-height:710px;padding:150px 5.5% 85px;background:radial-gradient(circle at 78% 42%,rgba(70,190,255,.5),transparent 29%),radial-gradient(circle at 10% 95%,rgba(33,119,255,.5),transparent 35%),linear-gradient(116deg,#071e48 0%,#0b3978 48%,#087db9 100%);color:#fff}
.hero:before,.hero:after{content:"";position:absolute;border:1px solid rgba(255,255,255,.12);border-radius:50%;pointer-events:none}
.hero:before{width:520px;height:520px;right:-110px;top:30px}
.hero:after{width:360px;height:360px;right:22%;bottom:-250px}
.hero-inner{position:relative;z-index:2;max-width:1400px;margin:auto;display:grid;grid-template-columns:1.02fr .98fr;align-items:center;gap:40px}
.hero-copy{max-width:610px}
.eyebrow{display:inline-flex;align-items:center;gap:8px;padding:8px 13px;border:1px solid rgba(160,216,255,.38);border-radius:30px;background:rgba(89,177,255,.13);color:#c5e8ff;font-size:9px;font-weight:800;letter-spacing:1.5px}
.eyebrow-dot{width:6px;height:6px;background:#69e0ff;border-radius:50%;box-shadow:0 0 12px #69e0ff}
.hero h1{margin:24px 0 18px;font-size:clamp(44px,5.2vw,72px);line-height:1.03;letter-spacing:-3px;font-weight:900;color:#fff}
.hero h1 span{background:linear-gradient(90deg,#70e1ff,#8daaff 55%,#c5b7ff);-webkit-background-clip:text;background-clip:text;color:transparent}
.hero-copy p{max-width:520px;margin:0;color:#d2e5ff;font-size:15px;line-height:1.9}
.hero-actions{display:flex;align-items:center;gap:13px;margin-top:29px;flex-wrap:wrap}
.btn-primary,.btn-outline{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:14px 20px;border-radius:30px;font-size:11px;font-weight:800;transition:transform .2s,box-shadow .2s}
.btn-primary{background:linear-gradient(100deg,#53d9ff,#3286ff);color:#052b5c;box-shadow:0 9px 28px rgba(49,167,255,.28)}
.btn-outline{border:1px solid rgba(255,255,255,.35);background:rgba(255,255,255,.08);color:#fff}
.btn-primary:hover,.btn-outline:hover{transform:translateY(-2px)}
.hero-note{display:flex;align-items:center;gap:12px;margin-top:38px;color:#c4dafa;font-size:10px}
.note-icon{width:30px;height:30px;border-radius:10px;display:grid;place-items:center;background:rgba(255,255,255,.12);color:#8deaff;font-size:15px}
.visual-wrap{position:relative;min-height:420px;display:grid;place-items:center}
.glow{position:absolute;width:370px;height:300px;border-radius:50%;background:#44caff;filter:blur(85px);opacity:.25}
.robot-scene{position:relative;width:min(100%,530px);height:420px}
.orbit{position:absolute;border:1px solid rgba(193,231,255,.35);border-radius:50%;transform:rotate(-18deg)}
.orbit.one{width:430px;height:180px;left:45px;top:125px}
.orbit.two{width:360px;height:130px;left:78px;top:150px;transform:rotate(25deg)}
.robot{position:absolute;left:50%;top:44%;transform:translate(-50%,-50%);width:210px;height:230px;filter:drop-shadow(0 25px 25px rgba(0,0,0,.25))}
.robot-head{position:absolute;top:10px;left:24px;width:162px;height:130px;border-radius:48% 48% 43% 43%;background:linear-gradient(145deg,#fff,#b8e8ff 65%,#75bce9);border:5px solid #e9f8ff;box-shadow:inset -12px -10px 20px rgba(31,113,181,.2),0 0 35px rgba(115,222,255,.4)}
.robot-face{position:absolute;inset:23px 19px 22px;border-radius:42%;background:linear-gradient(145deg,#123e77,#071d43);display:flex;align-items:center;justify-content:center;gap:26px;box-shadow:inset 0 0 15px #06152e}
.eye{width:15px;height:28px;border-radius:10px;background:#51d9ff;box-shadow:0 0 15px #46d8ff}
.robot-ear{position:absolute;top:55px;width:17px;height:38px;border-radius:8px;background:linear-gradient(#e8fbff,#7bc5ed);border:3px solid #d8f5ff}
.robot-ear.left{left:12px}.robot-ear.right{right:12px}
.robot-body{position:absolute;top:132px;left:47px;width:116px;height:83px;border-radius:35px 35px 27px 27px;background:linear-gradient(145deg,#f8fdff,#9ed9f8);border:4px solid #e8f8ff;box-shadow:inset -8px -8px 12px rgba(20,102,164,.16)}
.robot-core{position:absolute;left:42px;top:20px;width:25px;height:25px;border-radius:50%;background:#48cfff;box-shadow:0 0 18px #42d7ff}
.robot-arm{position:absolute;top:148px;width:22px;height:65px;border-radius:20px;background:linear-gradient(90deg,#d9f4ff,#77bde9)}
.robot-arm.left{left:25px;transform:rotate(18deg)}.robot-arm.right{right:25px;transform:rotate(-18deg)}
.float-card{position:absolute;display:flex;align-items:center;gap:10px;padding:12px 15px;border:1px solid rgba(255,255,255,.35);border-radius:14px;background:rgba(11,49,99,.52);backdrop-filter:blur(12px);box-shadow:0 12px 35px rgba(0,0,0,.12)}
.float-card strong{display:block;font-size:10px;color:#fff}.float-card small{display:block;margin-top:4px;font-size:8px;color:#c4e0ff}
.float-icon{width:29px;height:29px;border-radius:9px;display:grid;place-items:center;background:rgba(102,217,255,.2);color:#83e7ff}
.float-card.top{right:0;top:68px}.float-card.bottom{left:0;bottom:48px}
.hero-wave{position:absolute;left:0;right:0;bottom:-1px;height:65px;background:#f5f9ff;clip-path:polygon(0 72%,12% 60%,26% 76%,42% 44%,58% 62%,75% 32%,89% 55%,100% 28%,100% 100%,0 100%)}
.trust-strip{position:relative;z-index:3;max-width:1400px;margin:-5px auto 0;padding:25px 5.5% 34px;display:flex;align-items:center;justify-content:center;gap:45px;flex-wrap:wrap;color:#7186a4;font-size:10px}
.trust-item{display:flex;align-items:center;gap:9px}.trust-item b{color:#1d4d83;font-size:12px}
.portal-section{padding:58px 5.5% 86px;background:#f5f9ff}
.section-inner{max-width:1120px;margin:auto}
.section-heading{text-align:center;margin-bottom:30px}
.section-heading .eyebrow-light{font-size:9px;font-weight:900;letter-spacing:1.7px;color:#2878f5}
.section-heading h2{margin:11px 0 9px;color:#12345d;font-size:34px;letter-spacing:-1.2px}
.section-heading p{margin:0;color:#7186a4;font-size:12px;line-height:1.7}
.portal-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px}
.portal-card{position:relative;overflow:hidden;padding:30px;border:1px solid #e1ebfa;border-radius:23px;background:#fff;box-shadow:0 14px 38px rgba(28,76,135,.07);transition:transform .2s,box-shadow .2s}
.portal-card:hover{transform:translateY(-4px);box-shadow:0 18px 42px rgba(28,76,135,.12)}
.portal-card:after{content:"";position:absolute;width:170px;height:170px;right:-75px;top:-80px;border-radius:50%;background:var(--soft)}
.portal-top{position:relative;z-index:1;display:flex;align-items:center;justify-content:space-between}
.portal-icon{width:58px;height:58px;display:grid;place-items:center;border-radius:18px;background:var(--soft);color:var(--accent);font-size:26px}
.portal-tag{padding:7px 10px;border-radius:20px;background:var(--soft);color:var(--accent);font-size:8px;font-weight:900;letter-spacing:1px}
.portal-card h3{position:relative;z-index:1;margin:22px 0 9px;font-size:22px;color:#153b6c}
.portal-card p{position:relative;z-index:1;max-width:410px;margin:0;color:#7186a4;font-size:12px;line-height:1.85}
.portal-link{position:relative;z-index:1;display:inline-flex;align-items:center;gap:9px;margin-top:24px;padding:13px 19px;border-radius:11px;background:var(--accent);color:#fff;font-size:11px;font-weight:800;box-shadow:0 8px 18px color-mix(in srgb,var(--accent) 25%,transparent)}
.portal-card.admin{--accent:#2878f5;--soft:#eaf2ff}
.portal-card.parent{--accent:#159b69;--soft:#e4f8ef}
.portal-card.admin .portal-link:hover{background:#145ed0}.portal-card.parent .portal-link:hover{background:#10865c}
.portal-card:focus-within{outline:3px solid rgba(40,120,245,.18);outline-offset:3px}
.about-strip{padding:0 5.5% 70px;background:#f5f9ff}
.about-inner{max-width:1120px;margin:auto;padding:32px 34px;border:1px solid #deebfb;border-radius:20px;background:linear-gradient(110deg,#eaf3ff,#e9f9ff);display:flex;align-items:center;justify-content:space-between;gap:24px;box-shadow:0 12px 30px rgba(28,76,135,.05)}
.about-inner h3{margin:0 0 7px;color:#153b6c;font-size:17px}.about-inner p{margin:0;color:#647f9f;font-size:11px;line-height:1.7}
.about-mark{width:54px;height:54px;flex-shrink:0;border-radius:16px;background:#fff;display:grid;place-items:center;color:#2878f5;font-size:24px}
footer{padding:22px 5.5%;background:#082653;color:#b9d0ee}
.footer-inner{max-width:1400px;margin:auto;display:flex;align-items:center;justify-content:space-between;gap:15px;font-size:9px}
.footer-brand{font-weight:900;letter-spacing:1.5px;color:#fff}
@media(max-width:900px){.hero{padding-top:125px}.hero-inner{grid-template-columns:1fr;gap:10px}.hero-copy{max-width:700px}.visual-wrap{min-height:350px}.robot-scene{height:350px}.hero h1{font-size:56px}.trust-strip{gap:22px}}
@media(max-width:600px){.site-header{padding:14px 5%}.brand img{width:43px;height:43px}.brand-name{font-size:12px}.brand-sub{font-size:7px}.nav-links{gap:12px;font-size:10px}.nav-links a:not(.nav-cta){display:none}.nav-cta{padding:10px 13px}.hero{padding:115px 6% 75px;min-height:auto}.hero h1{font-size:43px;letter-spacing:-1.8px}.hero-copy p{font-size:12px}.visual-wrap{min-height:300px}.robot-scene{transform:scale(.78);transform-origin:center center;width:530px;max-width:125vw;margin-left:-12vw}.float-card.top{right:-8px}.float-card.bottom{left:-5px}.trust-strip{padding:15px 6% 25px;gap:15px;justify-content:flex-start}.trust-item{font-size:9px}.portal-section{padding:38px 6% 55px}.section-heading h2{font-size:26px}.portal-grid{grid-template-columns:1fr}.portal-card{padding:22px}.about-strip{padding:0 6% 50px}.about-inner{padding:22px}.footer-inner{flex-direction:column;align-items:flex-start}}
</style>
</head>
<body>
<header class="site-header">
  <nav class="navbar">
    <a href="#" class="brand" aria-label="JAZRO home">
      <img src="assets/images/jazro-logo.png" alt="JAZRO logo">
      <span><span class="brand-name">JAZRO</span><span class="brand-sub">ROBOTIC ACADEMY</span></span>
    </a>
    <div class="nav-links">
      <a href="#">Home</a><a href="#about">About</a><a href="#portals">Portals</a><a href="#contact">Contact</a>
      <a class="nav-cta" href="#portals">Choose Your Portal&nbsp; →</a>
    </div>
  </nav>
</header>

<section class="hero">
  <div class="hero-inner">
    <div class="hero-copy">
      <div class="eyebrow"><span class="eyebrow-dot"></span> JAZRO ROBOTIC ACADEMY</div>
      <h1>Welcome to the <span>JAZRO</span> Learning Portal.</h1>
      <p>A connected space for JAZRO families and academy administrators. Parents can follow their children’s learning journey, while administrators manage classes, students and learning activities.</p>
      <div class="hero-actions">
        <a class="btn-primary" href="#portals">Choose Your Portal&nbsp; →</a>
        <a class="btn-outline" href="https://www.jazro.com.my/" target="_blank" rel="noopener">Visit JAZRO Website&nbsp; ↗</a>
      </div>
      <div class="hero-note"><span class="note-icon">✦</span> Learn today. Create tomorrow. Make an impact.</div>
    </div>
    <div class="visual-wrap" aria-label="Illustration of a friendly educational robot">
      <div class="glow"></div>
      <div class="robot-scene">
        <div class="orbit one"></div><div class="orbit two"></div>
        <div class="robot">
          <div class="robot-ear left"></div><div class="robot-ear right"></div>
          <div class="robot-head"><div class="robot-face"><span class="eye"></span><span class="eye"></span></div></div>
          <div class="robot-arm left"></div><div class="robot-arm right"></div>
          <div class="robot-body"><div class="robot-core"></div></div>
        </div>
        <div class="float-card top"><span class="float-icon">✧</span><span><strong>Creative Thinking</strong><small>Imagine · Design · Build</small></span></div>
        <div class="float-card bottom"><span class="float-icon">⌘</span><span><strong>Future Skills</strong><small>Robotics &amp; Coding</small></span></div>
      </div>
    </div>
  </div>
  <div class="hero-wave"></div>
</section>

<div class="trust-strip">
  <div class="trust-item"><span>✦</span><span><b>Learn</b><br>Explore new ideas</span></div>
  <div class="trust-item"><span>⌘</span><span><b>Create</b><br>Build with technology</span></div>
  <div class="trust-item"><span>◎</span><span><b>Innovate</b><br>Shape the future</span></div>
</div>

<section class="portal-section" id="portals">
  <div class="section-inner">
    <div class="section-heading">
      <div class="eyebrow-light">WELCOME TO YOUR JAZRO PORTAL</div>
      <h2>Choose Your Portal</h2>
      <p>Select the access that matches your role to continue to JAZRO.</p>
    </div>
    <div class="portal-grid">
      <article class="portal-card admin">
        <div class="portal-top"><div class="portal-icon">♙</div><span class="portal-tag">FOR JAZRO STAFF</span></div>
        <h3>Admin Portal</h3>
        <p>Manage student records, classes, attendance, learning materials, assessments and academy activities through one central portal.</p>
        <a class="portal-link" href="<?= htmlspecialchars($adminLoginUrl, ENT_QUOTES, 'UTF-8') ?>">Login as Admin&nbsp; →</a>
      </article>
      <article class="portal-card parent">
        <div class="portal-top"><div class="portal-icon">♧</div><span class="portal-tag">FOR PARENTS</span></div>
        <h3>Parent Portal</h3>
        <p>Stay updated on your child’s classes, learning materials, assessment results, certificates, report cards and progress.</p>
        <a class="portal-link" href="<?= htmlspecialchars($parentLoginUrl, ENT_QUOTES, 'UTF-8') ?>">Login as Parent&nbsp; →</a>
      </article>
    </div>
  </div>
</section>

<section class="about-strip" id="about">
  <div class="about-inner">
    <div><h3>Empowering Young Innovators.</h3><p>JAZRO inspires young learners to explore robotics, coding and technology while building creativity, confidence and problem-solving skills.</p></div>
    <div class="about-mark">✦</div>
  </div>
</section>

<footer id="contact">
  <div class="footer-inner">
    <div><span class="footer-brand">JAZRO ROBOTIC ACADEMY</span><br><span>Empowering Young Innovators</span></div>
    <div>© <?= date('Y') ?> JAZRO Robotic Academy. All rights reserved.</div>
  </div>
</footer>
</body>
</html>
