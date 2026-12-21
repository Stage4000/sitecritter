import {fitPreview} from './builder-canvas-preview.js?v=3';
import {readLayout} from './design-layout-preview.js?v=4';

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
let selectedOffset;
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

function followScroll() {
    if (!sections) return;
    const view = frame.contentWindow;
    // Several short sections can share the last scroll position. Keep
    // the visitor’s explicit selection until they actually scroll away.
    if (view.scrollY === selectedOffset) return;
    selectedOffset = undefined;
    const end = view.scrollY + view.innerHeight >= frame.contentDocument.documentElement.scrollHeight - 2;
    const index = sections.findIndex(block => block.getBoundingClientRect().bottom > 8);
    highlight(end && view.scrollY > 0 ? sections.length - 1 : Math.max(0, index));
}

function show(index) {
    if (!sections?.[index]) return;
    const view = frame.contentWindow;
    const top = index ? sections[index].getBoundingClientRect().top + view.scrollY : 0;
    view.scrollTo({top, behavior: 'instant'});
    selectedOffset = view.scrollY;
    highlight(index);
}

function fit() {
    fitPreview(screen, width);
    show(current);
}
for (const [index, item] of outline.entries()) {
    jump.add(new Option(item.querySelector('span:last-child').textContent, index));
    item.addEventListener('click', () => show(index));
}
jump.addEventListener('change', () => show(jump.selectedIndex));
for (const button of sizes.querySelectorAll('button')) {
    button.addEventListener('click', () => {
        width = button.dataset.view;
        for (const choice of sizes.querySelectorAll('button')) {
            choice.setAttribute('aria-pressed', String(choice === button));
        }
        fit();
    });
}
if (window.ResizeObserver) new ResizeObserver(fit).observe(stage);
else window.addEventListener('resize', fit);

function failed() {
    clearTimeout(timeout);
    sections = null;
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
        frame.contentWindow.addEventListener('scroll', followScroll, {passive: true});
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
