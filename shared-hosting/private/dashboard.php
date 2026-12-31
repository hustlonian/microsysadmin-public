<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard · MicroSysAdmin</title>
<link rel="stylesheet" href="/shared.css">
</head>
<body>
<nav aria-label="Account">
<strong>MicroSysAdmin</strong>
<a href="/dashboard">Dashboard</a>
<a href="#activity">Activity</a>
<form action="/logout" method="post"><?= SysAdmin\Csrf::field() ?><button>Sign out</button></form>
</nav>
<main>
<small>SHARED HOSTING</small>
<h1>Dashboard</h1>
<div class="grid">
<section>
<h2>Application health</h2>
<p>Database connected · PHP <?= PHP_MAJOR_VERSION ?>.<?= PHP_MINOR_VERSION ?></p>
<p>Last successful check<br><strong><?= $status['checked'] ? e($status['checked']) . ' UTC' : 'No checks recorded' ?></strong></p>
<?php if ($status['requested']): ?>
<p role="status">Queued for the next cron run.</p>
<?php else: ?>
<form action="/check" method="post"><?= SysAdmin\Csrf::field() ?><button>Queue health check</button></form>
<?php endif ?>
</section>
<section>
<h2>Hosting account</h2>
<p>microsysadmin.com</p>
<p>Manage files, domains, databases and backups with your separate cPanel login.</p>
<a class="button" href="https://microsysadmin.com:2083/" target="_blank" rel="noopener noreferrer">Open cPanel ↗</a>
</section>
</div>
<section id="activity">
<h2>Recent activity</h2>
<?php foreach ($events as $event): ?>
<div class="event"><span><?= e($event['action']) ?></span><time><?= e($event['occurred']) ?> UTC</time></div>
<?php endforeach ?>
</section>
<p>Server administration, shell access and automated provisioning are unavailable in this edition.</p>
</main>
</body>
</html>
