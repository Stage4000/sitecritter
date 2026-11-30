<?php
declare(strict_types=1);
$app=require dirname(__DIR__).'/bootstrap/app.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
try {
    $key=$_GET['site']??'';
    if (!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$key)) {throw new RuntimeException();}
    $s=$app->db()->pdo()->prepare('SELECT s.name,s.origin FROM support_sites s
        JOIN support_workspaces w ON w.id=s.workspace_id
        WHERE s.public_key=? AND s.enabled=1 AND w.enabled=1');
    $s->execute([$key]);$site=$s->fetch(PDO::FETCH_ASSOC);
    if (!$site||!preg_match('#^https://[a-z0-9.-]+(?::[0-9]+)?$#D',$site['origin'])) {throw new RuntimeException();}
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors ".$site['origin']);
} catch (Throwable) {
    http_response_code(404);header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    echo 'Support is currently unavailable.';exit;
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($site['name'],ENT_QUOTES,'UTF-8')?> support</title><link rel="stylesheet" href="/support/support.css"></head>
<body><a class="support-skip" href="#support-main">Skip to support</a><header><h1><?=htmlspecialchars($site['name'],ENT_QUOTES,'UTF-8')?> support</h1></header>
<p id="status" role="status" aria-live="polite">Send a message. Your conversation is also saved as a support ticket.</p>
<main id="support-main" class="support-widget-main" tabindex="-1"><section><div id="messages" role="log" aria-live="polite" aria-relevant="additions"></div>
<form id="message-form"><label id="subject-label">Topic <input id="subject" maxlength="160" required></label>
<label>Message <textarea id="body" maxlength="12000" required></textarea></label><button>Send message</button></form>
<p>Your browser keeps a private conversation key for 24 hours. Do not share it. No attachments in this version.</p>
<button id="new" type="button">Start a different conversation</button></section></main>
<script src="/support/widget.js" type="module"></script></body></html>
