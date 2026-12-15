import assert from 'node:assert/strict';

export function siteDesignHarness({fixture, mount, origin, base}, part) {
    const endpoint = base + '/' + part;
    const token = 'authoring-release-token';
    const scope = '1:1:10:20';
    const original = {operation: 'read', identity: scope, _csrf: token};
    const send = (call, form = original) => call({method: 'POST', path: endpoint, form});

    async function open(t, width = 1440, path = 'create?design=gather') {
        const call = fixture(t);
        const before = await call({path: base});
        const {context, unexpected, requests} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        });
        await page.goto(origin + base + '/pages/' + path + '#design');
        const editor = page.locator('.visual-editor[open]');
        const panel = editor.locator('.site-' + part + '-editor[open]');
        const frame = panel.frameLocator('[data-design-preview] iframe:visible');
        const opener = editor.locator('#visual-pages [data-site-' + part + ']');
        const ready = () => panel.locator('[data-design-preview][aria-busy=false] iframe:visible').waitFor();
        const launch = async () => {
            await editor.locator('[data-canvas-pages]:visible').press('Enter');
            await opener.press('Enter');
            await ready();
        };
        const save = async () => {
            await panel.locator('[data-design-save]:enabled').press('Enter');
            await panel.getByText({footer: /Footer saved/, header: /Header saved/, styles: /Site styles saved/}[part]).waitFor();
            await ready();
        };
        return {page, editor, panel, opener, frame, ready, save, launch, call, requests, before};
    }

    return {open, endpoint, original, send};
}
