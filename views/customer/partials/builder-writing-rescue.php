<template data-writing-comparison>
    <dialog class="writing-rescue" aria-labelledby="writing-rescue-title" aria-describedby="writing-rescue-help">
        <link rel="stylesheet" href="/assets/builder-writing-rescue.css?v=1">
        <header>
            <div>
                <span><svg viewBox="0 0 24 24" aria-hidden="true" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4v5h5M3.5 9A9 9 0 1 1 4 16M12 7v5l3 2"/></svg> Draft recovery</span>
                <h2 id="writing-rescue-title">Review unsaved writing</h2>
            </div>
            <button data-writing-close type="button" class="btn btn-outline-secondary" autofocus>Close</button>
        </header>
        <div class="writing-rescue-body" tabindex="0" role="region" aria-label="Compare passages">
            <p id="writing-rescue-help">Choose which passages to use on <strong dir="auto" data-writing-title></strong>. You can undo before saving.</p>
            <ol></ol>
            <p data-writing-guidance hidden>Only matching plain text appears here. For other edits, keep the original tab open and use Review changes.</p>
        </div>
        <footer>
            <span role="status">Looking for the other tab…</span>
            <button data-writing-apply type="button" class="btn btn-primary" hidden>Use selected writing</button>
        </footer>
        <template>
            <li>
                <label>
                    <input type="checkbox" autocomplete="off">
                    <strong></strong>
                    <small></small>
                </label>
                <div>
                    <section><h3>Saved page</h3><p dir="auto" data-writing-saved></p></section>
                    <section><h3>Unsaved writing</h3><p dir="auto" data-writing-local></p></section>
                </div>
            </li>
        </template>
    </dialog>
</template>
