import assert from 'node:assert/strict';

export async function exerciseDomainRates({page, origin, requests, problems}, width, scale, planId) {
    const path = `/admin/products/${planId}/renewal`;
    const amount = page.getByLabel('Annual renewal price (USD)');
    const action = name => page.getByRole('button', {name, exact: true});
    const step = async (target, status = 200) => {
        await target.focus();
        const [response] = await Promise.all([
            page.waitForNavigation({waitUntil: 'load'}),
            page.keyboard.press('Enter'),
        ]);
        assert.equal(response.status(), status);
        assert.equal(page.url(), origin + path);
    };
    const fit = async label => {
        await page.evaluate(size => document.documentElement.style.fontSize = size * 100 + '%', scale);
        const clipped = await page.evaluate(() => {
            const w = document.documentElement.clientWidth;
            const failures = document.documentElement.scrollWidth > w + 1 ? ['document'] : [];
            if (getComputedStyle(document.querySelector('.rate-pair')).display !== 'grid') failures.push('Pricing styles unavailable');
            for (const element of document.querySelectorAll('.rate-editor :is(a, h1, h2, dd, label, input, button)')) {
                const rect = element.getBoundingClientRect();
                if (rect.width && (rect.left < -1 || rect.right > w + 1 || element.scrollWidth > element.clientWidth + 1)) {
                    failures.push(element.tagName + ' ' + element.className);
                }
            }
            const confirmation = document.querySelector('.rate-confirm span');
            if (confirmation) {
                const words = document.createTreeWalker(confirmation, NodeFilter.SHOW_TEXT);
                while (words.nextNode()) {
                    for (const word of words.currentNode.textContent.matchAll(/\S+/g)) {
                        const range = document.createRange();
                        range.setStart(words.currentNode, word.index);
                        range.setEnd(words.currentNode, word.index + word[0].length);
                        if (range.getClientRects().length > 1) failures.push('Split confirmation word ' + word[0]);
                    }
                }
            }
            return failures;
        });
        assert.deepEqual(clipped, [], label + ' at ' + width + 'px ' + JSON.stringify(clipped));
        if (process.env.SC_ORDER_SHOTS) {
            await page.screenshot({fullPage: true, path: process.env.SC_ORDER_SHOTS + '/' + width + '-rate-' + label + '.png'});
        }
    };

    await page.goto(origin + '/admin/products');
    await step(page.getByRole('link', {name: /Manage renewal for Studio annual/}));
    await fit('open');
    const extension = page.getByLabel('Domain extension', {exact: true});
    if (width === 320) {
        await extension.fill('.Design');
        await amount.fill('28.755');
        await step(action('Review prices'), 422);
        assert.equal(await extension.inputValue(), '.Design');
        assert.equal(await amount.inputValue(), '28.755');
        assert.match(await page.locator('#rate-error').innerText(), /two decimal places/);
        await fit('error');
    } else {
        assert.equal(await extension.count(), 0);
        assert.match(await page.locator('.rate-summary').innerText(), /\.design/);
    }
    const price = (24 + width / 100).toFixed(2);
    await amount.fill(price);
    await step(action('Review prices'));
    const confirm = page.getByRole('checkbox', {name: /I reviewed/});
    assert.ok((await confirm.locator('..').innerText()).includes('$' + price + ' USD'));
    assert.match(await page.locator('.rate-summary').innerText(), /\$18\.99 USD/);
    await fit('review');
    await step(action('Change details'));
    assert.equal(await amount.inputValue(), price);
    await step(action('Review prices'));
    assert.equal(await confirm.isChecked(), false);
    await confirm.press('Space');
    await step(action('Save renewal price'));
    assert.equal(await amount.inputValue(), price);
    assert.match(await page.locator('.rate-summary').innerText(), /\.design/);
    assert.equal(requests.filter(([method, url, code]) => method === 'POST' && url === path && code === 303).length, 1);
    await fit('saved');
    assert.deepEqual(problems, []);
}
