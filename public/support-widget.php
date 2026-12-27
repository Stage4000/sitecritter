<?php
declare(strict_types=1);
use App\SupportDesk\Settings;
$app=require dirname(__DIR__).'/bootstrap/app.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
try {
    $key=$_GET['site']??'';
    if (!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$key)) {throw new RuntimeException();}
    $s=$app->db()->pdo()->prepare('SELECT s.name,s.origin,COALESCE(b.color,\'#17654b\') AS color,COALESCE(cfg.recovery_days,0) AS recovery_days FROM support_sites s
        JOIN support_workspaces w ON w.id=s.workspace_id
        LEFT JOIN support_site_settings b ON b.site_id=s.id LEFT JOIN support_workspace_settings cfg ON cfg.workspace_id=w.id
        WHERE s.public_key=? AND s.enabled=1 AND w.enabled=1');
    $s->execute([$key]);$site=$s->fetch(PDO::FETCH_ASSOC);
    if (!is_array($site) || !is_string($site['name'] ?? null)) {throw new RuntimeException();}
    $name=$site['name'];
    $savedOrigin=$site['origin']??null;
    $widgetParentOrigin=Settings::origin($savedOrigin);
    // Match the already-canonical origin used for the widget's server-side access checks.
    if ($widgetParentOrigin!==$savedOrigin) {throw new RuntimeException();}
    $savedRecoveryDays=$site['recovery_days']??0;
    $recoveryDays=(is_string($savedRecoveryDays)||is_int($savedRecoveryDays))
        ? filter_var($savedRecoveryDays,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>30]]) : false;
    $recoveryDays=$recoveryDays===false?0:$recoveryDays;
    $color=Settings::color($site['color']??null);$ink=Settings::ink($color);$nonce=bin2hex(random_bytes(16));
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'nonce-".$nonce."'; connect-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors ".$widgetParentOrigin);
} catch (Throwable) {
    http_response_code(404);header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    echo 'Support is currently unavailable.';exit;
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($name,ENT_QUOTES,'UTF-8')?> support</title><link rel="stylesheet" href="/support/support.css?v=visitor-reflow-focus-contrast-4"><style nonce="<?=$nonce?>">body.site-support-visitor{--visitor-solid:<?=$color?>;--visitor-on-solid:<?=$ink?>}.site-support-visitor>header{background:<?=$color?>;color:<?=$ink?>}</style></head>
<body class="site-support-visitor" data-parent-origin="<?=htmlspecialchars($widgetParentOrigin,ENT_QUOTES,'UTF-8')?>" data-recovery-days="<?=$recoveryDays?>"><a class="support-skip" href="#support-main">Skip to support</a><header><h1><?=htmlspecialchars($name,ENT_QUOTES,'UTF-8')?> support</h1><button id="close-embed" type="button" hidden>Close support</button></header>
<p id="status" role="status" aria-live="polite">Send a message. Your conversation is also saved as a support ticket.</p>
<p id="connection-status" class="support-hint support-connection-status" role="status" aria-live="polite" aria-atomic="true"></p>
<noscript><p class="support-widget-note">Turn on JavaScript to send a message or reopen a saved conversation.</p></noscript>
<main id="support-main" class="support-widget-main" tabindex="-1"><section><h2 id="conversation-topic" hidden></h2><p id="visitor-ticket-state" class="support-hint" aria-live="polite" aria-atomic="true" hidden></p><div id="messages" role="log" aria-live="polite" aria-relevant="additions"></div>
<form id="message-form" aria-label="Message support"><label id="subject-label">Topic <input id="subject" maxlength="160" required></label>
<label>Message <textarea id="body" maxlength="12000" aria-describedby="support-message-note" required></textarea></label>
<p id="support-message-note" class="support-widget-note">Describe what you need help with. Don’t include passwords or send payment details.</p>
<button type="submit">Send message</button></form>
<p class="support-widget-note">This browser can retain access for up to 24 hours. If it cannot keep access, leave this page open. No attachments in this version.</p>
<?php if($recoveryDays>0): ?>
<details id="recovery-details"><summary>Save or use a recovery code</summary>
<p>A saved recovery code can reopen this ticket after the browser key expires. Keep it private, separately from this browser. A typed email cannot restore history.</p>
<button id="prepare-kit" type="button">Prepare a recovery code before the first message</button>
<div id="kit-panel" hidden><label for="recovery-kit">Private recovery code</label><textarea id="recovery-kit" readonly></textarea>
<button id="save-kit" type="button">Download recovery code</button><button id="saved-kit" type="button">I saved the recovery code</button></div>
<section id="enrollment-section" class="support-enrollment" hidden aria-labelledby="enrollment-heading">
<h2 id="enrollment-heading">Protect this conversation</h2>
<p>Add a recovery code while this browser can still open your ticket. The code keeps the same conversation; it does not extend its access or recovery deadline.</p>
<p id="enrollment-status" role="status" aria-live="polite">Check the available recovery options for this ticket.</p>
<button id="enrollment-options" type="button">Check recovery options</button>
<button id="enrollment-prepare" type="button" hidden>Prepare recovery code for this conversation</button>
<div id="enrollment-code-panel" hidden>
<p><strong>Prepared only.</strong> This code is not confirmed active. Download it before activating it, and keep it private and separate from this browser.</p>
<label for="enrollment-code">Recovery code for this conversation</label><textarea id="enrollment-code" readonly autocomplete="off"></textarea>
<button id="enrollment-download" type="button">Download prepared recovery code</button>
<label id="enrollment-replace-label" class="support-enrollment-confirm" hidden><input id="enrollment-replace-confirm" type="checkbox"><span>I understand that activating this replacement stops the previous recovery code from working.</span></label>
<button id="enrollment-activate" type="button" disabled>I saved this code — activate it</button>
<button id="enrollment-cancel-prepared" type="button">Discard prepared code</button>
</div>
<form id="enrollment-retry-form" hidden>
<p>Activation has not been confirmed in this browser. It may already be saved. Paste the downloaded code to retry the exact same operation; a retry does not create a new code.</p>
<label for="enrollment-retry-code">Saved code for unconfirmed activation</label><textarea id="enrollment-retry-code" maxlength="2048" required autocomplete="off"></textarea>
<button type="submit">Retry same activation</button>
</form>
<button id="enrollment-discard" type="button" hidden>Discard unconfirmed activation</button>
</section>
<form id="recover-form"><label for="old-kit">Your saved recovery code</label><textarea id="old-kit" required maxlength="2048" autocomplete="off"></textarea>
<button>Recover this conversation</button></form><button id="discard-recovery" type="button">Discard pending recovery retry</button>
<p>Recovery replaces the old browser key and recovery code. Save the replacement code before leaving. If interrupted, re-enter your old code to retry the same recovery; the old code is not stored here.</p>
</details>
<?php endif ?>
<button id="new" type="button">Start a different conversation</button></section></main>
<script src="/support/widget.js?v=visitor-cookie-access-1" type="module"></script></body></html>
