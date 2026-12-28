<?php require __DIR__ . '/domain-delegation-style.php'; ?>
<section class="delegation" aria-labelledby="site-dns-nameservers">
    <h3 id="site-dns-nameservers" tabindex="-1">Delegation instructions</h3>
    <p>Check that your web and mail records are ready before switching. At your registrar, replace the existing nameservers with this complete list.</p>
    <div class="delegation-expected">
        <div class="delegation-row">
            <h4>Site nameservers</h4>
            <button type="button" data-copy-list hidden>Copy list</button>
        </div>
        <ol>
            <?php foreach ($service['dns_nameservers'] as $nameserver): ?>
                <li>
                    <code dir="ltr"><?= e((string) $nameserver) ?></code>
                    <button type="button" data-copy-server hidden>
                        <svg aria-hidden="true" fill="none" viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                            <rect x="8" y="8" width="12" height="13" rx="2"/><path d="M15 5V3H4v13h2"/>
                        </svg>
                        <span>Copy</span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ol>
        <p data-copy-feedback role="status"></p>
        <div data-manual-copy hidden>
            <label for="delegation-copy">Selected nameservers</label>
            <textarea id="delegation-copy" dir="ltr" rows="2" readonly></textarea>
        </div>
    </div>
    <details data-compare-servers hidden>
        <summary>Compare with my registrar</summary>
        <p id="delegation-help">Paste just the nameservers, one per line. This comparison stays in this tab. It does not look up DNS or change your settings.</p>
        <label for="delegation-observed">Nameservers at your registrar</label>
        <textarea id="delegation-observed" rows="3" dir="ltr" autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="delegation-help"></textarea>
        <div class="delegation-actions">
            <button type="button" data-compare>Compare lists</button>
            <button type="button" data-clear>Clear</button>
        </div>
        <div class="delegation-result" role="status" aria-atomic="true"></div>
    </details>
    <p>After saving at your registrar, allow time for changes to reach DNS. Return to your domain to run a delegation check when available.</p>
    <p>A successful check lets you review SSL setup. Comparing lists here never requests a certificate.</p>
    <div class="delegation-actions">
        <a href="#domains">Review connected domains <span aria-hidden="true">↓</span></a>
        <a href="#ssl">Go to HTTPS <span aria-hidden="true">↓</span></a>
    </div>
</section>
<script data-domain-delegation>
(() => {
    'use strict';
    const panel = document.currentScript.previousElementSibling;
    const find = selector => panel.querySelector(selector);
    const list = Array.from(panel.querySelectorAll('ol code'), code => code.textContent);
    const copyStatus = find('[data-copy-feedback]');
    const manual = find('[data-manual-copy]');
    const fallback = find('#delegation-copy');
    const compare = find('[data-compare-servers]');
    const input = find('#delegation-observed');
    const result = find('.delegation-result');
    const compareButton = find('[data-compare]');
    let copying = false;

    function enableCopy(button, value, label) {
        button.hidden = false;
        button.setAttribute('aria-label', label);
        button.addEventListener('click', async () => {
            if (copying) return;
            copying = true;
            manual.hidden = true;
            copyStatus.textContent = 'Copying…';
            try {
                await navigator.clipboard.writeText(value);
                copyStatus.textContent = button.hasAttribute('data-copy-list')
                    ? 'Nameserver list copied.' : value + ' copied.';
            } catch {
                const select = document.activeElement === button;
                fallback.value = value;
                manual.hidden = false;
                if (select) {
                    fallback.focus();
                    fallback.select();
                }
                copyStatus.textContent = select ? 'Use your device’s Copy command.' : 'Select and copy the text below.';
            } finally {
                copying = false;
            }
        });
    }

    // Compare whole hostnames only. Accept ASCII DNS labels with one
    // optional root dot. Never strip a URL down to a plausible match.
    function hostname(text) {
        if (!/^[a-zA-Z0-9.-]+$/.test(text)) return null;
        const name = text.toLowerCase().replace(/\.$/, '');
        const labels = name.split('.');
        if (name.length > 253 || labels.length < 2 || !/[a-z]/.test(labels.at(-1))) return null;
        return labels.every(label => /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(label)) ? name : null;
    }

    const expected = list.map(value => hostname(value.trim()));
    if (!expected.length || expected.includes(null) || new Set(expected).size !== expected.length) return;
    enableCopy(find('[data-copy-list]'), list.join('\n'), 'Copy list of expected nameservers');
    panel.querySelectorAll('[data-copy-server]').forEach((button, i) => enableCopy(button, list[i], 'Copy ' + list[i]));

    function reset() {
        result.replaceChildren();
        result.removeAttribute('data-outcome');
        input.removeAttribute('aria-invalid');
    }

    function report(outcome, summary, groups = []) {
        result.dataset.outcome = outcome;
        const title = document.createElement('strong');
        title.textContent = summary;
        result.append(title);
        for (const [heading, values] of groups) {
            if (!values.length) continue;
            const text = document.createElement('p');
            text.textContent = heading;
            const rows = document.createElement('ul');
            for (const value of values) {
                const row = document.createElement('li');
                row.textContent = value;
                rows.append(row);
            }
            result.append(text, rows);
        }
        if (outcome === 'invalid') input.setAttribute('aria-invalid', 'true');
        if (result.getBoundingClientRect().bottom > window.innerHeight) {
            compareButton.scrollIntoView({block: 'start'});
        }
    }

    function compareLists() {
        reset();
        // Check length here instead of maxlength, which can silently discard
        // an extra nameserver at the end of a long paste.
        if (input.value.length > 8192) return report('invalid', 'The list is too long. Paste only nameserver names.');
        const names = new Set();
        const repeats = new Set();
        for (const [index, line] of input.value.split('\n').entries()) {
            if (!line.trim()) continue;
            const name = hostname(line.trim());
            if (!name) return report('invalid', 'Check line ' + (index + 1) + '. Enter one hostname per line without a link, label or IP address.');
            if (names.has(name)) repeats.add(name);
            names.add(name);
        }
        if (!names.size) return report('invalid', 'Paste the nameservers shown at your registrar first.');
        const missing = expected.filter(name => !names.has(name));
        const extra = Array.from(names).filter(name => !expected.includes(name));
        if (!missing.length && !extra.length && !repeats.size) {
            report('same', 'The pasted names match. Run a delegation check to confirm what DNS returns.');
        } else {
            report('review', 'Review the pasted list.', [
                ['Missing from your list', missing],
                ['Not on the expected list', extra],
                ['Listed more than once', Array.from(repeats)],
            ]);
        }
    }

    compare.hidden = false;
    input.addEventListener('input', reset);
    compareButton.addEventListener('click', compareLists);
    function clear() {
        input.value = '';
        reset();
    }
    find('[data-clear]').addEventListener('click', () => { clear(); input.focus(); });
    window.addEventListener('pagehide', clear);
})();
</script>
