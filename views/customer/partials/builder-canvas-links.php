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
        <div class="visual-link-body">
            <header>
                <h2 id="visual-link-title">Button destination</h2>
                <p id="visual-link-label"></p>
            </header>
            <div class="visual-link-types" role="group" aria-label="Link type">
                <?php foreach ([
                    'page' => ['Page', 'M5 3h10l4 4v14H5zM14 3v5h5M9 12h6m-6 4h4'],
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
            <div data-link-page>
                <label class="studio-field">
                    <span class="studio-label">On this site</span>
                    <input type="search" data-link-search placeholder="Find a page or form" aria-label="Find a page or form"
                           autocomplete="off" maxlength="180">
                </label>
                <div data-link-results role="group" aria-label="Site destinations"></div>
            </div>
            <label class="studio-field" data-link-field="web" hidden>
                <span class="studio-label">Web address or site path</span>
                <input type="text" inputmode="url" autocomplete="off" spellcheck="false" autocapitalize="none"
                       placeholder="https://example.com" aria-describedby="visual-link-help">
            </label>
            <label class="studio-field" data-link-field="email" hidden>
                <span class="studio-label">Email address</span>
                <input type="email" autocomplete="off" spellcheck="false" autocapitalize="none"
                       placeholder="hello@example.com" aria-describedby="visual-link-help">
            </label>
            <label class="studio-field" data-link-field="phone" hidden>
                <span class="studio-label">Phone number</span>
                <input type="tel" autocomplete="off" placeholder="+1 202 555 0153" aria-describedby="visual-link-help">
            </label>
            <p id="visual-link-help" role="status"></p>
        </div>
        <footer>
            <button type="button" class="studio-button" data-link-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-link-apply disabled>Apply link</button>
        </footer>
    </dialog>
</template>
