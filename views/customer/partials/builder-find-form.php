<div class="builder-word-form">
    <form method="post" action="<?= e($searchBase) ?>/find" class="builder-word-form" role="search" aria-label="Find website text" autocomplete="off">
        <?= csrf_input() ?>
        <input type="hidden" name="identity" value="<?= e($searchIdentity) ?>">
        <label for="builder-word-query">Find text across pages</label>
        <div class="builder-word-query">
            <input class="form-control" type="search" id="builder-word-query" name="phrase" required maxlength="120" spellcheck="false"
                   placeholder="Name, price or date" value="<?= e($phrase ?? '') ?>" aria-describedby="builder-word-help">
            <button class="btn btn-outline-secondary" type="submit">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                Find
            </button>
        </div>
        <?php if (isset($result)): ?>
            <div class="builder-word-options">
                <label><input type="checkbox" name="sensitive" value="1"<?= $sensitive ? ' checked' : '' ?>> Match case</label>
                <label><input type="checkbox" name="whole" value="1"<?= $whole ? ' checked' : '' ?>> Whole words</label>
            </div>
        <?php else: ?>
            <span id="builder-word-help" class="visually-hidden">Search the words in saved page blocks. Use Pages below for titles or addresses.</span>
        <?php endif; ?>
    </form>
    <?php if (isset($recentDraft) && !isset($result)): ?>
        <form method="post" action="<?= e($searchBase) ?>/find" class="builder-word-query mt-2">
            <?= csrf_input() ?>
            <input type="hidden" name="identity" value="<?= e($searchIdentity) ?>">
            <button type="submit" name="review" value="prices" class="btn btn-outline-secondary fw-semibold">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                    <path d="M3 3h9l9 9-9 9-9-9Z"/><circle cx="8.25" cy="8.25" r="1.5"/>
                </svg>
                Review prices
            </button>
        </form>
    <?php endif; ?>
</div>
