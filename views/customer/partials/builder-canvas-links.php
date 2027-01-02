<template data-format-tools="<?= \App\Services\BuilderInlineText::MAX_RUNS ?>">
    <div class="visual-format" data-body-format>
        <div role="group" aria-label="Format selected text">
            <button type="button" data-format="bold" title="Bold (Ctrl or ⌘ + B)" aria-label="Bold" aria-pressed="false" aria-keyshortcuts="Control+B Meta+B">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 4h6a4 4 0 0 1 0 8H7zm0 8h7a4 4 0 0 1 0 8H7z" stroke-width="3"/></svg>
            </button>
            <button type="button" data-format="italic" title="Italic (Ctrl or ⌘ + I)" aria-label="Italic" aria-pressed="false" aria-keyshortcuts="Control+I Meta+I">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M11 4h8M5 20h8M15 4 9 20"/></svg>
            </button>
            <button type="button" data-format="link" title="Add or edit link (Ctrl or ⌘ + K)" aria-label="Add or edit text link" aria-haspopup="dialog">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m10 7 3-3a5 5 0 0 1 7 7l-3 3M7 10l-3 3a5 5 0 0 0 7 7l3-3M8 16l8-8"/></svg>
                <span>Link</span>
            </button>
            <button type="button" data-format="unlink" title="Remove link" aria-label="Remove text link">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m12 5 1-1a5 5 0 0 1 7 7l-1 1M5 12l-1 1a5 5 0 0 0 7 7l1-1M4 4l16 16"/></svg>
            </button>
            <button type="button" data-format="clear" title="Clear formatting and links" aria-label="Clear formatting and links">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 4h14M13 4 7 20M4 20h6m5-5 6 6m0-6-6 6"/></svg>
            </button>
        </div>
        <small data-format-note role="status"></small>
        <details hidden>
            <summary></summary>
            <div data-format-ranges></div>
        </details>
    </div>
</template>
<template data-link-tools>
    <button type="button" class="studio-button" data-edit-link aria-haspopup="dialog">
        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <path d="m10 7 3-3a5 5 0 0 1 7 7l-3 3M7 10l-3 3a5 5 0 0 0 7 7l3-3M8 16l8-8"/>
        </svg>
        Edit link
    </button>
    <small data-link-summary role="status"></small>
</template>
<template data-link-dialog>
    <dialog class="visual-link-dialog" aria-labelledby="visual-link-title" aria-describedby="visual-link-label">
        <?php if ($sectionLibraryAllowed): ?>
            <template data-dialog-stylesheet="/assets/builder-canvas-store.css?v=2"></template>
        <?php endif; ?>
        <div class="visual-link-body">
            <header>
                <h2 id="visual-link-title">Button destination</h2>
                <p id="visual-link-label"></p>
            </header>
            <div class="visual-link-types" role="group" aria-label="Link type">
                <?php foreach ([
                    'page' => ['Page', 'M5 3h10l4 4v14H5zM14 3v5h5M9 12h6m-6 4h4'],
                    'section' => ['Section', 'M4 3h16v5H4zM4 11h16v10H4zM8 15h8M8 18h4'],
                    'web' => ['Web', 'M14 4h6v6m0-6L10 14m0-9H4v15h15v-6'],
                    'email' => ['Email', 'M3 5h18v14H3zM3 6l9 7 9-7'],
                    'phone' => ['Phone', 'M6 3H4a1 1 0 0 0-1 1c0 9 8 17 17 17a1 1 0 0 0 1-1v-4l-5-2-2 2a16 16 0 0 1-6-6l2-2-2-5z'],
                ] as $linkKind => [$linkCaption, $linkPath]): ?>
                    <button type="button" data-link-kind="<?= e($linkKind) ?>" class="studio-button">
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($linkPath) ?>"/></svg>
                        <?= e($linkCaption) ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php if ($sectionLibraryAllowed): ?>
                <?php require __DIR__ . '/builder-canvas-store.php'; ?>
            <?php endif; ?>
            <div data-link-page>
                <label class="studio-field">
                    <span class="studio-label">On this site</span>
                    <input type="search" data-link-search placeholder="Find pages, sections or forms" aria-label="Find pages, sections or forms"
                           autocomplete="off" maxlength="180">
                </label>
                <div data-link-results role="group" aria-label="Site destinations"></div>
                <?php if (in_array($page_link_notice ?? '', ['excluded', 'unavailable'], true)): ?>
                    <div class="link-release-note">
                        <span><?= $page_link_notice === 'excluded'
                            ? 'Pages left out of the saved release are hidden here. Reopen this editor after changing the selection.'
                            : 'We couldn’t check which pages are included. Reopen the editor to refresh page suggestions.' ?></span>
                        <?php if ($sectionLibraryAllowed): ?>
                            <a href="/services/<?= (int) $service['id'] ?>/builder/releases#redirect-draft"
                               target="_blank" rel="noopener noreferrer">Review page choices (new tab)</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div data-link-sections hidden>
                <div class="link-sections-heading">
                    <strong>On this page</strong>
                    <button type="button" class="studio-button" data-section-switch aria-pressed="false" disabled>See page</button>
                </div>
                <div class="link-section-choices">
                    <label class="studio-field">
                        <span class="visually-hidden">Find a section</span>
                        <input type="search" data-section-search placeholder="Find a section" maxlength="180" autocomplete="off">
                    </label>
                    <div data-section-results role="group" aria-label="Sections on this page"></div>
                </div>
                <p data-section-empty hidden></p>
                <button type="button" data-section-retry class="studio-button" hidden>Try again</button>
            </div>
            <label class="studio-field" data-link-field="web" hidden>
                <span class="studio-label">Web address or site path</span>
                <input type="text" inputmode="url" autocomplete="off" spellcheck="false" autocapitalize="none"
                       placeholder="https://example.com" aria-describedby="visual-link-help">
            </label>
            <div data-link-email hidden>
                <div data-email-existing hidden>
                    <strong>This email link has extra options</strong>
                    <p id="existing-email-note">To keep it as written, cancel and edit the original in Button link. Replacing it starts with a blank email.</p>
                    <button type="button" class="studio-button" aria-describedby="existing-email-note" data-email-replace>Replace email link</button>
                </div>
                <div class="link-compose" data-email-fields>
                    <div>
                        <label class="studio-field" data-link-field="email">
                            <span class="studio-label">Email address</span>
                            <input type="email" autocomplete="off" spellcheck="false" autocapitalize="none"
                                   placeholder="hello@example.com" aria-describedby="visual-link-help">
                        </label>
                        <label class="studio-field">
                            <span class="studio-label">Subject <small>Optional</small></span>
                            <input type="text" data-email-subject autocomplete="off" placeholder="Project availability"
                                   aria-describedby="visual-link-help">
                        </label>
                        <label class="studio-field">
                            <span class="studio-label">Starter message <small>Optional</small></span>
                            <textarea data-email-body rows="4" autocomplete="off" placeholder="Hello, I’d like to ask about…"
                                      aria-describedby="visual-link-help"></textarea>
                        </label>
                    </div>
                    <section class="link-envelope" aria-label="Visitor email preview">
                        <h3>
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="4" width="20" height="16" rx="3"/><path d="m3 6 9 7 9-7"/>
                            </svg>
                            Visitor preview
                        </h3>
                        <dl>
                            <div><dt>To</dt><dd data-email-to dir="auto"></dd></div>
                            <div><dt>Subject</dt><dd data-email-title dir="auto"></dd></div>
                        </dl>
                        <p data-email-message dir="auto"></p>
                    </section>
                </div>
            </div>
            <label class="studio-field" data-link-field="phone" hidden>
                <span class="studio-label">Phone number</span>
                <input type="tel" autocomplete="off" placeholder="+1 202 555 0153" aria-describedby="visual-link-help">
            </label>
            <p id="visual-link-help" role="status"></p>
        </div>
        <div class="link-map" data-section-map hidden>
            <div class="link-map-header">
                <strong>Page preview</strong>
                <span>Choose a section in the preview</span>
            </div>
            <div class="visual-preview" data-section-viewport aria-busy="false"></div>
        </div>
        <footer>
            <span data-store-summary hidden></span>
            <div data-link-fragment hidden>
                <span>Button links to</span>
                <strong></strong>
            </div>
            <button type="button" class="studio-button" data-link-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-link-apply disabled>Apply link</button>
        </footer>
    </dialog>
</template>
<template data-address-template>
    <dialog class="visual-link-dialog address-dialog" aria-labelledby="section-name-heading">
        <div class="visual-link-body">
            <header>
                <h2 id="section-name-heading">Section link</h2>
                <p data-address-title></p>
            </header>
            <label class="studio-field">
                <span class="studio-label">Link name</span>
                <span class="address-name">
                    <span aria-hidden="true">#section-</span>
                    <input type="text" data-address-name autofocus autocapitalize="off" autocomplete="off"
                           maxlength="48" spellcheck="false" aria-describedby="address-hint address-status">
                </span>
            </label>
            <p id="address-hint">Use lowercase letters, numbers and single hyphens. The link stays with the block when you move it or edit its heading.</p>
            <div class="address-example">
                <span>Page path after publishing</span>
                <strong data-address-path dir="ltr"></strong>
                <button type="button" class="studio-button" data-address-copy>Copy path</button>
            </div>
            <p id="address-status" role="status"></p>
            <details data-address-sources hidden>
                <summary>Find linked buttons</summary>
                <template data-address-source>
                    <button type="button" class="studio-button">
                        <span><strong></strong><small></small></span>
                        <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                             stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </template>
            </details>
            <p data-address-warning hidden>Check links from other pages and bookmarks before changing this address.</p>
            <button type="button" class="studio-button" data-address-remove hidden>Remove link</button>
        </div>
        <footer>
            <button type="button" class="studio-button" data-address-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-address-save>Set link</button>
        </footer>
    </dialog>
</template>
