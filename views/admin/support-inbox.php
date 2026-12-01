<div class="container support-inbox support-inbox-panel" data-support-surface="admin-panel">
    <a class="support-button support-app-link" href="/support/">Open standalone support app</a>
    <a class="support-button support-app-link" href="/support/settings/">Support setup</a>
    <a id="support-signin" class="support-button support-primary" href="/login" hidden>Sign in to SiteCritter</a>
    <?= $supportInboxMarkup /* Fixed local markup from the standalone inbox shell. */ ?>
</div>
<script type="module" src="/support/inbox.js?panel=1"></script>
