<?php require __DIR__ . '/message-reader-style.php'; ?>
<template data-inbox-reader="<?= (int)$service['id'] ?>">
    <dialog class="inbox-reader" aria-labelledby="reader-title">
        <div class="reader-bar">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <rect x="2" y="4" width="20" height="16" rx="3"/><path d="M10 4v16M5 9h2m-2 4h2m6-4h6m-6 4h4"/>
            </svg>
            <h2 id="reader-title">Message reader</h2>
            <span class="reader-website"><?= e($website['name']) ?></span>
            <button type="button" data-close aria-label="Close reader" autofocus>
                <svg width="20" height="20" aria-hidden="true" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.7"><path d="m4 4 12 12M16 4 4 16"/></svg>
            </button>
        </div>
        <div class="reader-workspace">
            <div class="reader-toolbar">
                <button type="button" data-list aria-expanded="false" aria-controls="reader-list" hidden>List</button>
                <span data-position></span>
                <button type="button" data-previous aria-label="Previous message"><span aria-hidden="true">←</span></button>
                <button type="button" data-next aria-label="Next message"><span aria-hidden="true">→</span></button>
            </div>
            <div id="reader-list" role="group" aria-label="<?= $messageArchiveView ? 'Archived messages' : 'Inbox messages' ?> on this page"></div>
            <div class="reader-pane" tabindex="0" role="region" aria-label="Message contents">
                <p class="reader-status" role="status"></p>
                <button type="button" data-retry class="btn btn-outline-secondary" hidden>Try again</button>
                <button type="button" data-refresh-inbox class="btn btn-outline-secondary" hidden>Refresh inbox</button>
                <article hidden>
                    <div class="reader-sender">
                        <span class="reader-avatar" aria-hidden="true"></span>
                        <div><h3 dir="auto"></h3><span data-received></span></div>
                    </div>
                    <div class="reader-source">
                        <strong data-review></strong>
                        <span>From <bdi data-page></bdi></span>
                    </div>
                    <dl class="message-choice" data-choice hidden>
                        <dt dir="auto" data-question></dt>
                        <dd dir="auto" data-answer></dd>
                    </dl>
                    <p data-body dir="auto"></p>
                    <div class="reader-contact">
                        <strong>Visitor contact</strong>
                        <bdi data-email></bdi>
                        <bdi data-phone></bdi>
                        <a data-reply hidden>Reply by email <span aria-hidden="true">↗</span></a>
                    </div>
                    <div class="reader-alert"><strong>Email alert</strong> <span data-alert></span></div>
                    <a data-detail>Open full message <span aria-hidden="true">→</span></a>
                </article>
            </div>
            <div class="reader-actions">
                <label><input type="checkbox" class="form-check-input" data-select> Select<span class="visually-hidden"> this message</span></label>
                <button type="button" class="btn btn-primary" data-confirm disabled>View selection (0)</button>
            </div>
        </div>
        <form hidden method="post" action="<?= e($messageWorkspacePath . '/inbox-status' . ($messageListQuery !== '' ? '?' . $messageListQuery : '')) ?>">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button type="button" data-back>← Back to reader</button>
            <h3 tabindex="-1"></h3>
            <p>Choose one action for these messages. Changing review status keeps them in this folder. No action deletes a message or resends an email.</p>
            <ul role="list"></ul>
            <div class="reader-submit">
                <button type="submit" class="btn btn-primary" name="action" value="review">Mark reviewed</button>
                <button type="submit" class="btn btn-outline-secondary" name="action" value="reopen">Mark as needing review</button>
                <button type="submit" class="btn btn-outline-secondary" name="action" value="<?= $messageArchiveView ? 'restore' : 'archive' ?>">
                    <?= $messageArchiveView ? 'Restore to inbox' : 'Move to archive' ?>
                </button>
            </div>
        </form>
    </dialog>
</template>
<script src="/assets/forms-inbox-reader.js?v=3" defer></script>
