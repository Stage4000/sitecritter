<?php
declare(strict_types=1);
if (!isset($model,$csrf,$nonce) || !is_array($model)) {
    http_response_code(404);
    exit;
}
$escape = static fn(mixed $value): string => htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$available = $model['available'] === true;
$detail = $available ? $model['detail'] : null;
$pending = $model['pending'];
$values = $model['values'];
$field = static function(string $action,string $key,mixed $fallback='') use($values): string {
    return ($values['action'] ?? '') === $action && array_key_exists($key,$values)
        ? (string)$values[$key] : (string)$fallback;
};
$locked = static fn(string $action): bool => $pending !== null && $pending['action'] !== $action;
$review = static fn(string $action): bool => $available
    && ($model['forms'][$action]['blocked'] || $model['forms'][$action]['uncertain']);
$protocol = static function(string $action) use($model,$csrf,$escape): void {
    $binding = $model['forms'][$action];
    foreach (['_csrf'=>$csrf,'account'=>$model['user_id'],'workspace'=>$binding['workspace'],
        'version'=>$binding['version'],'action'=>$action,'form_token'=>$binding['token'],
        'review_version'=>$model['detail']['workspace']['version']] as $key=>$value) {
        echo '<input type="hidden" name="'.$escape($key).'" value="'.$escape($value).'">';
    }
};
$reviewPanel = static function(string $action) use($review,$escape): void {
    $show = $review($action);
    ?>
    <div class="config-review" data-review-panel <?=$show?'':'hidden'?>>
        <h3>Review saved settings</h3>
        <p>Compare the current saved values with your edits. If the previous save was unconfirmed,
            it may already be saved. Keeping reviewed edits abandons the previous retry and does not save your edits.</p>
        <label class="config-check">
            <input type="checkbox" name="reviewed" value="1">
            I reviewed the saved values and want to keep these edits
        </label>
        <button type="submit" name="intent" value="review" formnovalidate>Keep reviewed edits</button>
    </div>
    <?php
};
$workspace = $available ? $detail['workspace'] : [];
$members = [];
$memberRows = $available ? array_merge($detail['candidates'],$detail['members']) : [];
foreach ($memberRows as $row) {
    $members[(int)$row['id']] = $row;
}
$memberId = (int)($model['selection']['member'] ?? array_key_first($members) ?? 0);
if ($pending !== null && $pending['action'] === 'member') {
    $memberId = (int)$pending['target'];
}
if (($values['action'] ?? '') === 'member') {
    $memberId = (int)($values['member'] ?? 0);
}
$member = $members[$memberId] ?? null;
$sites = [];
foreach ($available ? $detail['sites'] : [] as $row) {
    $sites[(int)$row['id']] = $row;
}
$siteId = (int)($model['selection']['site'] ?? array_key_first($sites) ?? 0);
if ($pending !== null && in_array($pending['action'],['site','revoke-visitors'],true)) {
    $siteId = (int)$pending['target'];
}
if (in_array($values['action'] ?? '',['site','revoke-visitors'],true)) {
    $siteId = (int)($values['site'] ?? 0);
}
$site = $sites[$siteId] ?? null;
$siteUnknown = $siteId !== 0 && $site === null;
$preview = $site !== null && (bool)$workspace['enabled'] && (bool)$site['enabled'];
$previewHref = $site === null ? '' : '/support-widget.php?site='.rawurlencode((string)$site['public_key']);
$embed = $site === null ? '' : '<a data-sitecritter-support="'.$site['public_key'].'" href="'.$origin.$previewHref
    .'">Contact support</a>'."\n".'<script async src="'.$origin.'/support/embed.js" data-site="'.$site['public_key'].'"></script>';
$boot = json_encode(['model'=>$model,'csrf'=>$available?$csrf:'','public_origin'=>$available?$origin:''],
    JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Assigned Support configuration · SiteCritter</title>
    <link rel="stylesheet" href="/support/configuration/configuration.css?v=assigned-center-1">
</head>
<body class="config-page">
    <a class="config-skip" href="#configuration-main">Skip to configuration</a>
    <header class="config-header">
        <a href="/support/">Support inbox</a>
        <h1>Assigned Support configuration</h1>
        <a href="/login" id="configuration-signin" <?=$available?'hidden':''?>>Sign in to SiteCritter</a>
    </header>
    <main id="configuration-main" tabindex="-1">
        <p id="configuration-status" role="status" aria-live="polite"
            data-error="<?=$model['error']?'true':'false'?>"><?=$escape($model['notice'])?></p>
        <a id="configuration-reload" href="/support/configuration/" <?=$available?'hidden':''?>>Reload assigned configuration</a>
        <div id="configuration-body" <?=$available?'':'hidden'?>>
        <?php if ($available): ?>
            <section class="config-overview" aria-labelledby="configuration-title">
                <div>
                    <p class="config-eyebrow">Your assigned workspace</p>
                    <h2 id="configuration-title"><?=$escape($workspace['name'])?></h2>
                    <p id="configuration-state"><?=$workspace['enabled']?'Workspace enabled':'Workspace disabled'?></p>
                </div>
                <div>
                    <button id="refresh-saved" type="button" hidden>Refresh saved settings</button>
                    <a href="/support/configuration/" class="config-native-refresh">Reload saved settings</a>
                </div>
                <p>Manage this workspace’s team and widget sites. Disabled workspaces remain available here for repair.
                    Opening this page does not enable a workspace or site.</p>
                <noscript><p>Save one section at a time. A successful save reloads the page; unsent edits in other sections are not submitted.</p></noscript>
            </section>
            <aside id="configuration-pending" class="config-warning" <?=$pending===null?'hidden':''?>>
                <h2>A previous change is unconfirmed</h2>
                <p>It may already be saved. Retry its original inputs, or compare the saved values and explicitly keep reviewed edits.
                    Other changes wait until this is resolved. Passwords and input values are not kept in retry storage.</p>
                <a id="pending-section" href="#config-<?=$escape($pending['action'] ?? 'workspace')?>">Open the affected section</a>
            </aside>

            <section id="config-workspace" class="config-section" aria-labelledby="workspace-heading">
                <h2 id="workspace-heading">Workspace and recovery</h2>
                <dl class="config-saved" data-saved="workspace">
                    <dt>Saved name</dt><dd data-saved-field="name"><?=$escape($workspace['name'])?></dd>
                    <dt>Saved availability</dt><dd data-saved-field="enabled"><?=$workspace['enabled']?'Enabled':'Disabled'?></dd>
                    <dt>Saved recovery lifetime</dt><dd data-saved-field="recovery_days"><?=(int)$workspace['recovery_days']?> days</dd>
                </dl>
                <form method="post" action="/support/configuration/" data-configuration-form="workspace">
                    <?php $protocol('workspace'); ?>
                    <fieldset <?=$locked('workspace')?'disabled':''?>>
                        <legend>Edit workspace settings</legend>
                        <label for="config-name">Workspace name</label>
                        <input id="config-name" name="name" maxlength="160" required
                            value="<?=$escape($field('workspace','name',$workspace['name']))?>">
                        <label class="config-check">
                            <input type="checkbox" name="enabled" value="1"
                                <?=$field('workspace','enabled',$workspace['enabled']?'1':'')==='1'?'checked':''?>>
                            Enable this workspace
                        </label>
                        <label for="config-recovery-days">Recovery-code lifetime from ticket creation, in days</label>
                        <input id="config-recovery-days" name="recovery_days" type="number" min="0" max="30" required
                            value="<?=$escape($field('workspace','recovery_days',$workspace['recovery_days']))?>">
                        <p class="config-hint">Zero disables recovery and revokes existing recovery codes.
                            New codes expire within this many days of the ticket's creation. Replacements keep their existing expiry.
                            Browser conversation keys still expire within 24 hours.</p>
                        <label class="config-check">
                            <input type="checkbox" name="confirmed" value="1" required>
                            I reviewed workspace availability and the effect on recovery codes
                        </label>
                        <label for="workspace-password">Current password for workspace change</label>
                        <input id="workspace-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
                        <p class="config-hint">Passwords are not stored with retry records. Re-enter your current password for each change.</p>
                        <button type="submit" name="intent" value="save" data-save
                            <?=$model['forms']['workspace']['blocked']?'disabled':''?>><?=$model['forms']['workspace']['uncertain']?'Retry original workspace change':'Save workspace'?></button>
                        <button type="button" data-discard="workspace" hidden>Discard workspace edits</button>
                        <?php $reviewPanel('workspace'); ?>
                    </fieldset>
                </form>
            </section>

            <section id="config-member" class="config-section" aria-labelledby="team-heading">
                <h2 id="team-heading">Team access</h2>
                <p>Only accounts in this organization are available. Changing membership signs out that member’s remembered Support devices.
                    At least one active manager must remain.</p>
                <ul id="configuration-members" class="config-list" tabindex="0" aria-label="Current Support team">
                    <?php foreach ($detail['members'] as $row): ?>
                        <li><?=$escape($row['name'])?> · <?=$escape($row['email'])?> · <?=$escape($row['role'])?>
                            · <?=(int)$row['active']?'Active membership':'Inactive membership'?></li>
                    <?php endforeach ?>
                </ul>
                <form method="get" action="/support/configuration/" data-selection-form="member">
                    <fieldset <?=$locked('member')||$review('member')?'disabled':''?>>
                        <legend>Choose the account to configure</legend>
                        <label for="configuration-member">Team member</label>
                        <select id="configuration-member" name="member" required>
                            <option value="">Choose a team member</option>
                            <?php foreach ($members as $id=>$row): ?>
                                <option value="<?=$id?>" <?=$id===$memberId?'selected':''?>><?=$escape($row['name'])?> · <?=$escape($row['email'])?></option>
                            <?php endforeach ?>
                        </select>
                        <button type="submit">Load member</button>
                    </fieldset>
                </form>
                <dl class="config-saved" data-saved="member">
                    <dt>Saved member</dt><dd data-saved-field="name"><?=$escape($member['name'] ?? 'Choose a member')?></dd>
                    <dt>Saved role</dt><dd data-saved-field="role"><?=$escape($member['role'] ?? 'Not on the Support team')?></dd>
                    <dt>Saved membership</dt><dd data-saved-field="active"><?=!empty($member['active'])?'Active':'Inactive'?></dd>
                </dl>
                <form method="post" action="/support/configuration/" data-configuration-form="member">
                    <?php $protocol('member'); ?>
                    <input type="hidden" name="member" value="<?=$memberId?>">
                    <fieldset <?=$locked('member')||$member===null?'disabled':''?>>
                        <legend>Edit selected member</legend>
                        <label for="configuration-role">Support role</label>
                        <select id="configuration-role" name="role">
                            <?php foreach (['agent'=>'Agent','manager'=>'Manager'] as $value=>$label): ?>
                                <option value="<?=$value?>" <?=$field('member','role',$member['role'] ?? 'agent')===$value?'selected':''?>><?=$label?></option>
                            <?php endforeach ?>
                        </select>
                        <label class="config-check">
                            <input type="checkbox" name="active" value="1"
                                <?=$field('member','active',!empty($member['active'])?'1':'')==='1'?'checked':''?>>
                            Active Support membership
                        </label>
                        <label for="member-password">Current password for team change</label>
                        <input id="member-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
                        <button type="submit" name="intent" value="save" data-save
                            <?=$model['forms']['member']['blocked']?'disabled':''?>><?=$model['forms']['member']['uncertain']?'Retry original team change':'Save member'?></button>
                        <button type="button" data-discard="member" hidden>Discard team edits</button>
                        <?php $reviewPanel('member'); ?>
                    </fieldset>
                </form>
            </section>

            <section id="config-site" class="config-section" aria-labelledby="sites-heading">
                <h2 id="sites-heading">Widget sites and branding</h2>
                <ul id="configuration-sites" class="config-list" tabindex="0" aria-label="Current widget sites">
                    <?php foreach ($detail['sites'] as $row): ?>
                        <li><?=$escape($row['name'])?> · <?=$escape($row['origin'])?>
                            · <?=(int)$row['enabled']?'Site enabled':'Site disabled'?></li>
                    <?php endforeach ?>
                </ul>
                <form method="get" action="/support/configuration/" data-selection-form="site">
                    <fieldset <?=$locked('site')||$review('site')||$review('revoke-visitors')?'disabled':''?>>
                        <legend>Choose the widget site to configure</legend>
                        <label for="configuration-site">Widget site</label>
                        <select id="configuration-site" name="site">
                            <option value="0" <?=$siteId===0?'selected':''?>>Create a widget site</option>
                            <?php foreach ($sites as $id=>$row): ?>
                                <option value="<?=$id?>" <?=$id===$siteId?'selected':''?>><?=$escape($row['name'])?></option>
                            <?php endforeach ?>
                        </select>
                        <button type="submit">Load widget site</button>
                    </fieldset>
                </form>
                <dl class="config-saved" data-saved="site">
                    <dt>Saved site</dt><dd data-saved-field="name"><?=$escape($site['name'] ?? 'New widget site')?></dd>
                    <dt>Saved origin</dt><dd data-saved-field="origin"><?=$escape($site['origin'] ?? 'Not yet saved')?></dd>
                    <dt>Saved color</dt><dd data-saved-field="color"><?=$escape($site['color'] ?? '#17654b')?></dd>
                    <dt>Saved availability</dt><dd data-saved-field="enabled"><?=!empty($site['enabled'])?'Enabled':'Disabled'?></dd>
                </dl>
                <form method="post" action="/support/configuration/" data-configuration-form="site">
                    <?php $protocol('site'); ?>
                    <input type="hidden" name="site" value="<?=$siteId?>">
                    <fieldset <?=$locked('site')||$siteUnknown?'disabled':''?>>
                        <legend>Edit widget site</legend>
                        <label for="config-site-name">Site display name</label>
                        <input id="config-site-name" name="site_name" maxlength="160" required
                            value="<?=$escape($field('site','site_name',$site['name'] ?? ''))?>">
                        <label for="config-origin">Allowed website origin</label>
                        <input id="config-origin" name="origin" type="url" maxlength="255" required placeholder="https://www.example.com"
                            value="<?=$escape($field('site','origin',$site['origin'] ?? ''))?>">
                        <p class="config-hint">Use one exact HTTPS origin with no wildcard or page path.
                            Changing an existing origin signs its visitors out and revokes its recovery codes.</p>
                        <label for="config-color">Brand color</label>
                        <input id="config-color" name="color" type="color" required
                            value="<?=$escape($field('site','color',$site['color'] ?? '#17654b'))?>">
                        <label class="config-check">
                            <input type="checkbox" name="site_enabled" value="1"
                                <?=$field('site','site_enabled',!empty($site['enabled'])?'1':'')==='1'?'checked':''?>>
                            Enable this widget site
                        </label>
                        <label class="config-check">
                            <input type="checkbox" name="confirmed" value="1" required>
                            I reviewed this origin and widget activation change
                        </label>
                        <label for="site-password">Current password for widget change</label>
                        <input id="site-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
                        <button type="submit" name="intent" value="save" data-save
                            <?=$model['forms']['site']['blocked']?'disabled':''?>><?=$model['forms']['site']['uncertain']?'Retry original widget change':'Save widget site'?></button>
                        <button type="button" data-discard="site" hidden>Discard widget edits</button>
                        <?php $reviewPanel('site'); ?>
                    </fieldset>
                </form>
                <div id="configuration-embed" <?=$site===null?'hidden':''?>>
                    <label for="configuration-embed-code">Embed code for selected site</label>
                    <textarea id="configuration-embed-code" readonly rows="4"><?=$escape($embed)?></textarea>
                    <button id="copy-embed" type="button" hidden>Copy embed code</button>
                    <a id="configuration-preview" href="<?=$escape($previewHref)?>" target="_blank" rel="noopener noreferrer"
                        <?=$preview?'':'hidden'?>>Preview widget in a new tab</a>
                    <p id="configuration-preview-note" class="config-hint"><?=$preview?'The preview uses the public widget for the selected origin.':'Enable both this workspace and selected site before previewing.'?></p>
                </div>
            </section>

            <section id="config-revoke-visitors" class="config-section config-danger" aria-labelledby="revoke-heading">
                <h2 id="revoke-heading">Revoke selected site’s visitor access</h2>
                <p>Signs existing visitors out of the selected widget site and revokes its saved recovery codes.
                    Staff ticket history is retained. This does not disable the site or stop new conversations.</p>
                <form method="post" action="/support/configuration/" data-configuration-form="revoke-visitors">
                    <?php $protocol('revoke-visitors'); ?>
                    <input type="hidden" name="site" value="<?=$siteId?>">
                    <fieldset <?=$locked('revoke-visitors')||$site===null?'disabled':''?>>
                        <legend id="revoke-site-title"><?=$escape($site['name'] ?? 'Choose an existing widget site above')?></legend>
                        <label class="config-check">
                            <input type="checkbox" name="confirmed" value="1" required>
                            Revoke existing visitor access and recovery codes for this site
                        </label>
                        <label for="revoke-password">Current password for visitor revocation</label>
                        <input id="revoke-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
                        <button type="submit" name="intent" value="save" data-save
                            <?=$model['forms']['revoke-visitors']['blocked']?'disabled':''?>><?=$model['forms']['revoke-visitors']['uncertain']?'Retry original revocation':'Revoke visitor access'?></button>
                        <?php $reviewPanel('revoke-visitors'); ?>
                    </fieldset>
                </form>
            </section>
        <?php endif ?>
        </div>
    </main>
    <script id="configuration-bootstrap" type="application/json" nonce="<?=$escape($nonce)?>"><?=$boot?></script>
    <script type="module" src="/support/configuration/configuration.js?v=local-discard-1"></script>
</body>
</html>
