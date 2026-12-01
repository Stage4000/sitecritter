import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const publicPath = new URL('../../public/', import.meta.url);
const origin = 'https://support-scope.example.test';
const pageHtml = execFileSync(process.env.PHP_BINARY || 'php',
    [fileURLToPath(new URL('support/settings/index.php', publicPath))], { encoding: 'utf8' });

test('workspace settings appear only after the selected context is confirmed', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    const page = await browser.newPage();
    let release, requested;
    const loading = new Promise(resolve => { requested = resolve; });
    const delayed = new Promise(resolve => { release = resolve; });
    let next = 'hold';
    await page.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        assert.equal(url.origin, origin);
        assert.equal(req.method(), 'GET', 'Reading settings never submits a change');
        if (url.pathname === '/support/settings/') return route.fulfill({ contentType:'text/html', body:pageHtml });
        if (url.pathname === '/support/settings/settings.js' || url.pathname === '/support/support.css') {
            return route.fulfill({ contentType:url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
                body:readFileSync(new URL(url.pathname.slice(1),publicPath)) });
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({ status:204 });
        assert.equal(url.pathname, '/support-api.php');
        const action = url.searchParams.get('action');
        if (action === 'setup-workspaces') return route.fulfill({ json:{ user_id: 1, csrf:'fixture', workspaces:[
            { id:10, name:'First workspace', enabled:1 }, { id:20, name:'Second workspace', enabled:1 },
        ] } });
        assert.equal(action, 'setup-detail');
        const id = Number(url.searchParams.get('workspace'));
        if (id === 20 && next === 'hold') {
            requested();
            await delayed;
            return route.fulfill({ status:503, json:{ error:'Settings unavailable. Try opening this workspace again.' } });
        }
        return route.fulfill({ json:{ workspace:{ id, version:4, name:id===10?'First workspace':'Second workspace',
            enabled:true, recovery_days:7 }, members:[], candidates:[], sites:[] } });
    });
    await page.goto(origin+'/support/settings/?workspace=10');
    const workspace = page.getByLabel('Managed support workspace');
    const detail = page.locator('#detail');
    await page.getByRole('heading',{name:'First workspace',exact:true}).waitFor();
    await workspace.selectOption('20');
    await page.getByRole('button',{name:'Open settings',exact:true}).click();
    await loading;
    assert.equal(await detail.isVisible(),false);
    release();
    await page.getByText(/Settings unavailable/).waitFor();
    assert.equal(await detail.isVisible(),false);
    next='allow';
    await page.getByRole('button',{name:'Open settings',exact:true}).click();
    await page.getByRole('heading',{name:'Second workspace',exact:true}).waitFor();
    assert.equal(await page.getByLabel('Workspace name',{exact:true}).inputValue(),'Second workspace');
});
