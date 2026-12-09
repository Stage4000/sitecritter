/**
 * Run the real browser save timeout with the browser clock paused.
 * Keep the request unresolved and advance the unchanged application timer
 * to both sides of its exact 30-second boundary.
 */
import assert from 'node:assert/strict';

export async function submitAtSaveDeadline(page, button, entered, pausedSelector) {
    await button.focus();
    await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1000));
    const paused = page.locator(pausedSelector);
    const aborted = page.waitForEvent('requestfailed', {
        predicate: request => request.method() === 'POST',
        timeout: 10000,
    });
    await page.keyboard.press('Enter');
    await entered;
    await page.clock.fastForward(29999);
    assert.equal(await paused.count(), 0, 'save remains pending one millisecond before the deadline');
    await page.clock.fastForward(1);
    await aborted;
    await paused.waitFor({ state: 'attached', timeout: 5000 });
    await page.clock.resume();
}
