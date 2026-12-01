import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const css = process.env.SETTINGS_BOOTSTRAP_CSS ? readFileSync(process.env.SETTINGS_BOOTSTRAP_CSS, 'utf8') : '';
const fixture = fileURLToPath(new URL('./platform-settings-fixture.php', import.meta.url));
const render = (role) => {
    const result = spawnSync(process.env.PHP_BINARY || 'php', [fixture, role], {encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stderr, '');
    return '<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><style>' + css + '</style>' + result.stdout;
};
const editableKeys = [
    ['stripe_payment_key', 'Stripe payment key'],
    ['stripe_webhook_secret', 'Stripe webhook signing secret'],
    ['namesilo_key', 'NameSilo API key'],
    ['pixabay_key', 'Pixabay API key'],
];
for (const width of [390, 1280]) {
    test('one settings form and one save confirmation at ' + width + 'px', async t => {
        const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(() => browser.close());
        const page = await browser.newPage({viewport: {width, height: 900}, javaScriptEnabled: false});
        await page.setContent(render('owner'));
        const form = page.getByRole('form', {name: 'Platform settings'});
        assert.equal(await form.count(), 1);
        assert.equal(await form.getAttribute('method'), 'post');
        assert.equal(await form.getAttribute('action'), '/admin/platform-settings/save');
        assert.equal(await form.locator('input[name="_csrf"]').getAttribute('value'), 'synthetic-settings-token');
        assert.equal(await form.getByLabel('Display name', {exact: true}).inputValue(), 'Synthetic Site');
        assert.equal(await form.getByLabel('NameSilo markup (%)').inputValue(), '12.50');
        assert.equal(await form.getByRole('button', {name: 'Save settings', exact: true}).count(), 1);
        for (const [name, label] of editableKeys) {
            const field = form.getByLabel(label, {exact: true});
            assert.equal(await field.getAttribute('name'), name);
            assert.equal(await field.getAttribute('type'), 'password');
            assert.equal(await field.getAttribute('value'), null);
            assert.equal(await field.inputValue(), '');
            assert.equal(await field.getAttribute('required'), null);
            assert.equal(await field.isVisible(), true);
        }
        const password = form.locator('input[name="current_password"]');
        assert.equal(await password.count(), 1);
        assert.equal(await password.getAttribute('autocomplete'), 'current-password');
        assert.equal(await password.getAttribute('required'), '');
        assert.equal(await password.inputValue(), '');
        const submitted = await form.evaluate(f => Array.from(new FormData(f).entries()));
        assert.deepEqual(submitted.filter(([name]) => name.endsWith('_key') || name.endsWith('_secret')), editableKeys.map(([name]) => [name,'']));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.equal(await page.locator('form[action="/admin/platform-settings/super-admins"]').count(), 1);
        assert.equal(await page.locator('form[action="/admin/platform-settings/super-admins"]').isVisible(), false);

        await page.setContent(render('delegate'));
        assert.equal(await page.locator('form[action="/admin/platform-settings/super-admins"]').count(), 0);
        assert.equal(await page.getByRole('form', {name: 'Platform settings'}).getByLabel('Pixabay API key', {exact: true}).count(), 1);
        await page.setContent(render('unavailable'));
        assert.equal(await page.locator('input[name="namesilo_key"]').count(), 0);
        assert.equal(await page.getByText('Credential replacement is unavailable.').isVisible(), true);
    });
}
