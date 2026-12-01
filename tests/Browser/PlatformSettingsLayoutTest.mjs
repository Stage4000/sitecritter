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

for (const width of [390, 1280]) {
    test('platform settings are compact and keyboard-editable at ' + width + 'px', async t => {
        const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(() => browser.close());
        const page = await browser.newPage({viewport: {width, height: 900}, javaScriptEnabled: false});
        await page.setContent(render('owner'));
        assert.equal(await page.getByRole('navigation', {name: 'Platform settings sections'}).getByRole('link').count(), 4);
        const paths = ['stripe-payment-key','stripe-webhook-secret','namesilo-key','pixabay-key'];
        const section = page.getByRole('region', {name:'Integrations'});
        assert.equal(await section.locator('details').count(), 4);
        assert.equal(await section.locator('details[open]').count(), 0);
        for (let i = 0; i < paths.length; i++) {
            const details = section.locator('details').nth(i);
            const form = details.locator('form');
            assert.equal(await form.getAttribute('action'), '/admin/platform-settings/' + paths[i]);
            assert.equal(await form.locator('input[name="_csrf"]').getAttribute('value'), 'synthetic-settings-token');
            assert.equal(await form.locator('input[name="replacement"]').getAttribute('value'), null);
            assert.equal(await form.isVisible(), false);
            const summary = details.locator('summary');
            assert.ok(await summary.evaluate(el => el.getBoundingClientRect().height >= 44));
            await summary.focus();
            await page.keyboard.press('Enter');
            assert.equal(await form.isVisible(), true);
            assert.equal(await form.locator('input[name="current_password"]').getAttribute('autocomplete'), 'current-password');
            await summary.focus();
            await page.keyboard.press('Enter');
            assert.equal(await form.isVisible(), false);
        }
        assert.equal(await page.locator('form[action="/admin/platform-settings/namesilo-markup"]').count(), 1);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

        await page.setContent(render('delegate'));
        assert.equal(await page.getByRole('link', {name: 'Super Admin access', exact: true}).count(), 0);
        assert.equal(await page.locator('form[action="/admin/platform-settings/super-admins"]').count(), 0);
        assert.equal(await page.locator('form[action="/admin/platform-settings/pixabay-key"]').count(), 1);
        await page.setContent(render('unavailable'));
        assert.equal(await page.locator('form[action="/admin/platform-settings/namesilo-key"]').count(), 0);
        assert.equal(await page.getByText('Credential replacement is unavailable.').isVisible(), true);
    });
}
