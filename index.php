<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$stats = db_query_one($conn,
    "SELECT
        (SELECT COUNT(*) FROM products p JOIN stores s ON s.store_id=p.store_id WHERE p.is_active=1 AND s.is_active=1) AS products,
        (SELECT COUNT(*) FROM stores WHERE is_active=1) AS stores,
        (SELECT COUNT(*) FROM user_accounts WHERE role='customer' AND is_active=1) AS community,
        (SELECT COUNT(*) FROM rentals WHERE rental_status='returned') AS rentals"
);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <script src="<?= url('/assets/js/theme.js') ?>?v=1"></script>
  <meta name="description" content="Costplay Wonderland connects cosplayers with creator-made costumes, props, rentals, and independent stores.">
  <title>Costplay Wonderland — A marketplace for cosplay</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= filemtime(__DIR__ . '/assets/css/main.css') ?: 1 ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    :root{--ink:#24212b;--muted:#6d6876;--paper:#faf9fd;--line:#e7e3ed;--violet:#7969a2}
    *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:'DM Sans',sans-serif}
    a{color:inherit}.welcome-shell{max-width:1240px;margin:auto;padding:0 34px}
    .welcome-nav{height:88px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--line)}
    .welcome-brand{display:flex;align-items:center;gap:12px;text-decoration:none;font-family:Manrope,sans-serif;font-size:1rem;font-weight:800;letter-spacing:-.04em}
    .brand-mark{width:38px;height:38px;display:grid;place-items:center;border-radius:12px;background:var(--ink);color:white;font-size:.9rem}
    .welcome-actions{display:flex;align-items:center;gap:10px}.welcome-button{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:42px;padding:0 17px;border:1px solid var(--line);border-radius:999px;text-decoration:none;font-size:.86rem;font-weight:700;transition:.2s ease}
    .welcome-button:hover{transform:translateY(-2px);border-color:var(--ink)}.welcome-button-dark{background:var(--ink);border-color:var(--ink);color:white}.welcome-button-dark:hover{background:#393530}
    .welcome-hero{position:relative;overflow:hidden;display:grid;grid-template-columns:1.1fr .9fr;align-items:center;min-height:535px;padding:74px 0 64px;gap:45px}
    .welcome-hero:after{content:"";position:absolute;z-index:-1;right:-115px;top:8px;width:460px;height:460px;border:1px solid #ded8eb;border-radius:50%;box-shadow:0 0 0 55px rgba(139,122,177,.045),0 0 0 110px rgba(139,122,177,.03);animation:orbit 18s linear infinite}
    .welcome-copy{animation:rise .65s both}.welcome-kicker{display:inline-flex;align-items:center;gap:9px;color:var(--violet);font-size:.73rem;font-weight:800;letter-spacing:.15em;text-transform:uppercase}
    .welcome-kicker:before{content:"";width:24px;height:1px;background:var(--violet)}.welcome-title{max-width:700px;margin:20px 0 18px;font:800 clamp(3.1rem,6.3vw,5.8rem)/.99 Manrope,sans-serif;letter-spacing:-.075em}
    .welcome-title em{font-style:normal;color:var(--violet)}.welcome-description{max-width:540px;margin:0;color:var(--muted);font-size:1.08rem;line-height:1.8}
    .welcome-hero-actions{display:flex;flex-wrap:wrap;gap:11px;margin-top:30px}.welcome-hero-actions .welcome-button{min-height:50px;padding:0 21px}
    .welcome-art{position:relative;min-height:345px;display:grid;place-items:center;animation:rise .8s .1s both}.art-disc{position:absolute;width:min(340px,80vw);aspect-ratio:1;border-radius:50%;background:linear-gradient(145deg,#e9e4f2,#f8f6fc 65%,#efebf6);border:1px solid #e0daeb}
    .art-center{position:relative;display:grid;place-items:center;width:190px;height:245px;border:1px solid rgba(255,255,255,.7);border-radius:100px 100px 70px 70px;background:linear-gradient(160deg,#fff,#e8e3f1);box-shadow:0 22px 50px rgba(47,39,63,.12);transform:rotate(-7deg)}
    .art-center i{font-size:5.2rem;color:#34303d}.art-orbit{position:absolute;display:grid;place-items:center;width:58px;height:58px;border:1px solid #ded8eb;border-radius:50%;background:#fff;color:var(--violet);box-shadow:0 8px 25px rgba(47,39,63,.08);animation:float 4s ease-in-out infinite}
    .art-orbit.one{top:38px;left:8%}.art-orbit.two{right:4%;top:100px;animation-delay:.6s}.art-orbit.three{bottom:30px;left:17%;animation-delay:1.1s}
    .welcome-stats{display:grid;grid-template-columns:repeat(4,1fr);border-block:1px solid var(--line);padding:25px 0;margin:0 0 82px}
    .welcome-stat{padding:4px 25px;border-right:1px solid var(--line)}.welcome-stat:first-child{padding-left:0}.welcome-stat:last-child{border:0}
    .welcome-stat strong{display:block;font:800 1.9rem/1.1 Manrope,sans-serif;letter-spacing:-.06em}.welcome-stat span{display:block;margin-top:7px;color:var(--muted);font-size:.78rem}
    .offer-section{padding-bottom:86px}.offer-heading{max-width:600px;margin:0 auto 35px;text-align:center}.offer-heading small{color:var(--brown);font-size:.72rem;font-weight:800;letter-spacing:.15em;text-transform:uppercase}.offer-heading h2{margin:12px 0;font:800 clamp(2rem,4vw,3.2rem)/1.1 Manrope,sans-serif;letter-spacing:-.06em}.offer-heading p{margin:0;color:var(--muted);line-height:1.75}
    .offer-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:15px}.offer-card{min-height:220px;padding:25px;background:#fff;border:1px solid var(--line);border-radius:19px;transition:transform .25s,border-color .25s,box-shadow .25s;animation:rise .6s both}.offer-card:nth-child(2){animation-delay:.08s}.offer-card:nth-child(3){animation-delay:.16s}.offer-card:hover{transform:translateY(-5px);border-color:#c9bfdd;box-shadow:0 18px 40px rgba(47,39,63,.08)}
    .offer-icon{display:grid;place-items:center;width:43px;height:43px;border-radius:13px;background:#f3eee8;color:var(--brown);font-size:1rem}.offer-card h3{margin:20px 0 8px;font:700 1.05rem Manrope,sans-serif}.offer-card p{margin:0;color:var(--muted);font-size:.88rem;line-height:1.7}
    .welcome-foot{display:flex;justify-content:space-between;align-items:center;gap:20px;padding:20px 0 28px;border-top:1px solid var(--line);color:var(--muted);font-size:.78rem}.welcome-foot a{text-decoration:none;font-weight:700;color:var(--ink)}
    @keyframes rise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}@keyframes float{50%{transform:translateY(-8px)}}@keyframes orbit{to{transform:rotate(360deg)}}
    @media(max-width:800px){.welcome-hero{grid-template-columns:1fr;gap:5px;padding:65px 0 35px}.welcome-art{min-height:280px}.art-disc{width:260px}.art-center{width:145px;height:190px}.art-center i{font-size:4rem}.welcome-stats{margin-bottom:62px}.offer-grid{grid-template-columns:1fr 1fr}}
    @media(max-width:560px){.welcome-shell{padding:0 20px}.welcome-nav{height:72px}.welcome-brand{font-size:.9rem}.welcome-actions{gap:6px}.welcome-actions .welcome-button{min-height:37px;padding:0 11px;font-size:.75rem}.welcome-title{font-size:clamp(2.8rem,14vw,4rem)}.welcome-description{font-size:.98rem}.welcome-stats{grid-template-columns:1fr 1fr;row-gap:20px;padding:20px 0}.welcome-stat{padding:0 12px}.welcome-stat:nth-child(2){border:0}.welcome-stat:nth-child(3){padding-left:0}.welcome-stat strong{font-size:1.6rem}.offer-grid{grid-template-columns:1fr}.offer-card{min-height:0}.welcome-foot{align-items:flex-start;flex-direction:column}}
    @media(prefers-reduced-motion:reduce){*,*:before,*:after{animation-duration:.01ms!important;animation-iteration-count:1!important;scroll-behavior:auto!important;transition:none!important}}
  </style>
</head>
<body>
  <main class="welcome-shell">
    <header class="welcome-nav">
      <a class="welcome-brand" href="<?= url('/index.php') ?>"><span class="brand-mark"><i class="fas fa-masks-theater"></i></span>Costplay Wonderland</a>
      <nav class="welcome-actions" aria-label="Account">
        <button type="button" class="welcome-button welcome-theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false"><i class="fas fa-moon" aria-hidden="true"></i></button>
        <a class="welcome-button" href="<?= url('/login.php') ?>">Log in</a>
        <a class="welcome-button welcome-button-dark" href="<?= url('/register.php') ?>">Sign in <i class="fas fa-arrow-right"></i></a>
      </nav>
    </header>

    <section class="welcome-hero">
      <div class="welcome-copy">
        <span class="welcome-kicker">The cosplay marketplace</span>
        <h1 class="welcome-title">Bring your<br><em>character</em> to life.</h1>
        <p class="welcome-description">A home for cosplayers, costume makers, and collectors. Discover unique looks, rent for your next event, and connect with the creators who make it all possible.</p>
        <div class="welcome-hero-actions">
          <a class="welcome-button welcome-button-dark" href="<?= url('/home.php') ?>">Visit the website <i class="fas fa-arrow-right"></i></a>
          <a class="welcome-button" href="#what-we-offer">See what you can do</a>
        </div>
      </div>
      <div class="welcome-art" aria-hidden="true">
        <div class="art-disc"></div><div class="art-center"><i class="fas fa-masks-theater"></i></div>
        <span class="art-orbit one"><i class="fas fa-scissors"></i></span><span class="art-orbit two"><i class="fas fa-star"></i></span><span class="art-orbit three"><i class="fas fa-wand-magic-sparkles"></i></span>
      </div>
    </section>

    <section class="welcome-stats" aria-label="Marketplace statistics">
      <div class="welcome-stat"><strong><?= number_format((int)($stats['products'] ?? 0)) ?>+</strong><span>Costumes and creations</span></div>
      <div class="welcome-stat"><strong><?= number_format((int)($stats['stores'] ?? 0)) ?></strong><span>Active creator stores</span></div>
      <div class="welcome-stat"><strong><?= number_format((int)($stats['community'] ?? 0)) ?>+</strong><span>Cosplayers in the community</span></div>
      <div class="welcome-stat"><strong><?= number_format((int)($stats['rentals'] ?? 0)) ?></strong><span>Completed costume rentals</span></div>
    </section>

    <section class="offer-section" id="what-we-offer">
      <div class="offer-heading"><small>Made for every kind of cosplayer</small><h2>Everything for your next transformation.</h2><p>Shop for a look, borrow one for the weekend, or share your own creations with the community.</p></div>
      <div class="offer-grid">
        <article class="offer-card"><span class="offer-icon"><i class="fas fa-bag-shopping"></i></span><h3>Shop unique creations</h3><p>Browse costumes, props, wigs, and accessories from independent cosplay creators.</p></article>
        <article class="offer-card"><span class="offer-icon"><i class="fas fa-calendar-check"></i></span><h3>Rent for an event</h3><p>Find an outfit for your convention, choose your rental dates, and follow your booking and return.</p></article>
        <article class="offer-card"><span class="offer-icon"><i class="fas fa-store"></i></span><h3>Discover creator stores</h3><p>Meet the makers behind the work. Store applications are reviewed before a shop can open.</p></article>
        <article class="offer-card"><span class="offer-icon"><i class="fas fa-comments"></i></span><h3>Chat and get support</h3><p>Keep conversations with sellers and customer support close to your orders.</p></article>
        <article class="offer-card"><span class="offer-icon"><i class="fas fa-credit-card"></i></span><h3>Flexible checkout</h3><p>Choose from available payment methods when placing an order, including cash on delivery where offered.</p></article>
        <article class="offer-card"><span class="offer-icon"><i class="fas fa-box-open"></i></span><h3>Keep track in one place</h3><p>Manage purchases, rentals, notifications, and account details from your personal dashboard.</p></article>
      </div>
    </section>
    <footer class="welcome-foot"><span>Costplay Wonderland · A marketplace built around the cosplay community.</span><a href="<?= url('/home.php') ?>">Enter the marketplace <i class="fas fa-arrow-right"></i></a></footer>
  </main>
</body>
</html>
