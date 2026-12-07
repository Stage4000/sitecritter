<?php
declare(strict_types=1);
header('Cache-Control: no-store, private');
if (getenv('SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED') !== '1') {
    http_response_code(404);
    echo 'Support setup is unavailable.';
    exit;
}
header('Content-Security-Policy: default-src \'self\'; script-src \'self\'; style-src \'self\'; object-src \'none\'; base-uri \'none\'; frame-ancestors \'none\'');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Support setup · SiteCritter</title><link rel="stylesheet" href="../support.css"></head>
<body><a class="support-skip" href="#support-main">Skip to support setup</a><header><a href="../">Support inbox</a><h1>Support setup</h1><a href="/login">Sign in to SiteCritter</a></header>
<p id="status" role="status" aria-live="polite">Loading your managed workspaces…</p>
<main id="support-main" class="support-widget-main" tabindex="-1">
<section id="setup" hidden><h2>Your workspaces</h2><form id="choose"><label for="workspace">Managed support workspace</label><select id="workspace"><option value="">Choose workspace</option></select><button>Open settings</button></form>
<form id="create"><h3>Create a disabled workspace</h3><p>Uses your signed-in account’s organization. Staff administrator accounts create in-house workspaces. You become its first manager. No existing client inbox is granted to you.</p><label for="create-name">New workspace name</label><input id="create-name" maxlength="160" required><button>Create workspace</button></form>
<label for="password">Confirm current password for each change</label><input id="password" type="password" autocomplete="current-password" maxlength="1024" required><p>Your password clears before submission and is not stored by this page.</p>
<button id="clear-retry" type="button">Clear uncertain retry record</button>
</section>
<section id="detail" hidden><h2 id="workspace-title">Workspace settings</h2><button id="reload" type="button">Reload current settings</button>
<form id="workspace-edit"><label for="name">Workspace name</label><input id="name" maxlength="160" required><label><input id="enabled" type="checkbox"> Enable this workspace</label>
<label for="recovery-days">Recovery-code lifetime from ticket creation, in days</label><input id="recovery-days" type="number" min="0" max="30" required><p>Zero disables recovery and revokes existing recovery codes. New codes expire within this many days of the ticket's creation, up to 30 days. Replacements keep their existing expiry. Browser conversation keys still expire within 24 hours. Set a reviewed privacy policy before enabling recovery for real visitors.</p><button>Save workspace</button></form>
<form id="member-edit"><h3>Team access</h3><ul id="members"></ul><label for="member">Team member</label><select id="member" required><option value="">Choose member</option></select><label for="role">Support role</label><select id="role"><option value="agent">Agent</option><option value="manager">Manager</option></select><label><input id="member-active" type="checkbox"> Active support membership</label><p>Only accounts in this organization are available. A membership change signs out that member’s remembered support devices. Keep at least one active manager.</p><button>Save member</button></form>
<form id="site-edit"><h3>Widget sites and branding</h3><label for="site">Widget site</label><select id="site"><option value="0">Create site</option></select><label for="site-name">Site display name</label><input id="site-name" maxlength="160" required>
<label for="origin">Allowed website origin</label><input id="origin" type="url" placeholder="https://www.example.com" required maxlength="255"><p>One exact HTTPS origin. No wildcard or page path. Changing it signs existing visitors out and revokes their recovery codes.</p>
<label for="color">Brand color</label><input id="color" type="color" value="#17654b"><label><input id="site-enabled" type="checkbox"> Enable this widget site</label><button>Save widget site</button></form>
<label for="launcher-mode">Support launcher on your website</label><select id="launcher-mode" aria-describedby="launcher-mode-help" disabled><option value="floating">Floating button</option><option value="links-only">Only the support links you place</option></select>
<p id="launcher-mode-help">This changes the code below, not your saved widget settings. Replace the code on your site to apply it.</p>
<label for="embed">Custom-site embed code</label><textarea id="embed" readonly></textarea><p id="preview-note"></p><a id="preview" target="_blank" rel="noopener noreferrer" hidden>Preview widget in a new tab</a>
<button id="revoke-visitors" type="button">Revoke visitor access for this site</button>
</section></main><script type="module" src="settings.js"></script></body></html>
