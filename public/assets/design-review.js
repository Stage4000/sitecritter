import {fitPreview, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {readLayout} from './design-layout-preview.js?v=photo-stack-release-composed-20261230';

const find = selector => document.querySelector(selector);
const review = find('[data-review]');
const screen = find('.review-screen');
const stage = find('.review-stage');
const error = find('.review-error');
const retry = find('[data-retry-review]');
const jump = find('.review-jump select');
const outline = [...document.querySelectorAll('[data-review-section]')];
const sizes = find('.review-sizes');
const share = find('[data-design-review-link]');
const customize = find('[data-mix-design=review]');
const use = find('[data-use-sample]');
const next = find('.review-continue');
const guidance = find('#review-guidance');
const confirm = find('.review-confirm');
const title = find('h1').textContent;
const source = new URL(screen.querySelector('iframe').src);
const memory = 'sitecritter.start-design';
const value = use.dataset.useSample;

let width = 'fit';
let frame;
let sections;
let current = 0;
let pendingPick;
let timeout;

function readPick() {
    try {
        return sessionStorage.getItem(memory);
    } catch {
        return undefined;
    }
}

function choices(message) {
    const picked = readPick();
    const unavailable = picked === undefined;
    const kept = picked === value;
    use.hidden = kept || unavailable;
    next.hidden = !use.hidden;
    guidance.textContent = message || (unavailable
        ? 'Tab storage is off. Copy the link to reopen this layout later.'
        : kept ? 'Kept in this tab. Choose this layout in Builder when you start a page.'
        : 'Keep this sample in this tab for Builder. No saved pages will change.');
}

function keep(expected) {
    if (!sections) return;
    // The tab may have changed while the question was open, or while
    // navigating back to a cached review.
    if (readPick() !== expected) {
        choices('The design in this tab changed. Review your choice again.');
        return;
    }
    try {
        sessionStorage.setItem(memory, value);
        if (readPick() !== value) throw new Error();
    } catch {
        choices('This tab couldn’t keep the layout. Copy its link or try again.');
        return;
    }
    choices();
    next.focus();
}

use.addEventListener('click', () => {
    if (!sections) return;
    pendingPick = readPick();
    if (pendingPick === undefined || pendingPick === value) return choices();
    if (pendingPick === null) return keep(null);
    confirm.showModal();
});
find('[data-back]').addEventListener('click', () => confirm.close());
find('[data-replace]').addEventListener('click', () => {
    confirm.close();
    keep(pendingPick);
});
window.addEventListener('pageshow', event => {
    if (event.persisted && sections) choices();
});

function highlight(index) {
    if (index === current && outline[index].hasAttribute('aria-current')) return;
    outline[current].removeAttribute('aria-current');
    current = index;
    outline[current].setAttribute('aria-current', 'location');
    jump.selectedIndex = current;
    const list = outline[current].closest('ol');
    const item = outline[current].getBoundingClientRect();
    const bounds = list.getBoundingClientRect();
    if (item.top < bounds.top || item.bottom > bounds.bottom) {
        list.scrollTop += item.top - bounds.top - (bounds.height - item.height) / 2;
    }
}

// A section can be much taller on a phone. Track progress in that section
// instead of a page percentage. Remember the actual offset after clamping so
// a shorter pane can't scroll its partner back to a different section.
const compare = find('[data-compare-sizes]');
const controls = find('.review-comparison');
const phone = find('.review-phone');
const wideWidth = find('[data-sample-width=wide]');
const phoneWidth = find('[data-sample-width=phone]');
const sideButtons = controls.querySelectorAll('[data-screen-choice]');
let lastComparisonControl = null;
const visiblyRendered = control => control?.isConnected && control.getClientRects().length > 0;

document.addEventListener('focusin', event => {
    lastComparisonControl = controls.contains(event.target) ? event.target : null;
});
controls.addEventListener('focusout', event => {
    // A real move or explicit blur retires the old control. Chromium may
    // instead blur a control after a container query makes it disappear.
    if (event.relatedTarget || visiblyRendered(event.target)) lastComparisonControl = null;
});

function recoverComparisonFocus() {
    if (!twin || !document.hasFocus()) return;
    const active = document.activeElement;
    const previous = controls.contains(active) ? active
        : active === document.body ? lastComparisonControl : null;
    if (!previous || visiblyRendered(previous)) return;
    let replacement;
    if (previous === wideWidth || previous === phoneWidth) {
        replacement = [...sideButtons].find(button => button.dataset.screenChoice === previous.dataset.sampleWidth);
    } else if (previous.matches('[data-screen-choice]')) {
        replacement = previous.dataset.screenChoice === 'phone' ? phoneWidth : wideWidth;
    }
    (visiblyRendered(replacement) ? replacement : compare).focus({preventScroll: true});
}

const offsets = new WeakMap();
let mark = {index: 0, fraction: 0};
let twin, twinBlocks, deadline;

function bounds(nodes, index) {
    const top = index ? nodes[index].getBoundingClientRect().top : -nodes[0].ownerDocument.defaultView.scrollY;
    const end = nodes[index + 1]?.getBoundingClientRect().top ?? nodes[0].ownerDocument.body.getBoundingClientRect().bottom;
    return {top, height: Math.max(1, end - top)};
}

function align(nodes) {
    if (!nodes) return;
    const view = nodes[0].ownerDocument.defaultView;
    if (!view.innerWidth) return;
    const {top, height} = bounds(nodes, mark.index);
    view.scrollTo({top: view.scrollY + top + height * mark.fraction, behavior: 'instant'});
    offsets.set(view, view.scrollY);
}

function follow(nodes) {
    if (!nodes || !nodes[0].isConnected) return;
    const view = nodes[0].ownerDocument.defaultView;
    if (!view?.frameElement?.getClientRects().length || view.scrollY === offsets.get(view)) return;
    offsets.set(view, view.scrollY);
    const last = view.scrollY > 0 && view.scrollY + view.innerHeight >= view.document.documentElement.scrollHeight - 2;
    const index = last ? nodes.length - 1 : Math.max(0, nodes.findLastIndex(node => node.getBoundingClientRect().top <= 2));
    const {top, height} = bounds(nodes, index);
    mark = {index, fraction: last ? 1 : Math.min(1, Math.max(0, -top / height))};
    highlight(index);
    align(nodes === sections ? twinBlocks : sections);
}

function show(index) {
    if (!sections?.[index]) return;
    mark = {index, fraction: 0};
    align(sections);
    align(twinBlocks);
    highlight(index);
}

function fit() {
    if (screen.clientWidth) {
        fitPreview(screen, twin ? wideWidth.value : width);
        align(sections);
    }
    if (twin && phone.clientWidth) {
        fitPreview(phone, phoneWidth.value);
        align(twinBlocks);
    }
    recoverComparisonFocus();
}

function setSide(side) {
    stage.dataset.side = side;
    for (const button of sideButtons) button.setAttribute('aria-pressed', String(button.dataset.screenChoice === side));
    fit();
}

function standalone() {
    clearTimeout(deadline);
    delete stage.dataset.side;
    twinBlocks = twin = null;
    lastComparisonControl = null;
    controls.hidden = phone.hidden = true;
    phone.replaceChildren();
    phone.removeAttribute('aria-busy');
    frame.title = 'Sample website';
    compare.setAttribute('aria-pressed', 'false');
    for (const button of sizes.querySelectorAll('[data-view]')) {
        button.setAttribute('aria-pressed', String(width === button.dataset.view));
    }
    fit();
}

function compareSizes() {
    if (!sections) return;
    if (twin) return standalone();
    follow(sections);
    function unavailable() {
        standalone();
        guidance.textContent = 'Phone preview unavailable. Choose Compare to try again.';
        compare.focus();
    }
    // Reuse only the verified, read-only sample. Comparing never loads a
    // different revision, sends a layout choice or writes to tab storage.
    choices();
    const copy = previewFrame('Phone sample');
    const doc = frame.contentDocument;
    if (!doc || doc !== sections[0].ownerDocument || doc.querySelector('script,form,iframe,object,embed,a[href]')) {
        return unavailable();
    }
    copy.addEventListener('load', () => {
        if (twin !== copy || !copy.isConnected) return;
        const mirror = copy.contentDocument;
        if (mirror?.URL === 'about:blank') return;
        const blocks = [...(mirror?.querySelectorAll('body > main > [data-builder-block]') || [])];
        if (mirror?.URL !== 'about:srcdoc' || blocks.length !== sections.length ||
            blocks.some((node, i) => node.dataset.layout !== sections[i].dataset.layout
                || node.querySelector('h1,h2')?.textContent !== outline[i].lastElementChild.textContent)) return unavailable();
        clearTimeout(deadline);
        twinBlocks = blocks;
        copy.contentWindow.addEventListener('scroll', () => follow(blocks), {passive: true});
        phone.setAttribute('aria-busy', 'false');
        fit();
    });
    deadline = setTimeout(unavailable, 12000);
    copy.srcdoc = '<!doctype html>' + doc.documentElement.outerHTML;
    twin = copy;
    frame.title = 'Desktop sample';
    controls.hidden = phone.hidden = false;
    phone.setAttribute('aria-busy', 'true');
    phone.append(copy);
    for (const button of sizes.querySelectorAll('[data-view]')) button.setAttribute('aria-pressed', 'false');
    compare.setAttribute('aria-pressed', 'true');
    setSide(width === '390' ? 'phone' : 'wide');
}

for (const [index, item] of outline.entries()) {
    jump.add(new Option(item.querySelector('span:last-child').textContent, index));
    item.addEventListener('click', () => show(index));
}
jump.addEventListener('change', () => show(jump.selectedIndex));
for (const button of sizes.querySelectorAll('[data-view]')) {
    button.addEventListener('click', () => {
        width = button.dataset.view;
        standalone();
    });
}
for (const button of sideButtons) button.addEventListener('click', () => setSide(button.dataset.screenChoice));
for (const select of [wideWidth, phoneWidth]) select.addEventListener('change', fit);
compare.addEventListener('click', compareSizes);
if (window.ResizeObserver) new ResizeObserver(fit).observe(stage);
else window.addEventListener('resize', fit);

function failed() {
    clearTimeout(timeout);
    sections = null;
    standalone();
    if (confirm.open) confirm.close();
    review.removeAttribute('data-ready');
    screen.replaceChildren();
    screen.setAttribute('aria-busy', 'false');
    sizes.hidden = share.hidden = customize.hidden = use.hidden = next.hidden = jump.parentElement.hidden = true;
    for (const button of outline) button.disabled = true;
    guidance.textContent = 'Nothing has changed in this tab.';
    error.hidden = false;
}

function load(candidate, retrying = false) {
    frame = candidate;
    error.hidden = true;
    screen.setAttribute('aria-busy', 'true');
    timeout = setTimeout(failed, 15000);
    let verified = false;
    function loaded() {
        if (!candidate.isConnected || candidate !== frame) return;
        const doc = frame.contentDocument;
        if (doc?.URL === 'about:blank') return;
        if (verified && sections?.[0].ownerDocument === doc) return;
        sections = readLayout(frame, source, outline.map(item => item.dataset.reviewSection), title)?.blocks;
        if (!sections || sections.some((block, i) =>
            block.querySelector('h1, h2')?.textContent !== outline[i].lastElementChild.textContent)) return failed();
        clearTimeout(timeout);
        verified = true;
        screen.setAttribute('aria-busy', 'false');
        frame.contentWindow.addEventListener('scroll', () => follow(sections), {passive: true});
        for (const button of outline) button.disabled = false;
        sizes.hidden = jump.parentElement.hidden = false;
        if (window.HTMLDialogElement?.prototype.showModal && window.ResizeObserver) {
            share.dataset.designReviewLink = new URL(review.dataset.review, location.origin).href;
            customize.dataset.preview = source.href;
            share.hidden = customize.hidden = false;
            choices();
        }
        review.setAttribute('data-ready', '');
        fit();
        if (retrying) frame.focus();
    }
    frame.addEventListener('load', loaded);
    if (retrying) screen.replaceChildren(frame);
    else if (frame.contentDocument?.readyState === 'complete') loaded();
}
retry.addEventListener('click', () => load(frame.cloneNode(), true));
load(screen.querySelector('iframe'));
