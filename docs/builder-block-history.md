# Undo and Redo for page blocks

The enhanced Builder has **Undo block change** and **Redo block change** controls.
They reverse changes to block text, nested entries, images, layout, additions,
duplication, removal and ordering. Inserting a copy from My sections is also
reversible. The existing Undo remove shortcut remains available and participates
in the same timeline.

History is private to the current editor tab. Opening or reloading a page starts
a new timeline. There is no history storage service, network request, automatic
save or publication. Save draft still writes the selected content explicitly;
Preview and Publish remain separate operations. The existing native fallback
continues to preserve saved block content when JavaScript is unavailable.

## Editing behavior

- Repeated typing in one field is grouped into a recent edit. Changing fields or
  performing a structural action starts another step. Composition is kept intact.
- Making an actual new edit after Undo clears Redo. Opening controls or attempting
  an unavailable action does not discard a future branch.
- Explicit controls work with keyboard, mouse and touch. Ctrl/Cmd+Z and
  Ctrl/Cmd+Shift+Z, plus Ctrl+Y, work when focus is on a noneditable Builder control.
  Inputs, textareas, selects and editable text keep their native browser history;
  composing input does not invoke the structural shortcut.
- Restoring blocks redraws the editor and puts focus on a block summary or an
  available control. Palette responses and media callbacks from replaced block
  objects cannot change the restored draft.

## State boundaries

Snapshots contain the block stack and its private removal queue. They do not
contain the page title, SEO fields, CSRF token, access settings, save receipt or
server revision. Undo after an acknowledged save is another unsaved content edit;
the next explicit save uses the current acknowledged revision. Undo never rolls
back a saved revision, library entry, public release, remote operation or another
editor tab.

The timeline keeps at most 50 recent changes and has a 4 MiB serialized-string
budget. Older entries are dropped to keep memory bounded. Authored snapshots are
not sent to logs, browser storage or a history API.

## Verification

`tests/Browser/BuilderSectionLibraryTest.mjs` registers the routed cases in
`builder-undo-history-cases.mjs`, so both existing CI profiles execute them. They
use the real Builder and library routes with a disposable SQLite fixture and
strict local asset handling. Assertions cover copy and structural restoration,
native keyboard behavior, nested values, capacity, library insertion, save
acknowledgements, stale media callbacks and late library responses, bounded history and 320px dark reflow at
200% text. Existing library ownership, native fallback and capture tests remain.

Run with the repository's local Playwright, Chromium and Bootstrap fixture
environment, then execute:

```sh
node --test tests/Browser/BuilderSectionLibraryTest.mjs
node --test tests/Browser/BuilderProductAuthoringTest.mjs
```

This is synthetic browser verification. Physical-device, screen-reader and human
novice acceptance remain separate. No live website, host service or customer
data is needed for these checks.
