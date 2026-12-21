<button type="button" data-finder-open aria-haspopup="dialog" aria-label="Find in Builder"
        aria-keyshortcuts="Control+k Meta+k" title="Find in Builder">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
        <circle cx="10" cy="10" r="7"/><path d="m15.5 15.5 5 5"/>
    </svg>
    <span>Find in Builder</span>
    <kbd aria-hidden="true">Ctrl K</kbd>
</button>
<template data-canvas-finder>
    <dialog class="canvas-finder" aria-label="Find in Builder">
        <header>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="10" cy="10" r="7"/><path d="m15.5 15.5 5 5"/>
            </svg>
            <input type="text" role="combobox" aria-label="Find in Builder" autocomplete="off" spellcheck="false"
                   placeholder="Search tools, text or blocks" maxlength="120" autofocus
                   aria-controls="finder-results" aria-expanded="true" aria-autocomplete="list" aria-describedby="finder-help">
            <button type="button" data-finder-close aria-label="Close search" title="Close search (Esc)">
                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2" aria-hidden="true">
                    <path d="M4 4l12 12M4 16 16 4"/>
                </svg>
            </button>
        </header>
        <div class="finder-scopes" role="group" aria-label="Search in">
            <button type="button" data-scope="all" aria-pressed="true">All</button>
            <button type="button" data-scope="tools" aria-pressed="false">Tools</button>
            <button type="button" data-scope="page" aria-pressed="false">On page</button>
            <button type="button" data-scope="add" aria-pressed="false">Add blocks</button>
        </div>
        <select class="finder-scope-select" aria-label="Search in"></select>
        <div id="finder-results" role="listbox" aria-label="Search results"></div>
        <div class="finder-empty" hidden>
            <strong>No matches</strong>
            <p></p>
            <button type="button" data-finder-reset>Show all tools</button>
        </div>
        <footer>
            <span id="finder-help"><kbd>↑</kbd><kbd>↓</kbd> Move <kbd>Enter</kbd> Open <kbd>Esc</kbd> Close</span>
            <span role="status" aria-atomic="true"></span>
            <div class="finder-pager" hidden>
                <button type="button" data-step="-1" aria-label="Previous results">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m10 3-5 5 5 5"/></svg>
                </button>
                <button type="button" data-step="1" aria-label="Next results">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
                </button>
            </div>
        </footer>
    </dialog>
</template>
