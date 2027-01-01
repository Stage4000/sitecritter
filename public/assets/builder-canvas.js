import {canEditPreview, previewControls, protectedSelection} from './builder-canvas-preview-controls.js?v=photo-compare-composed-20270101';
import {bodyPhrases} from './builder-body-text.js?v=1';
import {createInsertButton, insertStyles} from './builder-canvas-position.js?v=1';
import {createCanvasTextEditor, canvasTextStyles} from './builder-canvas-text.js?v=inside-pages-writing-format-composed-20261230';
import {createInspector} from './builder-canvas-inspector.js?v=photo-contact-checked-20261231';
import {connectFormTest} from './builder-canvas-form-test.js?v=photo-compare-composed-20270101';
import {connectInquiries} from './builder-canvas-inquiries.js?v=photo-compare-composed-20270101';
import {contactControl} from './builder-canvas-contact.js?v=2';
import {bindFileDrop, canvasFileTarget, dropStyles} from './builder-canvas-file-drop.js?v=1';
import {createCanvasTools} from './builder-canvas-tools.js?v=protected-photos-20261231';
import {tryBlock} from './builder-canvas-try.js?v=photo-contact-checked-20261231';
import {createBlockMover} from './builder-canvas-move.js?v=3';
import {connectLocator, locateStyles} from './builder-canvas-locate.js?v=photo-contact-checked-20261231';
import {connectCanvasSelection} from './builder-canvas-selection.js?v=4';
import {createPageSettings} from './builder-canvas-page.js?v=12';
import {connectOrganizer} from './builder-canvas-organize.js?v=photo-contact-checked-20261231';
import {connectStyleMatch} from './builder-canvas-style-match.js?v=photo-contact-checked-20261231';
import {connectItemOrder} from './builder-canvas-item-order.js?v=photo-contact-checked-20261231';
import {connectPageFind} from './builder-canvas-find.js?v=photo-contact-checked-20261231';
import {textFields} from './builder-canvas-find-text.js?v=6';
import {revealMatch} from './builder-canvas-match.js?v=3';
import {createRenderer, previewFrame, fitPreview, localImages} from './builder-canvas-preview.js?v=photo-contact-checked-20261231';
import {connectPagePreview} from './builder-canvas-page-preview.js?v=photo-contact-checked-20261231';
import {connectSiteDesign} from './builder-canvas-site.js?v=protected-photos-20261231';
import {connectCanvasSave} from './builder-canvas-save.js?v=7';
import {connectMobileDock} from './builder-canvas-dock.js?v=1';
import {connectSectionCapture} from './builder-canvas-section-capture.js?v=1';
import {connectBlockSelection} from './builder-canvas-selection-list.js?v=photo-contact-checked-20261231';
import {connectBlockPlacement} from './builder-canvas-place.js?v=photo-contact-checked-20261231';
import {connectPageHistory} from './builder-canvas-history.js?v=photo-contact-checked-20261231';
import {sectionLinks} from './builder-canvas-section-links.js?v=3';
import {connectReleasePanel} from './builder-canvas-release.js?v=photo-compare-composed-20270101';
import {connectStarterText} from './builder-canvas-samples.js?v=photo-contact-checked-20261231';
import {connectImageReview} from './builder-canvas-image-review.js?v=photo-contact-checked-20261231';
import {connectButtonReview} from './builder-canvas-button-links.js?v=photo-contact-checked-20261231';
import {connectCanvasFinder} from './builder-canvas-finder.js?v=4';
import {browseLayouts} from './builder-canvas-layouts.js?v=photo-contact-checked-20261231';

// The page form owns all edits. The canvas is a disposable view, never a second
// draft. The full-page preview additionally shows the site's navigation.
export function openCanvas({form, list, payload, template, sameOriginImage, read, select, move, restoreHistory, recovery, library, layouts, mediaBindings, paragraphs, spacingSteps, rememberUpload, hasUploads, applyStyle, finish, compareHistory = false, reviewTarget = null, reviewPhoto = null, reviewTextLink = null, textTarget = null, siteTarget = null, reuse = null}) {
    const dialog = template.content.querySelector('dialog').cloneNode(true);
    // Firefox can speculatively fetch links inside nested templates, even on the
    // native page. Restore them inside the detached tools so only opening the
    // respective dialog requests its styles, in their original cascade order.
    for (const tool of dialog.querySelectorAll('template')) {
        for (const marker of tool.content.querySelectorAll('template[data-dialog-stylesheet]')) {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = marker.dataset.dialogStylesheet;
            marker.replaceWith(link);
        }
    }
    const find = selector => dialog.querySelector(selector);
    const picker = find('#visual-section');
    const fields = find('.visual-fields');
    const preview = find('[data-canvas-preview]');
    const status = find('[data-canvas-status]');
    const retry = find('[data-canvas-retry]');
    const undo = find('[data-canvas-undo]');
    const redo = find('[data-canvas-redo]');
    const up = find('[data-canvas-up]');
    const down = find('[data-canvas-down]');
    const add = find('[data-canvas-add]');
    const visibility = find('[data-canvas-visibility]');
    const copy = find('[data-canvas-duplicate]');
    const remove = find('[data-canvas-remove]');
    const devices = dialog.querySelectorAll('[data-device]');
    const lifetime = new AbortController();
    const {signal} = lifetime;
    const render = createRenderer(form, payload, sameOriginImage);
    connectMobileDock(dialog, signal);

    if (reviewTarget) {
        // A checked link identifies a block in one specific revision. Once
        // this tab saves a new revision, refresh should return to the editor
        // without reusing that position or changing the original review link.
        const entry = location.href;
        const revision = form.elements.namedItem('access_revision');
        const opened = revision?.value;
        form.addEventListener('builder:draft-saved', event => {
            if (location.href !== entry || !opened || revision.value === opened
                || revision.value !== String(event.detail?.revision)) return;
            window.history.replaceState(window.history.state, '', '#design');
        }, {signal, once: true});
    }

    let index = read().index;
    let card;
    let activeFrame;
    let activePhotos;
    let renderedStack;
    let mover;
    let insertion;
    let pendingFrame;
    let pending;
    let delay;
    let generation = 0;
    let chosenDevice;
    let size = 'fit';
    let changingStack = false;
    let moving = false;
    let deferredRefresh = false;
    // A pending render must never replace an active caret or a captured
    // pointer. An interrupted refresh is due even if the edit is cancelled.
    function protectInteraction(active) {
        if (signal.aborted) return;
        if (active && preview.getAttribute('aria-busy') === 'true') {
            cancelRefresh();
            deferredRefresh = true;
            preview.setAttribute('aria-busy', 'false');
        }
        if (!active && deferredRefresh) requestPreview();
    }
    function revealLink(entry) {
        if (Number.isInteger(entry)) {
            const link = fields.querySelectorAll('[data-edit-link]')[entry];
            if (link) inspector.reveal(link);
            return;
        }
        const input = fields.querySelector('.studio-body-field textarea');
        if (input) {
            inspector.reveal(input);
            input.setSelectionRange(entry.start, entry.end);
        }
    }
    function showButton(source, entry) {
        inspect(source);
        revealLink(entry);
        selection.sync(true);
    }
    const sections = sectionLinks({
        form, dialog, signal, payload, read, render, problem: recovery.problem,
        state: () => saving.snapshot(),
        showButton,
        apply(blocks, focus, entry) {
            changeStack(() => recovery.apply(blocks, focus));
            if (entry === undefined) {
                find('[data-address-open]').focus();
                return;
            }
            revealLink(entry);
        },
    });
    const inspector = createInspector(dialog, signal, form, mediaBindings, sections, {
        spacingSteps,
        current() {
            const {blocks, labels} = read();
            return blocks[index] && {style: blocks[index].style, label: labels[index]};
        },
        paste(style) { changeStack(() => applyStyle(style)); },
        paint(values) {
            const doc = activeFrame?.contentDocument;
            if (!doc || activeFrame.inert) return;
            const target = doc.querySelector('[data-canvas-block="' + index + '"][data-selected]');
            if (!target) return;
            for (const [i, edge] of ['top', 'bottom'].entries()) {
                const key = 'data-space-' + edge;
                if (values[i]) target.setAttribute(key, values[i]);
                else target.removeAttribute(key);
            }
            mover?.resize();
            insertion?.align();
        },
    }, {paragraphs, problem: recovery.problem});
    const selection = connectCanvasSelection({dialog, fields, frame: () => activeFrame, index: () => index, signal});
    const inline = createCanvasTextEditor({
        paragraphs,
        save: () => saving.save(),
        onActiveChange(active, dirty) {
            saving.editing(active && dirty);
            protectInteraction(active);
        },
    });
    const locator = connectLocator({
        dialog, fields, preview, picker, resize, signal, writable: inline.writable,
        protectedSelection: frame => protectedSelection(frame, (source, target) => {
            if (source !== activeFrame || source.inert || renderedStack !== payload.value || inline.active || moving ||
                picker.disabled || dialog.querySelector('dialog[open]')) return;
            const block = target.closest('[data-canvas-block]');
            const id = Number(block?.dataset.canvasBlock);
            if (!Number.isInteger(id) || !read().blocks[id]) return;
            showPage(false);
            if (index !== id) inspect(id, false);
            tools.hide();
            revealSetting(propertyFor(target));
        }),
        write(frame, block, target, control) {
            if (frame !== activeFrame || frame.inert || preview.getAttribute('aria-busy') !== 'false'
                || renderedStack !== payload.value || block.dataset.canvasBlock !== String(index)
                || !fields.contains(control) || !block.contains(target)) return null;
            // The locator already resolved the exact source field, including
            // its original item index. Do not synthesize a click in the frame.
            if (!inline.begin(target, block, control, insertion ? null : preview)) return null;
            return inline.editor;
        },
    });
    const saving = connectCanvasSave({
        form, dialog, payload, read, close, commit: inline.commit, signal,
        reviewInvalid() {
            // Only one contact form can be present. Its controls move from the
            // page form into the inspector and back as the selection changes.
            const selector = '.studio-question input[aria-invalid=true]';
            const invalid = fields.querySelector(selector) || list.querySelector(selector);
            if (!invalid) return false;
            const contact = read().blocks.findIndex(block => block.kind === 'form');
            if (contact < 0) return false;
            inspect(contact);
            inspector.reveal(invalid);
            return true;
        },
        missing(name) {
            tools.hide();
            showPage(true);
            pageSettings.report(name);
        },
    });
    const setup = find('[data-canvas-setup]');
    const sidebar = find('.visual-inspector');
    const sharedDesign = () => template.dataset.headerActive === 'true' || template.dataset.footerActive === 'true';
    const previewDocument = () => preview.getAttribute('aria-busy') === 'false' && !activeFrame?.inert
        ? activeFrame?.contentDocument : null;
    const pageSettings = createPageSettings({
        form, dialog, signal, previewDocument,
        revealAccent() {
            showPage(true, false);
            find('[data-visual-page] [data-accent-photo]').focus();
        },
        refresh: name => {
            if (name === 'title' || name === 'accent_color' || sharedDesign()) requestPreview();
        },
        back: () => { showPage(false); (picker.disabled ? add : picker).focus(); },
        advanced() {
            close();
            form.elements.namedItem('title').focus({preventScroll: true});
            form.querySelector('#builder-page-identity').scrollIntoView({block: 'center'});
        },
    });

    function showPage(open, focusTitle = true) {
        if ((sidebar.dataset.view === 'page') === open) return;
        setup.setAttribute('aria-pressed', String(open));
        sidebar.setAttribute('aria-label', open ? 'Page setup' : 'Block settings');
        if (open) {
            inline.commit();
            tools.hide();
            sidebar.dataset.view = 'page';
            pageSettings.open(focusTitle);
        } else {
            pageSettings.close();
            delete sidebar.dataset.view;
        }
    }

    function pickMatch(next, hit) {
        inspect(next);
        if (hit) {
            // Layers temporarily borrows the inspector's space on phones.
            // Refit before locating text in the restored, shorter viewport.
            resize();
            inspector.show('content');
            if (revealMatch(fields, inspector, hit)) {
                locator.showMatch(hit);
                return;
            }
        }
        picker.focus();
    }

    function onTry(entry, trigger, placement) {
        tryBlock({dialog, form, library, read, render, payload, signal, saving, problem: recovery.problem, entry, trigger, placement});
    }
    const tools = createCanvasTools({
        dialog, form, library, read, signal, payload, previewDocument, commit: inline.commit, onTry,
        setup() {
            if (sidebar.dataset.view === 'page') pageSettings.open();
            else showPage(true);
        },
        pick: pickMatch,
        reorder(from, to) {
            changeStack(() => move(from, to));
        },
        inserted() {
            rebuild(read().index);
            inspector.show('content');
            requestPreview(true);
            picker.focus();
        },
    });
    function prepare() {
        inline.commit();
        tools.hide();
        mover?.cancel();
    }
    const capture = connectSectionCapture({dialog, form, saving, signal, read});
    const openSavedSection = connectBlockSelection({dialog, form, library, read, render, payload, signal, saving, problem: recovery.problem});
    connectBlockPlacement({
        dialog, form, library, read, previewDocument, photos: () => activePhotos,
        payload, signal, saving, problem: recovery.problem, onTry,
    });
    const draftTools = {
        dialog, form, render, read, payload, signal, saving, prepare, recovery,
        select(next) {
            inspect(next);
            inspector.show('content');
            picker.focus();
        },
        apply(next, focus, panel = 'content', removed = []) {
            showPage(false);
            changeStack(() => recovery.apply(next, focus, removed));
            inspector.show(panel);
            picker.focus();
        },
    };
    connectFormTest(draftTools);
    const showInquiries = connectInquiries(draftTools, library.blockLimit);
    connectPageHistory(draftTools);
    const findOnPage = connectPageFind({...draftTools, select: pickMatch});
    connectOrganizer(draftTools, library.blockLimit, tools.matchingLayers);
    connectItemOrder(draftTools, inspector.focusItem);
    connectStyleMatch(draftTools, spacingSteps);
    const summarizeLinks = connectButtonReview(draftTools, {
        sections, showButton, saved: template.content.querySelector('[data-page-destinations]').content,
        publish: () => publish(),
    });
    const images = connectImageReview(draftTools, {
        sameOriginImage, rememberUpload, hasUploads, publish: () => publish(),
        showPhoto({index, entry, gallery}) {
            inspect(index);
            const group = entry === undefined ? fields : fields.querySelector('[data-editor-entry="' + entry + '"]');
            const tile = gallery === undefined ? null : group.querySelector('[data-visual-photo="' + gallery + '"]');
            tile?.click();
            inspector.reveal(tile || group?.querySelector('.studio-media-controls summary'));
            selection.sync(true);
        },
    });
    const starterText = connectStarterText(draftTools, library.samples(), () => publish());
    const publish = connectReleasePanel({
        form, dialog, saving, read, signal, prepare, select: draftTools.select,
        frame: previewDocument, summarizeLinks, summarizeImages: images.summarize, starterText,
        payload, textFields, pickMatch,
    });
    connectPagePreview({
        dialog, render, signal, prepare, publish, payload, read, device: () => chosenDevice,
        canvasFor: stack => stack === renderedStack && stack === payload.value ? previewDocument() : null,
        select: draftTools.select,
    });
    let revealSitePart;
    function showSiteAccent(color) {
        form.dataset.siteAccent = color;
        for (const container of [form, dialog]) {
            const note = container.querySelector('[data-site-color-note]');
            if (!note) continue;
            note.hidden = !color;
            note.querySelector('strong').textContent = color.toUpperCase();
        }
    }
    showSiteAccent(form.dataset.siteAccent || '');
    const editSite = connectSiteDesign({
        dialog, form, render, read, signal, commit: inline.commit, rememberUpload, sameOriginImage,
        saved(part, design) {
            if (part === 'styles') {
                showSiteAccent(design.source === 'site' ? design.color : '');
            } else {
                template.dataset[part + 'Active'] = String(design.layout !== 'original');
                revealSitePart = design.layout === 'original' ? null : part;
            }
            requestPreview(true);
        },
    });
    const finder = connectCanvasFinder({
        dialog, signal, read, payload, library, prepare, showPage, pick: pickMatch,
        commit: inline.commit, openLibrary: tools.openLibrary, previewDocument,
    });
    const browse = find('[data-browse-layouts]');
    browse.addEventListener('click', () => {
        inline.commit();
        tools.hide();
        mover?.cancel();
        const block = read().blocks[index];
        if (!block || block.draft) return;
        browseLayouts({
            dialog, render, signal, payload, index, block, size,
            choices: layouts.choices(block.kind),
            apply(next) {
                changeStack(() => layouts.replace(next));
                browse.focus();
            },
        });
    });

    function resize() {
        // Keep a full desktop layout on laptops. If the workspace shrinks,
        // return to readable text until the author chooses an explicit device.
        const available = preview.clientWidth;
        if (!available) return;
        const next = chosenDevice || (available >= 750 && available < 1200 ? '1200' : 'fit');
        if (next !== size) {
            size = next;
            devices.forEach(control => control.setAttribute('aria-pressed', String(control.dataset.device === size)));
        }
        find('[data-canvas-width]').textContent = fitPreview(preview, size);
    }

    function updateControls() {
        const state = read();
        const block = state.blocks[index];
        const count = state.blocks.length;
        capture?.(state);
        showInquiries(block, state.blocks);
        const option = picker.options[index];
        if (block && option && option.textContent !== state.labels[index]) option.textContent = state.labels[index];
        find('[data-block-count]').textContent = count ? (index + 1) + ' / ' + count : '0 / 30';
        undo.disabled = !state.undo;
        redo.disabled = !state.redo;
        up.disabled = !index;
        down.disabled = index >= count - 1;
        add.disabled = count >= library.blockLimit;
        dialog.querySelectorAll('[data-canvas-review]').forEach(button => { button.disabled = !count; });
        add.title = add.disabled ? 'A page can have up to ' + library.blockLimit + ' blocks' : 'Add a block before or after this one';
        find('[data-canvas-layers]').disabled = !count;
        copy.disabled = !card || card.querySelector('[data-block-action="duplicate"]').disabled;
        browse.hidden = !block || block.draft;
        find('[data-match-open]').hidden = count < 2 || !block || block.draft;
        remove.disabled = !card;
        visibility.disabled = !card?.querySelector('[data-block-action="visibility"]');
        visibility.title = block?.draft ? 'Include selected block in next publish' : 'Keep selected block in draft only';
        visibility.setAttribute('aria-label', visibility.title);
        visibility.setAttribute('aria-pressed', String(Boolean(block?.draft)));
        tools.update();
        inspector.syncFields();
        images.sync(index, block, fields);
        sections.sync(block);
    }

    // An incomplete section has no public HTML. Mark only the selected gap,
    // in source order, without inventing a sample block or altering the draft.
    function guideFor(doc, block) {
        const help = {
            faq: 'Add a question and its answer.',
            facts: 'Enter a value and a label for the first fact.',
            process: 'Give the first step a heading and a description.',
            cards: 'Give the first card a heading and a description.',
            testimonials: 'Enter a quote and the name of the person who said it.',
            pricing: 'Name the first package and add its price.',
            gallery: 'Choose a photo for this gallery.',
            features: 'Add your highlights, one per line.',
            form: 'Turn on “Show this contact form” in Content.',
        };
        const guide = doc.createElement('button');
        guide.type = 'button';
        guide.inert = !insertion;
        guide.tabIndex = -1;
        guide.dataset.canvasGuide = '';
        const title = doc.createElement('strong');
        title.textContent = block.type + ' · ' + (block.draft ? 'Draft only' : 'Set up this block');
        const detail = block.draft ? 'This block stays off the published page. Edit its content or change its visibility.'
            : help[block.kind] || 'Add a heading or text to see your content here.';
        guide.append(title, detail);
        const main = doc.querySelector('main');
        const next = [...main.querySelectorAll(':scope > [data-canvas-block]')]
            .find(node => Number(node.dataset.canvasBlock) > index);
        main.insertBefore(guide, next || null);
        return guide;
    }

    function photoSummary() {
        return [...fields.querySelectorAll('.studio-media-controls > summary')]
            .find(control => !control.closest('[data-editor-entry][hidden]'));
    }

    function revealSetting(control) {
        inspector.reveal(control);
        if (control?.matches('.studio-media-controls[open] > summary')) {
            // Opening the picker can leave its thumbnail outside the mobile
            // scrollport. Resolve this selected image so its status is accurate.
            const thumbnail = control.closest('.photo-single')?.querySelector('.studio-images img');
            if (thumbnail && !thumbnail.complete) thumbnail.loading = 'eager';
            control.parentElement.scrollIntoView({block: 'start'});
        }
    }

    const fallback = previewControls({
        preview,
        choose(delta) {
            const next = index + delta;
            if (!insertion && read().blocks[next]) inspect(next);
        },
        write() {
            if (insertion || !previewDocument() || renderedStack !== payload.value) return;
            showPage(false);
            tools.hide();
            inspector.pickText(locator);
        },
        photo() {
            if (insertion || !read().blocks[index]) return;
            showPage(false);
            tools.hide();
            inspector.show('content');
            revealSetting(photoSummary());
        },
        edit() {
            const block = read().blocks[index];
            if (insertion || !block) return;
            showPage(false);
            tools.hide();
            inspector.startBlock(block);
        },
    });

    function selectInPreview(scroll) {
        const doc = activeFrame?.contentDocument;
        if (!doc || activeFrame.inert) return;
        doc.querySelector('[data-canvas-guide]')?.remove();
        doc.querySelector('[data-selected]')?.removeAttribute('data-selected');
        const target = doc.querySelector('[data-canvas-block="' + index + '"]');
        const block = read().blocks[index];
        if (!block) return;
        target?.setAttribute('data-selected', '');
        const selected = target || guideFor(doc, block);
        if (scroll && !index && doc.querySelector('body > header.sc-header')) activeFrame.contentWindow.scrollTo(0, 0);
        else if (scroll) selected.scrollIntoView({block: 'start'});
        insertion?.align();
        mover?.sync();
        inspector.paintSelection(target);
        selection.sync();
        locator.track(activeFrame, selected, Boolean(insertion));
        if (insertion) fallback.hide();
        else fallback.show(index, read().blocks, Boolean(photoSummary()), inspector.canPickText(locator));
        if (!retry.hidden || preview.getAttribute('aria-busy') === 'true') return;
        const acceptsPhoto = ['hero', 'content', 'cards', 'testimonials', 'gallery'].includes(block.kind);
        const hint = !insertion ? 'Preview only. Select text or a photo to find its settings, or use the controls below.'
            : acceptsPhoto && matchMedia('(pointer:fine)').matches
            ? 'Click text to edit. Drop a photo to preview it.'
            : 'Select text to edit. Use settings for other changes.';
        status.toggleAttribute('data-edit-hint', Boolean(target));
        status.textContent = target ? hint
            : block.draft ? 'Draft only. This block won’t be published.'
            : 'Complete this block in Content.';
    }

    function inspect(next, scroll = true) {
        inline.commit();
        tools.hide();
        showPage(false);
        // Discard any transient spacing on the old selection before changing index.
        inspector.release();
        index = next;
        select(index);
        picker.value = String(index);
        card = read().blocks.length ? list.children[index] : null;
        inspector.display(card);
        updateControls();
        selectInPreview(scroll);
    }

    function rebuild(next) {
        const {labels} = read();
        picker.replaceChildren(...labels.map((label, i) => new Option(label, String(i))));
        picker.disabled = !labels.length;
        if (picker.disabled) picker.add(new Option('No blocks yet', '0'));
        inspect(Math.max(0, Math.min(next, labels.length - 1)));
    }

    function cancelRefresh() {
        generation++;
        clearTimeout(delay);
        pending?.abort();
        pendingFrame?.remove();
        pendingFrame = null;
    }

    function close() {
        if (signal.aborted) return;
        inline.commit();
        tools.hide();
        lifetime.abort();
        cancelRefresh();
        observer.disconnect();
        disposeFrame();
        inspector.release();
        dialog.close();
        dialog.remove();
        finish(index);
    }

    function failed(message, canRetry = true) {
        preview.setAttribute('aria-busy', 'false');
        retry.hidden = !canRetry;
        disposeFrame();
        status.removeAttribute('data-edit-hint');
        status.textContent = message;
    }

    function entryControl(target) {
        // Incomplete items don't render, so the element's visual position is
        // not necessarily its position among the editor's inputs.
        const entry = target.closest('.builder-entry, .builder-price-card, .builder-fact-list li, .builder-faq-entries details');
        if (!entry) return null;
        const marker = entry.matches('[data-canvas-entry]') ? entry : entry.querySelector('[data-canvas-entry]');
        const position = marker?.dataset.canvasEntry;
        if (!position || !/^\d+$/.test(position)) return null;
        const group = fields.querySelector('[data-editor-entry="' + position + '"]');
        if (!group) return null;
        if (target.closest('img, .canvas-image-note')) return group.querySelector('.studio-media-controls summary');
        const properties = [
            ['.builder-entry-action, .builder-price-action', 'button'],
            ['.builder-price-value', 'price'],
            ['.builder-price-unit', 'unit'],
            ['.builder-price-badge', 'badge'],
            ['.builder-price-features', 'features'],
            ['.builder-faq-entries .content-copy', 'answer'],
            ['.content-copy', 'body'],
            ['figcaption span', 'role'],
            ['figcaption', 'name'],
            ['.builder-fact-list span', 'label'],
        ];
        const field = properties.find(([selector]) => target.closest(selector))?.[1];
        return group.querySelector('[data-entry-property="' + field + '"]') ?? group.querySelector('[data-entry-property]');
    }

    function propertyFor(target) {
        let control = entryControl(target);
        if (!control && target.closest('.gallery-card')) {
            const photos = target.closest('.gallery-grid')?.querySelectorAll('.gallery-card');
            if (photos) {
                const position = Array.from(photos).indexOf(target.closest('.gallery-card'));
                control = fields.querySelectorAll('[data-visual-photo]')[position];
                if (control && target.closest('.gallery-caption')) {
                    control.click();
                    control = fields.querySelector('[data-photo-caption] input');
                }
            }
        }
        if (!control) {
            if (target.closest('img, .hero-image, .canvas-image-note')) {
                control = fields.querySelector('.studio-media-controls summary');
            } else if (target.closest('.button')) {
                control = fields.querySelector('.studio-link-field input');
            } else if (target.closest('.lead')) {
                control = fields.querySelector('.studio-subheading-field input');
            } else if (target.closest('.content-copy, .feature-list')) {
                control = fields.querySelector('.studio-body-field textarea, .studio-copy > .studio-field textarea');
            }
        }
        control ??= fields.querySelector('.studio-heading-field input');
        return control;
    }

    function bindPreview(frame, doc) {
        const insert = createInsertButton(frame, add);
        bindFileDrop(doc, target => {
            if (frame !== activeFrame || frame.inert || moving) return null;
            const guide = target.closest('[data-canvas-guide]');
            if (guide && read().blocks[index]?.kind === 'gallery') {
                return {index, element: guide, message: 'Drop to add a gallery photo'};
            }
            return canvasFileTarget(target, read().blocks);
        }, ({index: next, item, photo}, files) => {
            inline.commit();
            if (next !== index) inspect(next, false);
            else {
                tools.hide();
                showPage(false);
            }
            inspector.show('content');
            const entry = item === undefined ? fields : fields.querySelector('[data-editor-entry="' + item + '"]');
            const media = entry?.querySelector('.studio-media');
            if (!media) return;
            inspector.reveal(media.querySelector('.studio-media-controls summary'));
            inspector.drop(media, files, photo);
        });
        // The preview label points back to the inspector. Moving focus into
        // the frame first can leave Firefox there if the setting already
        // had focus. Keep it in place until the click selects the setting.
        doc.addEventListener('mousedown', event => {
            if (event.button !== 0 || frame !== activeFrame || frame.inert) return;
            if (event.target.closest?.('.contact-form label') && contactControl(event, fields) === document.activeElement) {
                event.preventDefault();
            }
            // Firefox can leave focus inside the frame when a repeated photo
            // click targets the same disclosure. Keep the current inspector focus.
            if (event.target.closest?.('img, .hero-image, .canvas-image-note')
                && document.activeElement?.matches('.studio-media-controls > summary')) {
                event.preventDefault();
            }
        });
        doc.addEventListener('click', event => {
            if (event.defaultPrevented || event.target.closest('[data-canvas-text], [data-canvas-move], [data-canvas-action]')) return;
            event.preventDefault();
            if (frame !== activeFrame || frame.inert) return;
            inline.commit();
            const part = event.target.closest('body > header.sc-header,body > footer.sc-footer')?.localName;
            if (part) {
                const shortcut = find('.visual-site-action[data-site-' + part + ']');
                editSite?.(part, shortcut?.getClientRects().length ? shortcut : find('[data-canvas-pages]'));
                return;
            }
            if (event.target === insert.button) { tools.openLibrary(); return; }
            if (event.target.closest('[data-canvas-guide]')) {
                showPage(false);
                tools.hide();
                inspector.startBlock(read().blocks[index]);
                return;
            }
            const target = event.target.closest('[data-canvas-block]');
            if (!target) return;
            const question = event.target.closest('.builder-faq-entries summary');
            if (question) question.parentElement.open = !question.parentElement.open;
            const id = Number(target.dataset.canvasBlock);
            if (!Number.isInteger(id) || id < 0 || id >= read().blocks.length) return;
            showPage(false);
            if (index !== id) inspect(id, false);
            tools.hide();
            const control = contactControl(event, fields) || propertyFor(event.target);
            inspector.show('content');
            if (!control || !inline.begin(event.target, target, control)) revealSetting(control);
        });
        doc.addEventListener('keydown', event => {
            if (event.defaultPrevented || event.target.closest('[data-canvas-text], [data-canvas-move]')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                cancelAction();
            } else shortcuts(event);
        });
        return insert;
    }

    function display(html, version, scroll, stack, photos) {
        const frame = previewFrame('Editable block preview');
        frame.tabIndex = -1;
        frame.style.visibility = 'hidden';
        pendingFrame = frame;
        frame.addEventListener('load', () => {
            if (version !== generation) return;
            const doc = frame.contentDocument;
            if (!doc?.querySelector('main')) {
                frame.remove();
                failed('Preview unavailable. Your edits are still in the page.');
                return;
            }
            const interactive = canEditPreview(doc);
            if (!interactive) frame.title = 'Block preview';
            const style = doc.createElement('style');
            style.textContent = [
                ...(interactive ? [
                    '[data-canvas-block] a { cursor: inherit }',
                    'body > :is(header.sc-header,footer.sc-footer), body > :is(header.sc-header,footer.sc-footer) * { cursor: pointer }',
                    'body > :is(header.sc-header,footer.sc-footer):hover { outline: 2px dashed #b51b34; outline-offset: -3px }',
                    '[data-canvas-block]:not([data-selected]):hover { outline: 2px dashed #b51b34; outline-offset: -3px }',
                    insertStyles, dropStyles, canvasTextStyles,
                ] : [
                    '[data-canvas-pick] { cursor: pointer }',
                    '@media (hover: hover) { [data-canvas-pick]:hover { outline: 2px dashed #b51b34; outline-offset: -2px } }',
                ]),
                '.canvas-image-note { display: grid; place-items:center; text-align:center; padding:1rem; min-height:7rem; background:#f1ecea; color:#372f31; border:1px dashed currentColor; border-radius:1rem; font:600 .95rem/1.4 system-ui }',
                '.canvas-image-hint { min-height: 44px; padding: .55rem; margin-block: .35rem; font-size: .875rem }',
                '[data-canvas-block][data-selected] { outline: 2px solid #c32440; outline-offset: -2px; box-shadow: inset 0 0 0 3px #fff }',
                '[data-canvas-guide] { box-sizing:border-box; display:grid; place-content:center; gap:.4rem; width:calc(100% - 2rem); margin:1rem; min-height:10rem; padding:1rem; border:2px dashed #bb1834; border-radius:.75rem; background:#fff6f7; color:#5a3842; cursor:pointer; font:400 .95rem/1.45 system-ui; text-align:center; overflow-wrap:anywhere }',
                '[data-canvas-guide] strong { color:#a11530; font:650 1rem/1.35 system-ui }',
                locateStyles,
            ].join('\n');
            doc.head.append(style);
            localImages(doc, photos);
            doc.querySelectorAll('button, input, textarea, select').forEach(el => { el.inert = true; });
            doc.querySelectorAll('summary').forEach(el => { el.tabIndex = -1; });
            doc.querySelectorAll('a, form').forEach(el => {
                el.removeAttribute('href');
                el.removeAttribute('action');
            });
            const insert = interactive ? bindPreview(frame, doc) : null;
            if (!scroll && activeFrame) {
                for (const question of activeFrame.contentDocument.querySelectorAll('details[open] summary[data-canvas-entry]')) {
                    const block = question.closest('[data-canvas-block]').dataset.canvasBlock;
                    const current = doc.querySelector('[data-canvas-block="' + block + '"] summary[data-canvas-entry="' + question.dataset.canvasEntry + '"]');
                    if (current) current.parentElement.open = true;
                }
            }
            const previousY = activeFrame?.contentWindow.scrollY ?? 0;
            disposeFrame();
            activeFrame = frame;
            activePhotos = photos;
            renderedStack = stack;
            insertion = insert;
            pendingFrame = null;
            frame.style.visibility = '';
            mover = interactive ? createBlockMover({
                frame, read, duplicate: copy,
                design() {
                    inline.commit();
                    tools.hide();
                    showPage(false);
                    inspector.show('design');
                    find('[data-panel=design]').focus();
                },
                insertBefore() {
                    tools.hide();
                    tools.openLibrary('before');
                },
                onActiveChange(active) {
                    moving = active;
                    protectInteraction(active);
                },
                reorder(from, to) {
                    if (frame !== activeFrame || frame.inert || from !== index) return;
                    changeStack(() => move(from, to));
                },
            }) : null;
            if (!scroll) frame.contentWindow.scrollTo(0, previousY);
            preview.setAttribute('aria-busy', 'false');
            selectInPreview(scroll);
            if (revealSitePart) {
                const target = doc.querySelector('body > ' + revealSitePart);
                if (target) frame.contentWindow.scrollTo(0, target.offsetTop);
                revealSitePart = null;
            }
        }, {once: true});
        frame.srcdoc = html;
        preview.append(frame);
    }

    async function refresh(version, scroll) {
        const abort = new AbortController();
        pending = abort;
        const timeout = setTimeout(() => abort.abort(), 12000);
        try {
            const view = sharedDesign() ? 'editor' : 'blocks';
            const stack = payload.value;
            const {issue, html, photos} = await render(abort.signal, {view, blocks: stack});
            if (version !== generation) return;
            if (issue) failed(issue, false);
            else display(html, version, scroll, stack, photos);
        } catch {
            if (version === generation) failed('Preview unavailable. Your edits are still in the page.');
        } finally {
            clearTimeout(timeout);
        }
    }

    function disposeFrame() {
        fallback.hide();
        if (!activeFrame) return;
        activeFrame.dispatchEvent(new Event('canvas-dispose'));
        activeFrame.remove();
        activeFrame = null;
        activePhotos = null;
        renderedStack = null;
        mover = null;
        insertion = null;
    }

    function requestPreview(immediate = false) {
        if (immediate) mover?.cancel();
        cancelRefresh();
        if (inline.active || moving) {
            deferredRefresh = true;
            return;
        }
        deferredRefresh = false;
        status.removeAttribute('data-edit-hint');
        retry.hidden = true;
        const empty = !read().blocks.length;
        find('.visual-blank').hidden = !empty;
        preview.hidden = empty;
        if (empty) {
            revealSitePart = null;
            disposeFrame();
            preview.setAttribute('aria-busy', 'false');
            status.textContent = 'Empty page';
            find('[data-canvas-width]').textContent = '';
            return;
        }
        // After reordering, positions in the old document no longer identify
        // the same blocks. Do not accept selection from that old document.
        if (immediate && activeFrame) activeFrame.inert = true;
        resize();
        preview.setAttribute('aria-busy', 'true');
        status.textContent = activeFrame ? 'Updating preview…' : 'Preparing preview…';
        const version = generation;
        if (immediate) refresh(version, true);
        else delay = setTimeout(() => refresh(version, !activeFrame), 420);
    }

    function changeStack(action) {
        inline.commit();
        tools.hide();
        inspector.release();
        changingStack = true;
        try {
            action();
        } finally {
            changingStack = false;
            rebuild(read().index);
        }
        requestPreview(true);
        if (!card) add.focus();
        else if (dialog.querySelector(':focus')?.disabled || !dialog.querySelector(':focus')) picker.focus();
    }

    function step(direction) {
        if (!(direction > 0 ? redo : undo).disabled) changeStack(() => restoreHistory(direction));
    }

    function shortcuts(event) {
        if (event.defaultPrevented || event.isComposing) return;
        // Browsers can make repeated dialog cancel events non-cancelable.
        // Dismiss the active drawer before Escape reaches the outer dialog.
        if (event.key === 'Escape' && event.target.closest('dialog') === dialog
            && (tools.open || sidebar.dataset.view === 'page')) {
            event.preventDefault();
            cancelAction();
            return;
        }
        if (event.altKey || !(event.ctrlKey || event.metaKey)) return;
        const key = event.key.toLowerCase();
        if (key === 'k' && !event.shiftKey && !event.repeat && !event.target.isContentEditable
            && (event.target.closest('dialog') === dialog || event.target.ownerDocument === previewDocument())) {
            event.preventDefault();
            finder();
        } else if (key === 's') {
            event.preventDefault();
            event.stopPropagation();
            saving.save();
        } else if ((event.target === picker || !event.target.closest('input,textarea,select,[contenteditable]'))
            && (key === 'z' || key === 'y')) {
            event.preventDefault();
            step(key === 'y' || event.shiftKey ? 1 : -1);
        }
    }

    dialog.classList.toggle('visual-no-links', form.elements.namedItem('access_visibility')?.value === 'members');
    dialog.style.setProperty('--site-accent', form.elements.namedItem('accent_color').value);
    find('[data-canvas-page]').textContent = form.elements.namedItem('title').value.trim() || 'Untitled page';
    setup.addEventListener('click', () => showPage(sidebar.dataset.view !== 'page'));
    picker.addEventListener('change', () => inspect(Number(picker.value)));
    up.addEventListener('click', () => changeStack(() => move(index, index - 1)));
    down.addEventListener('click', () => changeStack(() => move(index, index + 1)));
    for (const [button, name] of [[copy, 'duplicate'], [visibility, 'visibility'], [remove, 'remove']]) {
        button.addEventListener('click', () => {
            // Reuse the original command with its per-type restrictions, history
            // and focus target instead of implementing a parallel editing model.
            const action = card?.querySelector('[data-block-action="' + name + '"]');
            if (action && !action.disabled) changeStack(() => action.click());
        });
    }
    undo.addEventListener('click', () => step(-1));
    redo.addEventListener('click', () => step(1));
    retry.addEventListener('click', () => requestPreview(true));
    find('[data-canvas-done]').addEventListener('click', close);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (event.cancelable) cancelAction();
        else close();
    });
    function cancelAction() {
        if (inline.active) inline.cancel();
        else if (tools.open) tools.hide();
        else if (sidebar.dataset.view === 'page') {
            showPage(false);
            setup.focus();
        } else close();
    }
    dialog.addEventListener('keydown', shortcuts);
    devices.forEach(button => button.addEventListener('click', () => {
        inline.commit();
        tools.hide();
        chosenDevice = button.dataset.device;
        resize();
        selectInPreview(true);
    }));
    const observer = new ResizeObserver(resize);
    document.body.append(dialog);
    try {
        dialog.showModal();
        rebuild(index);
        resize();
        observer.observe(preview);
        window.addEventListener('beforeunload', event => {
            if (!inline.dirty) return;
            event.preventDefault();
            event.returnValue = '';
        }, {signal});
        form.addEventListener('builder:block-change', event => {
            // Insertions replace the source cards immediately after this event.
            // The picker owns reselecting the inserted block once those exist.
            if (changingStack || read().blocks.length !== picker.options.length || picker.disabled) return;
            updateControls();
            // Entries use source indices too. After moving a card, the previous
            // frame would send a click to another card until the next response.
            requestPreview(event.detail?.entriesChanged === true);
        }, {signal});
        requestPreview(true);
        // Use the actual page setup opener so closing the dialog returns to
        // its keyboard control, including on phones with a collapsed dock.
        const siteOpener = siteTarget && find('[data-visual-page] [data-site-' + siteTarget + ']');
        if (reuse && openSavedSection && !add.disabled) {
            tools.openLibrary();
            openSavedSection(reuse);
        } else if (siteOpener && !compareHistory) {
            showPage(true, false);
            siteOpener.focus();
            siteOpener.click();
        } else if (picker.disabled) {
            // Put useful settings in the empty inspector without opening the
            // phone keyboard before the owner has chosen a starting point.
            if (form.dataset.pageId === '0') showPage(true, false);
            add.focus();
        } else if (reviewTarget === 'find' && textTarget) {
            // Resolve against the editor's typed fields, never use URL data as
            // a selector. An unavailable control falls back to the block picker.
            const {path, start, end, options} = textTarget;
            const field = textFields(JSON.parse(payload.value)).find(entry =>
                entry.index === index && !entry.draft && !entry.description && entry.path.join('.') === path);
            if (!field || start >= end || end > field.value.length || end - start > 240) {
                picker.focus();
            } else if (options && findOnPage) {
                // Derive the phrase from this pinned revision. There is no
                // replacement or write request in a search link.
                picker.focus();
                findOnPage(field.value.slice(start, end), {sensitive: options[0] === '1', whole: options[1] === '1'});
            } else {
                pickMatch(index, {field, start, end});
            }
        } else if (reviewTarget === 'samples') {
            // The stage shortcut is temporarily hidden while the first
            // preview loads. Use the persistent Page setup control instead.
            const opener = dialog.querySelector('[data-sample-open="setup"]');
            if (!opener.hidden && !compareHistory) {
                showPage(true, false);
                opener.focus();
                opener.click();
            } else {
                picker.focus();
            }
        } else if (reviewTarget === 'review') {
            picker.focus();
            if (reviewPhoto && !compareHistory && reviewPhoto.block === read().index) {
                images.openLocation(reviewPhoto);
            }
        } else if (reviewTarget === 'link' && reviewTextLink) {
            const index = read().index;
            const blocks = JSON.parse(payload.value);
            const field = textFields(blocks).find(item => item.index === index && item.path.join('.') === 'body');
            const range = field && bodyPhrases(blocks[index]).filter(part => part.href)[reviewTextLink - 1];
            // Never fall back to the hero button if the reviewed words are missing.
            if (range) pickMatch(index, {field, start: range.start, end: range.end});
            else picker.focus();
        } else if (reviewTarget === 'link') {
            // Only move to a specific button if its destination is unambiguous.
            // For cards and pricing plans the owner can choose the named item.
            const actions = fields.querySelectorAll('[data-edit-link]');
            inspector.reveal(actions.length === 1 ? actions[0] : null);
        }
        dialog.scrollTop = 0;
        if (compareHistory) find('.visual-tools [data-history-open]')?.click();
    } catch (error) {
        close();
        throw error;
    }
}
