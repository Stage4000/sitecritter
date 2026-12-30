<template data-inquiry-tools>
    <button type="button" class="inquiry-launch" aria-haspopup="dialog">
        <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none" aria-hidden="true">
            <path d="M4 3h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H9l-6 4V4a1 1 0 0 1 1-1Z"/><path d="M7 8h10M7 12h5"/>
        </svg>
        Set up inquiries
        <svg width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
    </button>
    <dialog class="inquiry-setup" aria-labelledby="inquiry-title" aria-describedby="inquiry-intro">
        <header>
            <div>
                <p class="inquiry-overline" data-i-step>Contact form</p>
                <h2 id="inquiry-title" tabindex="-1" autofocus>Set up inquiries</h2>
            </div>
            <button type="button" class="studio-button" data-i-close aria-label="Close inquiry setup">
                <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" stroke-width="2" fill="none"><path d="m5 5 14 14M19 5 5 19"/></svg>
            </button>
        </header>
        <div class="inquiry-body">
            <p id="inquiry-intro" data-i-intro></p>
            <div data-i-sources hidden></div>
            <div class="inquiry-edit" data-i-edit hidden>
                <section aria-labelledby="inquiry-source">
                    <h3 id="inquiry-source" dir="auto"></h3>
                    <p data-i-skip hidden></p>
                    <div data-i-previous hidden>
                        <strong>Current question</strong>
                        <p dir="auto" data-i-old></p>
                        <ul></ul>
                    </div>
                    <label class="inquiry-toggle" data-i-ask-row>
                        <input type="checkbox" data-i-ask>
                        <span data-i-ask-title></span>
                    </label>
                    <label data-i-prompt>Question
                        <input type="text" dir="auto" data-i-label autocomplete="off">
                    </label>
                    <fieldset class="inquiry-picks">
                        <legend>Include in setup</legend>
                        <p>Select the offers to include. Existing buttons stay as they are.</p>
                        <ol data-i-items></ol>
                    </fieldset>
                    <label class="inquiry-toggle" data-i-extra-row>
                        <input type="checkbox" data-i-extra>
                        <span>Offer one more answer <small data-i-extra-note hidden>(six answers already selected)</small></span>
                    </label>
                    <label data-i-extra-label hidden>Additional answer
                        <input type="text" dir="auto" autocomplete="off" value="Help me choose" data-i-more>
                    </label>
                    <label class="inquiry-toggle" data-i-required-row>
                        <input type="checkbox" data-i-required>
                        Require an answer
                    </label>
                </section>
                <section class="inquiry-settings" aria-labelledby="inquiry-destination">
                    <svg class="inquiry-path" width="216" height="54" viewBox="0 0 216 54" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="2" y="6" width="39" height="42" rx="6"/><path d="M12 17h19m-19 7h12m-12 12h19" />
                        <path d="M49 27h22m-6-6 6 6-6 6M143 27h22m-6-6 6 6-6 6" opacity=".65"/>
                        <rect x="83" y="2" width="48" height="50" rx="6"/><circle cx="95" cy="16" r="3"/><circle cx="95" cy="27" r="3" fill="currentColor"/>
                        <path d="M105 16h15m-15 11h10M95 40h24"/>
                        <path d="m174 29 6-19h27l7 19v13a3 3 0 0 1-3 3h-34a3 3 0 0 1-3-3V29Zm0 0h12l3 6h10l3-6h12"/>
                    </svg>
                    <h3 id="inquiry-destination"></h3>
                    <p data-i-action></p>
                    <div data-i-layout-row><strong>Form layout</strong></div>
                    <label class="inquiry-toggle" data-i-buttons-row>
                        <input type="checkbox" data-i-buttons>
                        <span data-i-buttons-title></span>
                    </label>
                    <label data-i-cta-row>Button text
                        <input type="text" dir="auto" value="Ask a question" data-i-cta autocomplete="off">
                    </label>
                    <p>New buttons go to the form. Visitors make their own selections.</p>
                    <p>Messages go to your Forms inbox. Nothing is booked or charged.</p>
                </section>
            </div>
            <section data-i-review hidden aria-label="Proposed page">
                <div class="inquiry-toolbar" role="group" aria-label="Jump to a block in the preview">
                    <button type="button" class="studio-button" data-i-offers>Show offers</button>
                    <button type="button" class="studio-button" data-i-form>Show form</button>
                </div>
                <div data-i-viewport></div>
            </section>
            <p data-i-error id="inquiry-error" role="alert" tabindex="-1" hidden></p>
        </div>
        <footer>
            <span role="status" data-i-status></span>
            <button class="studio-button" type="button" data-i-cancel>Cancel</button>
            <button class="studio-button" type="button" data-i-back hidden>Back</button>
            <button class="studio-button studio-primary" type="button" data-i-target hidden>Edit form</button>
            <button class="studio-button studio-primary" type="button" data-i-check hidden>Review changes</button>
            <button class="studio-button studio-primary" type="button" data-i-apply hidden>Apply to page</button>
        </footer>
    </dialog>
    <li class="inquiry-item">
        <div>
            <label class="inquiry-toggle">
                <input type="checkbox" checked>
                <strong dir="auto"></strong>
            </label>
            <span class="inquiry-price" dir="auto"></span>
            <span data-i-link></span>
        </div>
        <label class="inquiry-answer">
            <span></span>
            <input type="text" dir="auto" autocomplete="off">
        </label>
    </li>
</template>
