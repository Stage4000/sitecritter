// Keep the native results and ordinary editor links on every browser.
if (window.HTMLDialogElement?.prototype.showModal && window.ResizeObserver
    && window.CSS?.supports('container-type: size')) {
    const button = document.querySelector('[data-design-shortcuts]');
    const panel = document.getElementById('builder-site-design');
    if (button && panel) {
        const toggle = show => {
            panel.hidden = !show;
            button.setAttribute('aria-expanded', String(show));
        };
        button.hidden = false;
        button.addEventListener('click', () => toggle(panel.hidden));
        const dismiss = event => {
            if (event.key === 'Escape' && !panel.hidden) {
                toggle(false);
                button.focus();
            }
        };
        button.addEventListener('keydown', dismiss);
        panel.addEventListener('keydown', dismiss);
        if (location.hash === '#builder-site-design') {
            toggle(true);
            button.focus();
        }
    }
    for (const control of document.querySelectorAll('.builder-words [data-find-on-page]')) control.hidden = false;
}

// A direct open in a new tab should reveal the named field inside Site tools,
// including on browsers that don't expand a details ancestor on fragment load.
if (document.querySelector('.builder-continue') && location.hash) {
    const field = document.getElementById(location.hash.slice(1));
    if (field?.matches('.builder-tools-panel #builder-site-settings[data-unsaved="false"] :is(input[type=text],input[type=email],textarea)')) {
        const panel = field.closest('.builder-tools-panel');
        panel.open = true;
        field.focus({preventScroll: true});
        field.scrollIntoView({block: 'center'});
    }
}
