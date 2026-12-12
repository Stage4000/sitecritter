const bootElement = document.getElementById('configuration-bootstrap');
const boot = JSON.parse(bootElement.textContent);
bootElement.textContent = '';
const $ = id => document.getElementById(id);
const actions = ['workspace', 'member', 'site', 'revoke-visitors'];
const storageKey = 'sc-assigned-support-retry';
const protocolNames = new Set([
    '_csrf', 'account', 'workspace', 'version', 'action', 'form_token',
    'review_version', 'password', 'confirmed', 'reviewed', 'intent'
]);
let model = boot.model;
let csrf = boot.csrf;
let publicOrigin = boot.public_origin;
boot.model = null;
boot.csrf = '';
boot.public_origin = '';
let epoch = 0;
let busy = false;
let leaving = false;
let frozen = null;
const dirty = new Set();
const needsReview = new Set();
const form = action => document.querySelector('[data-configuration-form="' + action + '"]');
const say = (message, error = false) => {
    $('configuration-status').textContent = message;
    $('configuration-status').dataset.error = String(error);
};
const input = (action, name) => form(action).elements.namedItem(name);
const number = value => Number.isSafeInteger(Number(value)) ? Number(value) : 0;
const selectedMember = () => number(input('member', 'member').value);
const selectedSite = () => number(input('site', 'site').value);
const workspaceId = () => number(model.detail?.workspace.id);
const memberRows = () => {
    const rows = new Map();
    for (const row of [...model.detail.candidates, ...model.detail.members]) rows.set(number(row.id), row);
    return rows;
};
const siteRows = () => new Map(model.detail.sites.map(row => [number(row.id), row]));
const fieldsSnapshot = action => JSON.stringify([...new FormData(form(action))]
    .filter(([name]) => !protocolNames.has(name)));
const pendingMetadata = action => ({
    user: model.user_id,
    workspace: workspaceId(),
    action,
    version: number(input(action, 'version').value),
    token: input(action, 'form_token').value,
    target: ['site','revoke-visitors'].includes(action) ? selectedSite() : action === 'member' ? selectedMember() : 0
});
function writeRetry(record) {
    sessionStorage.setItem(storageKey, JSON.stringify(record));
}
function forgetRetry() {
    try { sessionStorage.removeItem(storageKey); } catch {}
}
function readRetry() {
    try {
        const value = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
        if (!value) return null;
        if (!actions.includes(value.action) || !/^[a-f0-9]{32}$/.test(value.token)
            || !Number.isSafeInteger(value.user) || !Number.isSafeInteger(value.workspace)
            || !Number.isSafeInteger(value.version) || value.version < 1) {
            forgetRetry();
            return null;
        }
        if (value.user !== model.user_id || value.workspace !== workspaceId()) {
            forgetRetry();
            return null;
        }
        return value;
    } catch {
        return null;
    }
}
function privateClear(message, error = true) {
    epoch++;
    dirty.clear();
    needsReview.clear();
    frozen = null;
    csrf = '';
    for (const element of document.querySelectorAll('input,textarea,select')) {
        element.value = '';
        element.removeAttribute('value');
        if ('defaultValue' in element) element.defaultValue = '';
        if (element.tagName === 'SELECT') element.replaceChildren();
        if (element.type === 'checkbox') { element.checked = false; element.defaultChecked = false; element.removeAttribute('checked'); }
    }
    for (const id of ['configuration-title', 'configuration-state', 'configuration-members',
        'configuration-sites', 'configuration-embed-code', 'revoke-site-title']) {
        $(id)?.replaceChildren();
    }
    for (const element of document.querySelectorAll('[data-saved-field]')) element.textContent = '';
    $('configuration-preview')?.removeAttribute('href');
    $('configuration-body').hidden = true;
    $('configuration-signin').hidden = false;
    $('configuration-reload').hidden = false;
    model = { available: false, user_id: 0, detail: null, forms: {}, pending: null };
    say(message, error);
}
function setBinding(action, binding) {
    for (const [name, value] of Object.entries({
        _csrf: csrf, account: model.user_id, workspace: binding.workspace,
        version: binding.version, action, form_token: binding.token,
        review_version: model.detail.workspace.version
    })) input(action, name).value = String(value);
}
function setField(action, name, value) {
    const element = input(action, name);
    if (element.type === 'checkbox') element.checked = Boolean(value);
    else element.value = String(value ?? '');
}
function savedValue(action, name, text) {
    const element = document.querySelector('[data-saved="' + action + '"] [data-saved-field="' + name + '"]');
    if (element) element.textContent = String(text);
}
function updateSaved() {
    const workspace = model.detail.workspace;
    $('configuration-title').textContent = workspace.name;
    $('configuration-state').textContent = workspace.enabled ? 'Workspace enabled' : 'Workspace disabled';
    savedValue('workspace', 'name', workspace.name);
    savedValue('workspace', 'enabled', workspace.enabled ? 'Enabled' : 'Disabled');
    savedValue('workspace', 'recovery_days', workspace.recovery_days + ' days');
    const members = memberRows();
    const member = members.get(selectedMember());
    savedValue('member', 'name', member?.name || 'Choose a member');
    savedValue('member', 'role', member?.role || 'Not on the Support team');
    savedValue('member', 'active', number(member?.active) ? 'Active' : 'Inactive');
    const site = siteRows().get(selectedSite());
    savedValue('site', 'name', site?.name || 'New widget site');
    savedValue('site', 'origin', site?.origin || 'Not yet saved');
    savedValue('site', 'color', site?.color || '#17654b');
    savedValue('site', 'enabled', number(site?.enabled) ? 'Enabled' : 'Disabled');
    $('revoke-site-title').textContent = site?.name || 'Choose an existing widget site above';
    $('configuration-embed').hidden = !site;
    const href = site ? '/support-widget.php?site=' + encodeURIComponent(site.public_key) : '';
    $('configuration-preview').hidden = !site || !workspace.enabled || !number(site.enabled);
    $('configuration-preview').href = href;
    $('configuration-preview-note').textContent = site && workspace.enabled && number(site.enabled)
        ? 'The preview uses the public widget for the selected origin.'
        : 'Enable both this workspace and selected site before previewing.';
    $('configuration-embed-code').value = site
        ? '<a data-sitecritter-support="' + site.public_key + '" href="' + publicOrigin + href
            + '">Contact support</a>\n<script async src="' + publicOrigin + '/support/embed.js" data-site="'
            + site.public_key + '"></script>' : '';
}
function list(id, rows, describe) {
    const target = $(id);
    target.replaceChildren();
    for (const row of rows) {
        const item = document.createElement('li');
        item.textContent = describe(row);
        target.append(item);
    }
}
function options(id, rows, describe, selected, empty) {
    const select = $(id);
    const previous = String(selected);
    select.replaceChildren();
    const first = document.createElement('option');
    first.value = empty.value;
    first.textContent = empty.label;
    select.append(first);
    for (const row of rows) {
        const option = document.createElement('option');
        option.value = String(row.id);
        option.textContent = describe(row);
        select.append(option);
    }
    select.value = previous;
}
function hydrate(action) {
    if (action === 'workspace') {
        setField(action, 'name', model.detail.workspace.name);
        setField(action, 'enabled', model.detail.workspace.enabled);
        setField(action, 'recovery_days', model.detail.workspace.recovery_days);
    }
    if (action === 'member') {
        const row = memberRows().get(selectedMember());
        setField(action, 'role', row?.role || 'agent');
        setField(action, 'active', Boolean(number(row?.active)));
    }
    if (action === 'site') {
        const row = siteRows().get(selectedSite());
        setField(action, 'site_name', row?.name || '');
        setField(action, 'origin', row?.origin || '');
        setField(action, 'color', row?.color || '#17654b');
        setField(action, 'site_enabled', Boolean(number(row?.enabled)));
    }
    for (const name of ['password', 'confirmed', 'reviewed']) {
        const element = input(action, name);
        if (!element) continue;
        if (element.type === 'checkbox') element.checked = false;
        else element.value = '';
    }
}
function discardLocalEdits(action) {
    if (!model.available || busy || frozen || model.pending || needsReview.has(action)) return;
    const binding = model.forms[action];
    const button = form(action)?.querySelector('[data-discard]');
    if (!button || button.disabled || binding.blocked || binding.uncertain) return;
    if (!confirm('Discard only the edits in this section and restore its last loaded saved values? Password and confirmation fields in this section will be cleared. Nothing will be saved.')) return;
    if (!model.available || busy || frozen || model.pending || model.forms[action] !== binding) return;
    hydrate(action);
    dirty.delete(action);
    updateSaved();
    updateControls();
    say('Local edits discarded for this section. Last loaded saved values restored; nothing was saved.');
    form(action).querySelector('input:not([type=hidden]),select,textarea')?.focus();
}
function updateControls() {
    if (!model.available) return;
    const pendingAction = model.pending?.action || frozen;
    $('configuration-pending').hidden = !pendingAction;
    // Select a fixed fragment; never reuse DOM or server text as a link target.
    const pendingSection = $('pending-section');
    switch (pendingAction) {
        case 'member': pendingSection.setAttribute('href', '#config-member'); break;
        case 'site': pendingSection.setAttribute('href', '#config-site'); break;
        case 'revoke-visitors': pendingSection.setAttribute('href', '#config-revoke-visitors'); break;
        default: pendingSection.setAttribute('href', '#config-workspace');
    }
    for (const action of actions) {
        const target = form(action);
        const binding = model.forms[action];
        const blocked = needsReview.has(action) || binding.blocked;
        const uncertain = model.pending?.action === action || frozen === action;
        const wrongTarget = action === 'member' ? !memberRows().has(selectedMember())
            : action === 'revoke-visitors' ? !siteRows().has(selectedSite())
                : action === 'site' && selectedSite() !== 0 && !siteRows().has(selectedSite());
        target.querySelector('fieldset').disabled = Boolean(pendingAction && pendingAction !== action) || wrongTarget;
        target.querySelector('[data-save]').disabled = busy || (blocked && !uncertain) || binding.blocked;
        target.querySelector('[data-save]').textContent = uncertain
            ? 'Retry original ' + ({ workspace: 'workspace change', member: 'team change', site: 'widget change', 'revoke-visitors': 'revocation' })[action]
            : ({ workspace: 'Save workspace', member: 'Save member', site: 'Save widget site', 'revoke-visitors': 'Revoke visitor access' })[action];
        target.querySelector('[data-review-panel]').hidden = !blocked && !uncertain;
        target.querySelector('[value="review"]').disabled = busy;
        const discard = target.querySelector('[data-discard]');
        if (discard) discard.disabled = busy || Boolean(pendingAction) || blocked || binding.uncertain || wrongTarget;

        input(action, 'review_version').value = String(model.detail.workspace.version);
    }
    for (const kind of ['member', 'site']) {
        const selector = document.querySelector('[data-selection-form="' + kind + '"]');
        selector.querySelector('fieldset').disabled = busy || Boolean(pendingAction)
            || needsReview.has(kind) || model.forms[kind].blocked;
    }
    $('refresh-saved').disabled = busy;
}
function apply(next, { action = null, snapshot = null, reviewed = false, success = false } = {}) {
    if (!next.model.available) {
        if (success) forgetRetry();
        privateClear(next.model.notice,next.model.error);
        return;
    }
    if (next.model.user_id !== model.user_id || number(next.model.detail.workspace.id) !== workspaceId()) {
        privateClear('Your account or assigned workspace changed. Reload configuration.');
        return;
    }
    const editedDuringSave = action && snapshot !== null && fieldsSnapshot(action) !== snapshot;
    const keep = new Set(dirty);
    if (action && success && !reviewed && !editedDuringSave) keep.delete(action);
    if (reviewed && action) keep.add(action);
    const pending = next.model.pending;
    const memberId = number(next.model.selection?.member ?? (pending?.action === 'member' ? pending.target : selectedMember()));
    const siteId = number(next.model.selection?.site ?? (['site','revoke-visitors'].includes(pending?.action) ? pending.target : selectedSite()));
    model = next.model;
    csrf = next.csrf;
    publicOrigin = next.public_origin;
    setField('member', 'member', memberId);
    setField('site', 'site', siteId);
    setField('revoke-visitors', 'site', siteId);
    list('configuration-members', model.detail.members, row =>
        row.name + ' · ' + row.email + ' · ' + row.role + ' · ' + (number(row.active) ? 'Active membership' : 'Inactive membership'));
    list('configuration-sites', model.detail.sites, row =>
        row.name + ' · ' + row.origin + ' · ' + (number(row.enabled) ? 'Site enabled' : 'Site disabled'));
    options('configuration-member', [...memberRows().values()], row => row.name + ' · ' + row.email,
        memberId, { value: '', label: 'Choose a team member' });
    options('configuration-site', model.detail.sites, row => row.name,
        siteId, { value: '0', label: 'Create a widget site' });
    for (const section of actions) {
        if (!keep.has(section) || (reviewed && section === action)) {
            setBinding(section, model.forms[section]);
            needsReview.delete(section);
            if (!(reviewed && section === action)) hydrate(section);
            else for (const name of ['password','confirmed','reviewed']) {
                const element = input(section,name);
                if (!element) continue;
                if (element.type === 'checkbox') element.checked = false;
                else element.value = '';
            }
        } else {
            if (model.forms[section].blocked && model.forms[section].token !== input(section,'form_token').value) {
                setBinding(section,model.forms[section]);
            }
            if (model.forms[section].blocked || number(input(section,'version').value) !== number(model.detail.workspace.version)) {
                needsReview.add(section);
            }
        }
    }
    dirty.clear();
    for (const section of keep) dirty.add(section);
    frozen = model.pending?.action || null;
    if (model.pending) writeRetry({
        user: model.user_id, workspace: workspaceId(), action: model.pending.action,
        version: model.pending.version, token: model.pending.token, target: model.pending.target
    });
    updateSaved();
    updateControls();
    say(model.notice, model.error);
}
async function request(body = null) {
    if (navigator.onLine === false) throw new Error('You are offline. No configuration request was sent.');
    const response = await fetch('/support/configuration/', {
        method: body === null ? 'GET' : 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: body === null ? { Accept: 'application/json' }
            : { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        ...(body === null ? {} : { body: body.toString() })
    });
    const value = await response.json();
    if (!value || typeof value.model?.available !== 'boolean') throw new Error('Configuration response was unavailable.');
    return { response, value };
}
async function submit(action, intent) {
    if (busy || !model.available) return;
    if (frozen && frozen !== action) {
        say('Resolve the unconfirmed change first.', true);
        return;
    }
    const target = form(action);
    if (intent === 'save' && !target.reportValidity()) return;
    if (intent === 'save' && needsReview.has(action) && model.pending?.action !== action && frozen !== action) {
        say('Review the saved settings before applying these edits.', true);
        return;
    }
    const body = new URLSearchParams(new FormData(target));
    body.set('intent', intent);
    const snapshot = fieldsSnapshot(action);
    const generation = epoch;
    const token = body.get('form_token');
    const wasUncertain = Boolean(frozen || model.pending);
    try {
        writeRetry(pendingMetadata(action));
    } catch {
        say('Temporary retry storage is unavailable. Reload using standard forms before saving.', true);
        const link = document.createElement('a');
        link.href = '/support/configuration/?native=1';
        link.textContent = ' Open standard forms';
        $('configuration-status').append(link);
        return;
    }
    input(action, 'password').value = '';
    busy = true;
    target.setAttribute('aria-busy', 'true');
    updateControls();
    try {
        if (wasUncertain && !model.pending) {
            const retry = pendingMetadata(action);
            const resumed = await request(new URLSearchParams({
                _csrf: csrf, account: String(retry.user), workspace: String(retry.workspace),
                version: String(retry.version), action: retry.action, form_token: retry.token,
                target: String(retry.target), intent: 'resume'
            }));
            if (generation !== epoch) return;
            if (!resumed.response.ok || !resumed.value.model.available || resumed.value.model.forms[action].blocked) {
                apply(resumed.value);
                return;
            }
            model.pending = resumed.value.model.pending;
        }
        const { response, value } = await request(body);
        if (generation !== epoch || input(action, 'form_token').value !== token) return;
        if (response.ok || (!wasUncertain && response.status >= 400 && response.status < 500 && !value.model.pending)) {
            forgetRetry();
            frozen = null;
        }
        if (!value.model.available && response.status >= 400 && response.status < 500) forgetRetry();
        apply(value, { action, snapshot, reviewed: intent === 'review' && response.ok, success: response.ok });
    } catch (error) {
        if (generation !== epoch) return;
        frozen = action;
        dirty.add(action);
        say(error.message + ' The save may already be recorded. Retry the original inputs or refresh and review saved settings.', true);
    } finally {
        if (generation === epoch) {
            busy = false;
            target.removeAttribute('aria-busy');
            updateControls();
        }
    }
}
async function refreshSaved() {
    if (busy || !model.available) return;
    busy = true;
    const generation = epoch;
    updateControls();
    try {
        const pending = readRetry();
        let body = null;
        if (pending) {
            body = new URLSearchParams({
                _csrf: csrf, account: String(pending.user), workspace: String(pending.workspace),
                version: String(pending.version), action: pending.action, form_token: pending.token, intent: 'resume', target: String(pending.target || 0)
            });
        }
        const { response, value } = await request(body);
        if (generation !== epoch) return;
        apply(value);
        if (!response.ok && response.status < 500 && !value.model.available) forgetRetry();
    } catch (error) {
        if (generation === epoch) say(error.message + ' Your edits remain in this page.', true);
    } finally {
        if (generation === epoch) { busy = false; updateControls(); }
    }
}
function select(kind) {
    if (busy || frozen || !model.available) return;
    if ((dirty.has(kind) || (kind === 'site' && dirty.has('revoke-visitors')))
        && !confirm('Discard the unsaved edits in this section and load the selected saved values?')) {
        $(kind === 'member' ? 'configuration-member' : 'configuration-site').value = String(kind === 'member' ? selectedMember() : selectedSite());
        return;
    }
    const id = number($(kind === 'member' ? 'configuration-member' : 'configuration-site').value);
    if (kind === 'member' && !memberRows().has(id)) return;
    if (kind === 'site' && id !== 0 && !siteRows().has(id)) return;
    setField(kind, kind, id);
    if (kind === 'site') setField('revoke-visitors', 'site', id);
    dirty.delete(kind);
    needsReview.delete(kind);
    hydrate(kind);
    if (kind === 'site') {
        dirty.delete('revoke-visitors');
        needsReview.delete('revoke-visitors');
        hydrate('revoke-visitors');
    }
    updateSaved();
    updateControls();
    say('Selected saved values loaded.');
}
if (model.available && new URL(location.href).searchParams.get('native') !== '1') {
    $('refresh-saved').hidden = false;
    document.querySelector('.config-native-refresh').hidden = true;
    $('copy-embed').hidden = false;
    if (model.values?.action) dirty.add(model.values.action);
    for (const button of document.querySelectorAll('[data-discard]')) {
        button.hidden = false;
        button.onclick = () => discardLocalEdits(button.dataset.discard);
    }
    for (const action of actions) {
        form(action).addEventListener('input', event => {
            if (!protocolNames.has(event.target.name)) dirty.add(action);
        });
        form(action).addEventListener('submit', event => {
            event.preventDefault();
            submit(action, event.submitter?.value || 'save');
        });
    }
    for (const kind of ['member', 'site']) {
        document.querySelector('[data-selection-form="' + kind + '"]').addEventListener('submit', event => {
            event.preventDefault();
            select(kind);
        });
    }
    $('refresh-saved').onclick = refreshSaved;
    $('copy-embed').onclick = async () => {
        try {
            await navigator.clipboard.writeText($('configuration-embed-code').value);
            say('Embed code copied.');
        } catch {
            $('configuration-embed-code').focus();
            $('configuration-embed-code').select();
            say('Select and copy the embed code below.');
        }
    };
    updateControls();
    if (readRetry()) refreshSaved();
}
window.addEventListener('beforeunload', event => {
    if (!leaving && dirty.size) { event.preventDefault(); event.returnValue = ''; }
});
window.addEventListener('pagehide', () => {
    leaving = true;
    privateClear('Reload configuration to continue.');
});
window.addEventListener('pageshow', event => {
    if (event.persisted) location.reload();
});
