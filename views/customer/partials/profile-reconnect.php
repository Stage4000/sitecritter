<style>
#profile-actions[hidden], #profile-resume[hidden] { display: none; }
.site-profile-resume {
    background: var(--dash-next);
    border: 1px solid var(--dash-edge);
    border-inline-start: .25rem solid var(--dash-action);
    border-radius: 1rem;
    padding: clamp(.85rem, 3vw, 1.25rem);
    margin-block-start: 1rem;
    overflow-wrap: anywhere;
}
.site-profile-resume h3 { margin: 0 0 .5rem; font-size: 1.1rem; line-height: 1.35; }
.site-profile-resume p { margin: 0 0 .8rem; }
.site-profile-resume .btn { min-height: 44px; display: inline-flex; justify-content: center; align-items: center; }
.site-profile-resume .site-account-actions > * { min-width: 0; flex: 1 1 12rem; }
.site-profile-resume small { display: block; margin-block-start: .65rem; }
.site-profile-resume [aria-disabled="true"] { cursor: wait; }
@media (forced-colors: active) {
    .site-profile-resume { border-color: CanvasText; }
}
</style>
<section id="profile-resume" class="site-profile-resume" aria-labelledby="profile-resume-title" hidden>
    <h3 id="profile-resume-title" tabindex="-1">Keep your edits in this tab</h3>
    <p id="profile-resume-help" role="status"></p>
    <div class="site-account-actions">
        <a href="/login" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary">Sign in (new tab)</a>
        <button type="button" class="btn btn-primary" id="profile-check">Check account</button>
    </div>
    <small>Checking won’t save anything. Closing this tab will lose your edits.</small>
</section>
