import assert from 'node:assert/strict';
import {test} from 'node:test';

export function registerMailReviewCases({browser, visit, unlock, downloadDraft}) {
    const local = async (t, width) => {
        const state = await visit(t, browser(), width, width < 400 ? 'dark' : 'light');
        const {page} = state;
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.locator('#reply').waitFor();
        return state;
    };
    const shot = async (page, name) => {
        const dir = process.env.SC_MAIL_REVIEW_SHOTS;
        if (dir) await page.screenshot({path: dir + '/' + name + '.png'});
    };
    for (const width of [320, 1440]) {
        test('Webmail review requires an explicit group choice and keeps a private reply separate at ' + width, async t => {
            const {page, requests} = await local(t, width);
            if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            const count = requests.length;
            const group = page.getByRole('button', {name: 'Reply all', exact: true});
            const modal = page.getByRole('dialog', {name: 'Review 3 recipients'});
            const body = page.locator('#body');
            const to = page.locator('#to');
            const copies = page.locator('#cc-rows input');
            await page.locator('#reply').press('Enter');
            await body.fill('For Nora alone.');
            await page.keyboard.press('Escape');
            await group.press('Enter');
            await modal.waitFor();
            assert.equal(await to.inputValue(), '');
            assert.equal(await copies.count(), 0);
            assert.deepEqual(await modal.locator('bdi').allTextContents(),
                ['nora@example.invalid', 'team@example.invalid', 'partners@example.invalid']);
            assert.doesNotMatch(await modal.innerText(), /office@|hidden-recipient|private-envelope|For Nora|photographs/);
            assert.ok(await modal.evaluate(node => node.contains(document.activeElement) &&
                node.scrollWidth <= node.clientWidth + 1 && node.getBoundingClientRect().right <= innerWidth + 1));
            await shot(page, 'review-' + width);
            await page.keyboard.press('Escape');
            await modal.waitFor({state: 'hidden'});
            assert.ok(await group.evaluate(el => el.matches(':focus')));
            assert.equal(await page.locator('#draft-audience').textContent(), '');
            await group.press('Enter');
            await modal.getByRole('button', {name:'Create group draft'}).press('Enter');
            assert.equal(await to.inputValue(), 'nora@example.invalid');
            assert.ok(await to.evaluate(el => el.matches(':focus')));
            assert.deepEqual(await copies.evaluateAll(rows => rows.map(row => row.value)),
                ['team@example.invalid', 'partners@example.invalid']);
            assert.equal(await body.inputValue(), '');
            assert.equal(await page.locator('#subject').inputValue(), 'Re: Courtyard photos · Final selection');
            assert.ok(await page.locator('#read-original').isHidden());
            await body.fill('For the group.');
            const file = await downloadDraft(page);
            assert.match(file, /\r\nTo: nora@example\.invalid\r\nCc: team@example\.invalid,\r\n partners@example\.invalid\r\n/);
            assert.doesNotMatch(file, /In-Reply-To:|References:|Bcc:|private-envelope|hidden-recipient/);
            assert.equal(Buffer.from(file.split('\r\n\r\n')[1], 'base64').toString(), 'For the group.');
            await page.keyboard.press('Escape');
            await page.locator('#reply').press('Enter');
            assert.equal(await body.inputValue(), 'For Nora alone.');
            assert.equal(await copies.count(), 0);
            const personal = await downloadDraft(page);
            assert.match(personal, /In-Reply-To: <note\.28@example\.invalid>/);
            assert.doesNotMatch(personal, /Cc:|team@|partners@/);
            assert.equal(requests.length, count);
        });
    }

    test('Webmail review forwards displayed text only, with an empty address and no attachment or thread', async t => {
        const {page, requests} = await local(t, 390);
        const count = requests.length;
        const original = await page.locator('#copy').textContent();
        const open = page.getByRole('button', {name: 'Forward text'});
        const dialog = page.getByRole('dialog', {name: 'Forward this text?'});
        await open.press('Enter');
        await dialog.getByRole('button', {name: 'Cancel'}).press('Enter');
        assert.ok(await page.locator('#drafts').isHidden());
        await open.press('Enter');
        await dialog.getByRole('button', {name: 'Create forwarding draft'}).press('Enter');
        assert.equal(await page.locator('#to').inputValue(), '');
        assert.equal(await page.locator('#cc-rows input').count(), 0);
        assert.equal(await page.locator('#subject').inputValue(), 'Fwd: Courtyard photos · Final selection');
        const text = await page.locator('#body').inputValue();
        assert.equal(text, '\n\n-------- Forwarded text --------\n' + original);
        await page.locator('#to').fill('reader@example.invalid');
        const file = await downloadDraft(page);
        assert.match(file, /To: reader@example\.invalid/);
        assert.doesNotMatch(file, /Cc:|In-Reply-To:|References:|Content-Disposition:|nora@|partners@|team@/);
        assert.equal(Buffer.from(file.split('\r\n\r\n')[1], 'base64').toString().replaceAll('\r\n', '\n'), text);
        assert.equal(requests.length, count);
    });

    test('Webmail review excludes self and duplicate addresses without guessing or silently dropping a recipient', async t => {
        const {page} = await visit(t, browser(), 390);
        await unlock(page);
        const open = async title => {
            await page.getByRole('button', {name: title}).press('Enter');
            await page.getByRole('heading', {name: title}).waitFor();
        };
        const group = page.locator('#group-reply');
        await open(/Edition 21/);
        await group.press('Enter');
        const list = page.locator('#draft-audience');
        await list.waitFor();
        assert.deepEqual(await list.locator('bdi').allTextContents(),
            ['studio@example.invalid', 'friend@example.invalid', 'desk@example.invalid']);
        await page.keyboard.press('Escape');
        for (const title of [/Edition 22/, /W{30}/, /Your winter catalog/]) {
            await page.locator('#close-letter').press('Enter');
            await open(title);
            assert.ok(await group.isHidden());
            assert.equal(await list.textContent(), '');
            assert.ok(await page.locator('#reply').isVisible(), 'A normal private reply remains available');
        }
    });

    test('Webmail review never guesses hidden recipients or copies partial text, and closes on lock', async t => {
        const {page} = await visit(t, browser(), 768);
        await page.clock.install();
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.locator('#reply').waitFor();
        const group = page.locator('#group-reply');
        for (const title of ['Your winter catalog', 'Order confirmation', 'Edition 19', 'Edition 18', 'Edition 20']) {
            await page.keyboard.press('Escape');
            await page.getByRole('button', {name: new RegExp(title + ',')}).press('Enter');
            await page.getByRole('heading', {name: title, exact: true}).waitFor();
            assert.ok(await group.isHidden());
            assert.equal(await page.locator('#draft-audience').textContent(), '');
        }
        assert.ok(await page.locator('#forward-text').isHidden());
        await page.keyboard.press('Escape');
        await page.locator('#letters button').first().press('Enter');
        await page.getByRole('heading', {name: 'Courtyard photos · Final selection', exact: true}).waitFor();
        await group.waitFor({state: 'visible'});
        await group.press('Enter');
        await page.locator('#draft-review[open]').waitFor();
        await page.clock.fastForward(601000);
        await page.getByText('Locked after 10 minutes of inactivity.', {exact:true}).waitFor();
        assert.equal(await page.locator('dialog[open]').count(), 0);
        assert.equal(await page.locator('#draft-audience').textContent(), '');
        assert.ok(await group.isHidden());
        assert.equal(await page.locator('#body').inputValue(), '');
    });
}
