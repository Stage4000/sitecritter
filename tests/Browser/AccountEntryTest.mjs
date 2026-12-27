import {after, before, test} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync} from 'node:fs';
import {createInterface} from 'node:readline';
import {fileURLToPath} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const origin = 'https://signup.example.test';
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const fixture = fileURLToPath(new URL('./signup-funnel-fixture.php', import.meta.url));
let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => browser?.close());

// Exercise the same disposable SQLite router as SignupFunnelTest. Keep only
// request counts and database totals in the test log, never submitted values.
async function visit(t, width, colorScheme, javaScriptEnabled = true) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fixture]);
    const lines = createInterface({input: child.stdout, crlfDelay: Infinity})[Symbol.asyncIterator]();
    const done = once(child, 'exit');
    let stderr = '';
    child.stderr.on('data', data => { stderr += data; });
    const page = await browser.newPage({
        viewport: {width, height: width <= 390 ? 844 : 960}, colorScheme,
        javaScriptEnabled, reducedMotion: 'reduce', serviceWorkers: 'block',
    });
    page.setDefaultTimeout(8000);
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    let pending = Promise.resolve();
    t.after(async () => {
        await page.unrouteAll({behavior: 'wait'});
        await page.close();
        await pending;
        child.stdin.end();
        assert.equal((await done)[0], 0, stderr);
        assert.deepEqual(errors, []);
    });
    assert.equal(JSON.parse((await lines.next()).value).ready, true);
    const dispatch = input => {
        const response = pending.then(async () => {
            child.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next();
            assert.equal(line.done, false, stderr);
            return JSON.parse(line.value);
        });
        pending = response.then(() => {}, () => {});
        return response;
    };
    const posts = [];
    let state;
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType:'text/css', body:bootstrap});
        }
        assert.equal(url.origin, origin);
        if (url.pathname === '/favicon.ico') return route.fulfill({status:204});
        if (url.pathname.startsWith('/assets/')) {
            assert.equal(request.method(), 'GET');
            assert.match(url.pathname, /^\/assets\/[a-zA-Z0-9_./-]+\.(css|js|webp|svg)$/);
            return route.fulfill({path:fileURLToPath(new URL('../../public' + url.pathname, import.meta.url))});
        }
        assert.ok(request.isNavigationRequest());
        assert.ok(['/register','/login','/forgot-password','/reset-password','/catalog'].includes(url.pathname));
        if (request.method() === 'POST') posts.push(url.pathname);
        const result = await dispatch({
            method: request.method(), path: url.pathname + url.search,
            form: Object.fromEntries(new URLSearchParams(request.postData() || '')),
        });
        state = result.state;
        assert.equal(result.session_retains_password, false);
        assert.deepEqual([state.services, state.invoices, state.jobs], [1, 0, 0]);
        if (result.headers.Location) {
            const target = new URL(result.headers.Location, url);
            assert.equal(target.origin, origin);
            assert.ok([302, 303].includes(result.status));
            // Intercept the next document locally too. A real HTTP redirect bypasses Chromium interception.
            return route.fulfill({status:200, contentType:'text/html', headers:{refresh:'0; url=' + target.href}, body:''});
        }
        return route.fulfill({status:result.status, headers:result.headers, contentType:'text/html', body:result.body});
    });
    return {page, posts, state:() => state, go:path => page.goto(origin + path), dispatch};
}

async function fits(page) {
    const issues = await page.locator('.site-auth-entry').evaluate(root => {
        const list = [];
        if (document.documentElement.scrollWidth > innerWidth) list.push('document');
        for (const item of root.querySelectorAll('button, a, input, h1, h2, .form-text, .alert, label')) {
            const box = item.getBoundingClientRect();
            if (!box.height || !box.width) continue;
            if (box.left < -1 || box.right > innerWidth + 1) list.push(item.id || item.className);
            // A centered, oversized column can clip text on the left without
            // increasing scrollWidth. Check every line against both edges.
            if (item.matches('h1,h2')) {
                const frame = item.closest('.site-auth-story,.site-auth-card').getBoundingClientRect();
                const range = document.createRange();
                range.selectNodeContents(item);
                for (const line of range.getClientRects()) {
                    if (line.left < Math.max(0, frame.left) - 1 || line.right > Math.min(innerWidth, frame.right) + 1) {
                        list.push('clipped text ' + item.id);
                    }
                }
            }
            if (item.matches('.entry-field button,.entry-summary button,.site-auth-submit,.entry-forgot') && box.height < 44) {
                list.push('short target ' + item.className);
            }
            for (const id of (item.getAttribute('aria-describedby') || '').split(' ').filter(Boolean)) {
                if (!document.getElementById(id)) list.push('missing ' + id);
            }
        }
        return list;
    });
    assert.deepEqual(issues, []);
}

for (const width of [1024, 1200]) for (const scripts of [false, true]) {
    test('Both account columns fit double text at ' + width + 'px with scripts ' + scripts, async t => {
        const {page, go, dispatch} = await visit(t, width, scripts ? 'light' : 'dark', scripts);
        const check = async () => {
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            assert.equal(await page.locator('#site-auth-story-heading').isVisible(), true);
            await fits(page);
        };
        for (const path of ['/register?plan=22', '/login?plan=22', '/forgot-password']) {
            await go(path);
            await check();
        }
        await page.locator('#recovery-email').fill('existing@example.invalid');
        await page.locator('.site-auth-submit').press('Enter');
        await page.locator('.site-notice--success').waitFor();
        const {token} = await dispatch({control:'last-reset-token'});
        assert.ok(token);
        await go('/reset-password?token=' + token);
        await check();
        await go('/reset-password?token=expired');
        await check();
    });
}

for (const [width, scheme] of [[320,'dark'], [1440,'light']]) {
    test('Registration error summary follows corrected fields that become invalid again at ' + width + 'px', async t => {
        const {page, posts, go} = await visit(t, width, scheme);
        await go('/register?plan=22');
        const submit = page.getByRole('button', {name:'Create account', exact:true});
        const company = page.getByLabel('Business name', {exact:true});
        const fullName = page.getByLabel('Full name', {exact:true});
        const email = page.getByLabel('Email', {exact:true});
        const password = page.getByLabel('Password', {exact:true});
        const summary = page.locator('.entry-summary');
        await company.fill('   ');
        await fullName.fill('   ');
        await email.fill('owner@invalid');
        await password.fill('short');
        await company.fill('Juniper Grove');
        assert.equal(await summary.isHidden(), true, 'Field feedback before submit does not introduce a summary');
        await company.fill('   ');
        await submit.press('Enter');
        await page.locator('.entry-summary:focus').waitFor();
        assert.deepEqual(await summary.getByRole('button').allTextContents(), ['Business name','Full name','Email','Password']);
        await company.fill('Juniper Grove');
        await fullName.fill('River Brooks');
        assert.deepEqual(await summary.getByRole('button').allTextContents(), ['Email','Password']);
        await company.fill('');
        assert.equal(await company.getAttribute('aria-invalid'), 'true');
        assert.deepEqual(await summary.getByRole('button').allTextContents(), ['Business name','Email','Password']);
        assert.equal(await company.evaluate(el => el === document.activeElement), true);
        await summary.getByRole('button', {name:'Business name'}).press('Enter');
        assert.equal(await company.evaluate(el => el === document.activeElement), true);
        await company.fill('Juniper Grove');
        await email.fill('owner@example.invalid');
        assert.equal(await summary.isHidden(), true);
        await email.fill('owner@invalid');
        assert.equal(await email.getAttribute('aria-invalid'), 'true');
        assert.deepEqual(await summary.getByRole('button').allTextContents(), ['Email','Password']);
        await email.fill('owner@example.invalid');
        await password.fill('synthetic corrected phrase');
        assert.equal(await summary.isHidden(), true);
        assert.equal(await page.locator('input[aria-invalid=true]').count(), 0);
        assert.equal(await page.locator('form [name=plan]').inputValue(), '22');
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await page.emulateMedia({forcedColors:'active'});
        await fits(page);
        assert.deepEqual(posts, []);
    });
}

for (const [width, scheme] of [[320,'light'], [360,'dark'], [375,'light'], [390,'dark'], [768,'light'], [1200,'dark'], [1440,'light']]) {
    test('Registration errors offer keyboard shortcuts and preserve the plan at ' + width + 'px', async t => {
        const {page, posts, go, state} = await visit(t, width, scheme);
        await go('/register?plan=22');
        const submit = page.getByRole('button', {name:'Create account', exact:true});
        const company = page.getByLabel('Business name', {exact:true});
        const fullName = page.getByLabel('Full name', {exact:true});
        const email = page.getByLabel('Email', {exact:true});
        const password = page.getByLabel('Password', {exact:true});
        if (width <= 390) {
            assert.ok(await submit.evaluate(el => el.getBoundingClientRect().bottom <= innerHeight));
            const compare = page.getByRole('button', {name:'Compare plans', exact:true});
            const [left, right] = await Promise.all([page.locator('.site-auth-plan summary').boundingBox(), compare.boundingBox()]);
            assert.ok(left.height >= 44 && right.height >= 44);
            assert.ok(left.x + left.width <= right.x && right.x + right.width <= width);
        }
        assert.equal(await page.locator('form[action="/register"]').evaluate(el => el.noValidate), false);
        await company.fill('   ');
        await email.fill('owner@invalid');
        await password.fill('short');
        await page.getByRole('button', {name:'Show password'}).press('Enter');
        await submit.press('Enter');
        const summary = page.locator('.entry-summary');
        await page.locator('.entry-summary:focus').waitFor();
        assert.equal(await password.getAttribute('type'), 'password');
        assert.equal(await page.locator('.entry-field input[aria-invalid=true]').count(), 4);
        assert.deepEqual(await summary.getByRole('button').allTextContents(), ['Business name','Full name','Email','Password']);
        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        assert.equal(await company.evaluate(el => el === document.activeElement), true);
        await company.fill('Juniper Grove');
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await fits(page);
        await summary.getByRole('button', {name:'Email'}).press('Enter');
        assert.equal(await email.evaluate(el => el === document.activeElement), true);
        await email.fill('owner@example.invalid');
        assert.equal(await email.getAttribute('aria-invalid'), null);
        assert.equal(await summary.getByRole('button').count(), 2);
        await fullName.fill('River Brooks');
        assert.equal(await summary.isHidden(), true);
        await submit.press('Enter');
        await page.locator('#register-password:focus').waitFor();
        assert.equal(await password.getAttribute('aria-describedby'), 'register-password-hint');
        await password.fill('synthetic corrected phrase');
        assert.equal(await page.locator('input[aria-invalid=true]').count(), 0);
        assert.equal(await page.locator('form [name=plan]').inputValue(), '22');
        await page.emulateMedia({forcedColors:'active'});
        await fits(page);
        assert.deepEqual(posts, []);
        if (width === 390) {
            await submit.press('Enter');
            await page.waitForURL(origin + '/catalog?plan=22#plan-22');
            assert.deepEqual(posts, ['/register']);
            assert.deepEqual([state().users, state().customers], [2, 2]);
        }
    });
}

test('An existing customer can follow the registration error directly to their original plan', async t => {
    const {page, posts, go, state} = await visit(t, 390, 'dark');
    await go('/register?plan=22');
    await page.locator('#register-company-name').fill('Juniper Grove');
    await page.locator('#register-full-name').fill('River Brooks');
    await page.locator('#register-email').fill('existing@example.invalid');
    await page.locator('#register-password').fill('SYNTHETIC-FUNNEL-PASSWORD');
    await page.locator('.site-auth-submit').press('Enter');
    await page.locator('.entry-notices [role=alert]:focus').waitFor();
    assert.equal(await page.getByRole('alert').count(), 1);
    assert.equal(await page.locator('#register-password').inputValue(), '');
    await page.keyboard.press('Tab');
    assert.equal(await page.locator(':focus').getAttribute('href'), '/login?plan=22');
    await page.keyboard.press('Enter');
    await page.waitForURL(origin + '/login?plan=22');
    assert.equal(await page.locator('#login-email').inputValue(), 'existing@example.invalid');
    await page.locator('#login-password').fill('SYNTHETIC-FUNNEL-PASSWORD');
    await page.locator('.site-auth-submit').press('Enter');
    await page.waitForURL(origin + '/catalog?plan=22#plan-22');
    assert.deepEqual(posts, ['/register', '/login']);
    assert.equal(state().users, 1);
    assert.equal(state().customers, 1);
});

test('Failed sign-in preserves the support return without attributing rejection to a field', async t => {
    const {page, posts, go} = await visit(t, 320, 'light');
    await go('/login?support_return=app');
    await page.locator('#login-email').fill('existing@example.invalid');
    await page.locator('#login-password').fill('incorrect');
    await page.locator('.site-auth-submit').press('Enter');
    await page.locator('.entry-notices [role=alert]:focus').waitFor();
    assert.match(await page.getByRole('alert').innerText(), /Invalid email or password/);
    assert.equal(await page.locator('input[aria-invalid=true]').count(), 0);
    assert.equal(await page.locator('#login-password').inputValue(), '');
    assert.equal(await page.locator('input[name=support_return]').inputValue(), 'app');
    assert.equal(await page.locator('input[name=plan]').count(), 0);
    await fits(page);
    await page.locator('#login-email').focus();
    await page.keyboard.press('Tab');
    assert.equal(await page.locator(':focus').getAttribute('id'), 'login-password');
    await page.getByRole('link', {name:'Forgot your password?'}).press('Enter');
    await page.waitForURL(origin + '/forgot-password');
    assert.deepEqual(posts, ['/login']);
});

test('Recovery keeps its instructions, generic acknowledgement and separate length and matching rules', async t => {
    const {page, posts, go, dispatch} = await visit(t, 390, 'light');
    await go('/forgot-password');
    const email = page.locator('#recovery-email');
    const submit = page.locator('.site-auth-submit');
    await email.fill('owner@invalid');
    await submit.press('Enter');
    await page.locator('#recovery-email:focus').waitFor();
    assert.equal(await email.getAttribute('aria-describedby'), 'recovery-email-error recovery-help');
    assert.match(await page.locator('#recovery-email-error').innerText(), /complete email address/);
    assert.deepEqual(posts, []);
    await email.fill('unknown@example.invalid');
    assert.equal(await email.getAttribute('aria-describedby'), 'recovery-help');
    await submit.press('Enter');
    await page.locator('.entry-notices [role=status]:focus').waitFor();
    const message = await page.locator('.entry-notices').innerText();
    assert.equal((await dispatch({control:'last-reset-token'})).token, null);
    await email.fill('existing@example.invalid');
    await submit.press('Enter');
    await page.locator('.entry-notices [role=status]:focus').waitFor();
    assert.equal(await page.locator('.entry-notices').innerText(), message);
    const {token} = await dispatch({control:'last-reset-token'});
    assert.ok(token);
    await go('/reset-password?token=' + token);
    const first = page.locator('#reset-new-password');
    const second = page.locator('#reset-confirm-password');
    await first.fill('short');
    await second.fill('short');
    await submit.press('Enter');
    await page.locator('.entry-summary:focus').waitFor();
    assert.equal(await first.getAttribute('aria-describedby'), 'reset-length');
    await first.fill('synthetic correction');
    await second.fill('different synthetic password');
    await submit.press('Enter');
    assert.equal(await second.getAttribute('aria-invalid'), 'true');
    await second.fill('synthetic correction');
    assert.equal(await second.getAttribute('aria-invalid'), null);
    assert.equal(await second.getAttribute('aria-describedby'), 'reset-match');
    assert.equal(await page.locator('#reset-match').innerText(), 'Passwords match.');
    await fits(page);
    assert.deepEqual(posts, ['/forgot-password', '/forgot-password']);
});

for (const [width,theme] of [[320,'dark'],[1440,'light']]) {
    test('Reset password keeps actionable mismatch feedback while correcting a native length error at '+width+'px', async t => {
        const {page,posts,go,dispatch}=await visit(t,width,theme);
        await go('/forgot-password');
        await page.locator('#recovery-email').fill('existing@example.invalid');
        await page.locator('.site-auth-submit').press('Enter');
        await page.locator('.entry-notices [role=status]:focus').waitFor();
        const {token}=await dispatch({control:'last-reset-token'});
        await go('/reset-password?token='+token);
        const first=page.locator('#reset-new-password'),second=page.locator('#reset-confirm-password');
        const status=page.locator('#reset-match');
        await first.fill('synthetic original phrase');
        await second.fill('short');
        await page.locator('.site-auth-submit').press('Enter');
        assert.equal(await second.getAttribute('aria-invalid'),'true');
        assert.match(await status.innerText(),/Passwords don’t match/);
        await second.fill('synthetic different phrase');
        assert.match(await status.innerText(),/Passwords don’t match/,'Correcting one rule must not hide the remaining mismatch');
        assert.equal(await second.getAttribute('aria-invalid'),'true');
        assert.equal(await second.getAttribute('aria-describedby'),'reset-match');
        await second.fill('synthetic original phrase');
        assert.equal(await status.innerText(),'Passwords match.');
        assert.equal(await second.getAttribute('aria-invalid'),null);
        assert.deepEqual(posts,['/forgot-password']);
        await page.evaluate(()=>document.documentElement.style.setProperty('font-size','200%','important'));
        await fits(page);
    });
}

test('Reset password reveal buttons name the exact field and mask independently on page exit', async t => {
    const {page,posts,go,dispatch}=await visit(t,320,'dark');
    await go('/forgot-password');
    await page.locator('#recovery-email').fill('existing@example.invalid');
    await page.locator('.site-auth-submit').press('Enter');
    await page.locator('.entry-notices [role=status]:focus').waitFor();
    const {token}=await dispatch({control:'last-reset-token'});
    await go('/reset-password?token='+token);
    const first=page.locator('#reset-new-password'),second=page.locator('#reset-confirm-password');
    await first.fill('synthetic original phrase');
    await second.fill('synthetic original phrase');
    const revealFirst=page.getByRole('button',{name:'Show new password',exact:true});
    const revealSecond=page.getByRole('button',{name:'Show password confirmation',exact:true});
    assert.equal(await revealFirst.getAttribute('aria-controls'),'reset-new-password');
    assert.equal(await revealSecond.getAttribute('aria-controls'),'reset-confirm-password');
    await revealFirst.press('Enter');
    assert.equal(await first.getAttribute('type'),'text');
    assert.equal(await second.getAttribute('type'),'password');
    await revealSecond.press('Enter');
    await page.getByRole('button',{name:'Hide new password',exact:true}).press('Enter');
    assert.equal(await first.getAttribute('type'),'password');
    assert.equal(await second.getAttribute('type'),'text');
    await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide')));
    assert.equal(await second.getAttribute('type'),'password');
    assert.ok(await revealFirst.isVisible());
    assert.ok(await revealSecond.isVisible());
    assert.deepEqual(posts,['/forgot-password']);
    await fits(page);
});

test('Without scripts, failed signup and expired recovery links retain native routes at double text size', async t => {
    const {page, posts, go} = await visit(t, 320, 'dark', false);
    await go('/register?plan=22');
    await page.locator('#register-company-name').fill('Juniper Grove');
    await page.locator('#register-full-name').fill('River Brooks');
    await page.locator('#register-email').fill('existing@example.invalid');
    await page.locator('#register-password').fill('SYNTHETIC-FUNNEL-PASSWORD');
    await page.locator('.site-auth-submit').press('Enter');
    await page.getByRole('alert').waitFor();
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
    assert.equal(await page.locator('.entry-summary').count(), 0);
    assert.equal(await page.locator('[data-auth-password-toggle]').isHidden(), true);
    assert.equal(await page.locator('#register-password').inputValue(), '');
    assert.equal(await page.locator('.site-auth-alternate a').getAttribute('href'), '/login?plan=22');
    await fits(page);
    await go('/reset-password?token=expired');
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
    assert.equal(await page.locator('form[action="/reset-password"]').count(), 0);
    assert.equal(await page.getByRole('link', {name:'Request another link'}).getAttribute('href'), '/forgot-password');
    await fits(page);
    assert.deepEqual(posts, ['/register']);
});

for(const [width,scale,theme,scripts] of [[320,'200%','dark',true],[320,'200%','light',false],[390,'200%','light',false],[640,'200%','dark',true],[768,'200%','light',false],[1024,'200%','dark',true],[1200,'200%','light',false],[320,'100%','light',true],[390,'100%','dark',false],[1440,'100%','light',true]])test('Account entry keeps ordinary form, plan and recovery words legible at '+width+'px '+scale+' '+theme+' JS '+scripts,{timeout:30000},async t=>{
 const {page,posts,go,dispatch}=await visit(t,width,theme,scripts);
 const geometry=async route=>{
  await page.evaluate(scale=>document.documentElement.style.setProperty('font-size',scale,'important'),scale);
  await page.evaluate(()=>document.fonts.ready);
  const result=await page.locator('.site-auth-entry').evaluate(root=>{
   const fragments=[],clipped=[],shortControls=[];
   for(const card of root.querySelectorAll('.site-auth-card,.site-auth-story')){
    if(!card.checkVisibility())continue;
    const box=card.getBoundingClientRect(),style=getComputedStyle(card),capacity=card.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
    const walk=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
    while(walk.nextNode()){
     const node=walk.currentNode,el=node.parentElement;
     if(!el?.closest('h1,h2,p,label,button,a,li,summary,legend,.form-text,.entry-summary,.site-auth-plan')||!el.checkVisibility())continue;
     if(el.closest('script,style,svg,[hidden],[aria-hidden=true],.visually-hidden'))continue;
     for(const word of node.textContent.matchAll(/\$[\d,]+\.\d{2}|[A-Za-z]+/g)){
      const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
      const token=node.textContent.slice(0,word.index).match(/\S*$/)[0]+node.textContent.slice(word.index).match(/^\S*/)[0];
      if(rects.length>1&&wordWidth<=capacity&&!token.includes('@'))fragments.push({word:word[0],lines:rects.length,capacity,owner:el.closest('button,a,li,label,p,h1,h2,summary,legend,.form-text')?.className});
      if(rects.some(r=>r.left<box.left-1||r.right>box.right+1||r.left<0||r.right>innerWidth))clipped.push(word[0]);
     }
    }
    for(const el of card.querySelectorAll('button,summary,input')){
     if(!el.checkVisibility()||el.type==='hidden')continue;
     const box=el.getBoundingClientRect();if(box.width<24||box.height<44)shortControls.push({control:el.id||el.className,w:box.width,h:box.height});
    }
   }
   return {fragments,clipped,shortControls,viewport:innerWidth};
  });
  assert.deepEqual(result.fragments,[],'Ordinary words should not fragment in '+route+': '+JSON.stringify(result));
  assert.deepEqual(result.clipped,[],'No clipped account-entry words in '+route+': '+JSON.stringify(result));
  assert.deepEqual(result.shortControls,[],'Visible native controls remain usable in '+route+': '+JSON.stringify(result));
  await fits(page);
 };
 await go('/register?plan=22');
 assert.equal(await page.locator('form[action="/register"] [name=plan]').inputValue(),'22');
 assert.match(await page.locator('.site-auth-plan').innerText(),/Starter.*\$12\.00/s);
 await geometry('registration');
 if(scripts){
  await page.locator('#register-company-name').fill('   ');
  await page.locator('#register-email').fill('owner@invalid');
  await page.locator('.site-auth-submit').press('Enter');
  await page.locator('.entry-summary:focus').waitFor();
  await geometry('registration errors');
  assert.equal(await page.locator('#register-password').getAttribute('type'),'password');
 }
 await go('/login?plan=22');
 assert.equal(await page.locator('form[action="/login"] [name=plan]').inputValue(),'22');
 await geometry('sign-in');
 if(scripts){
  const password=page.locator('input[type=password]');
  await password.fill('synthetic example');
  await page.getByRole('button',{name:'Show password',exact:true}).press('Enter');
  assert.equal(await page.locator('#login-password').getAttribute('type'),'text');
  await geometry('revealed sign-in');
  await page.getByRole('button',{name:'Hide password',exact:true}).press('Enter');
 }
 await go('/forgot-password');
 await geometry('recovery');
 await page.locator('#recovery-email').fill('existing@example.invalid');
 await page.locator('.site-auth-submit').press('Enter');
 await page.locator('.site-notice--success').waitFor();
 const {token}=await dispatch({control:'last-reset-token'});
 assert.ok(token);
 await go('/reset-password?token='+token);
 await geometry('active reset');
 const resetSubmit=page.getByRole('button',{name:'Save new password',exact:true});
 const submitStyle=await resetSubmit.evaluate(el=>{
  const style=getComputedStyle(el),arrow=getComputedStyle(el,'::after'),font=parseFloat(getComputedStyle(document.documentElement).fontSize);
  return {font,buttonFont:parseFloat(style.fontSize),padding:parseFloat(style.paddingInlineStart),gap:parseFloat(style.gap),arrow:parseFloat(arrow.width)};
 });
 assert.equal(submitStyle.buttonFont,submitStyle.font);
 assert.ok(Math.abs(submitStyle.arrow-.5*submitStyle.font)<.1);
 if(width===320&&scale==='200%')assert.ok(submitStyle.padding<.9*submitStyle.font&&submitStyle.gap<.75*submitStyle.font);
 else{
  assert.ok(Math.abs(submitStyle.padding-.9*submitStyle.font)<.1);
  assert.ok(Math.abs(submitStyle.gap-.75*submitStyle.font)<.1);
 }
 assert.equal(await page.locator('#reset-new-password').getAttribute('type'),'password');
 assert.equal(await page.locator('#reset-confirm-password').getAttribute('type'),'password');
 await go('/reset-password?token=expired');
 await geometry('expired reset');
 assert.deepEqual(posts,['/forgot-password']);
});
