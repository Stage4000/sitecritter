<template data-contact-tools>
    <div class="visual-contact">
        <div class="contact-availability">
            <div data-contact-slot="enabled"></div>
            <p data-contact-status></p>
            <button type="button" class="studio-button" data-contact-try aria-haspopup="dialog">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="m8 5 11 7-11 7Z"/></svg>
                Try form
            </button>
        </div>
        <details data-contact-fields>
            <summary>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="14" width="18" height="6" rx="2"/></svg>
                Form fields <span data-contact-count></span>
            </summary>
            <div class="contact-controls">
                <p data-contact-required tabindex="-1">Name, email and message are required. Visitors can leave their phone number blank.</p>
                <div data-contact-slot="phone"></div>
                <div data-contact-slot="message_label"></div>
                <div data-contact-slot="message_hint"></div>
                <p>Ask for details you need to reply. Leave private information out.</p>
            </div>
        </details>
        <div data-contact-slot="choice"></div>
        <div data-contact-slot="submit"></div>
        <details data-contact-response>
            <summary>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
                After sending
            </summary>
            <div class="contact-controls">
                <div data-contact-slot="receipt"></div>
                <p>Visitors see this note once the website saves their message.</p>
                <button type="button" class="studio-button" data-contact-preview aria-haspopup="dialog">
                    <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M2 12Q12-4 22 12Q12 28 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    Preview confirmation
                </button>
            </div>
        </details>
        <?php if ($sectionLibraryAllowed): ?>
            <div class="contact-delivery">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M3 13 7 4h10l4 9v7H3z"/><path d="M3 13h5l1.5 3h5l1.5-3h5"/></svg>
                <div><strong>Website messages</strong>
                    <p>New inquiries go to this inbox. Email alerts are optional.</p>
                    <a href="/services/<?= (int) $service['id'] ?>/forms" target="_blank" rel="noopener noreferrer">
                        Open inbox in a new tab <span aria-hidden="true">↗</span>
                    </a>
                    <?php if (\App\View\SiteNavigationView::isDirectVisit($authUser ?? null)): ?>
                        <a href="/services/<?= (int) $service['id'] ?>/forms/email-settings" target="_blank" rel="noopener noreferrer">
                            Review email alerts in a new tab <span aria-hidden="true">↗</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <div class="visual-contact-layouts" role="group" aria-label="Form layouts">
        <?php foreach (['studio' => 'Studio', 'ticket' => 'Ticket', 'letter' => 'Letter'] as $preset => $caption): ?>
            <button type="button" data-contact-choice="section-form-contact-<?= $preset ?>" aria-pressed="false">
                <svg aria-hidden="true" width="80" height="48" viewBox="0 0 80 48" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                    <?php if ($preset === 'studio'): ?>
                        <circle cx="13" cy="13" r="6" fill="currentColor"/><path d="M7 26h23M7 32h16"/>
                        <rect x="37" y="4" width="37" height="40" rx="4"/><path d="M43 12h9m6 0h9M43 19h24M43 24h24"/>
                        <rect x="43" y="31" width="24" height="6" rx="2" fill="currentColor"/>
                    <?php elseif ($preset === 'ticket'): ?>
                        <rect x="5" y="4" width="70" height="40" rx="4"/><path fill="currentColor" d="M6 8q0-3 3-3h62q3 0 3 3v8H6Z"/>
                        <path d="M12 24h19m-19 6h19m9-6h27m-27 6h27M12 37h18"/><rect x="50" y="35" width="17" height="4" rx="2" fill="currentColor"/>
                    <?php else: ?>
                        <path d="M12 4h56v40H12zM19 12h25M19 21h41M19 27h41M19 33h41"/><path d="m53 9 8 1-1 7-8-1z" fill="currentColor"/>
                    <?php endif; ?>
                </svg>
                <?= $caption ?>
            </button>
        <?php endforeach; ?>
    </div>
    <dialog class="contact-test" aria-labelledby="contact-test-title" aria-describedby="contact-test-help">
        <div class="contact-test-head">
            <div>
                <h2 id="contact-test-title">Try your form</h2>
                <p id="contact-test-help">Use sample details. Nothing is sent or saved.</p>
            </div>
            <button type="button" class="studio-button" data-test-close aria-label="Close form test" autofocus>
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="contact-test-bar">
            <div role="group" aria-label="Form preview size" data-test-size>
                <button type="button" class="studio-button" aria-pressed="true">Fit</button>
                <button type="button" class="studio-button" aria-pressed="false">Phone</button>
            </div>
            <div role="group" aria-label="Test details" data-test-details hidden>
                <button type="button" class="studio-button" data-test-clear>Start blank</button>
                <button type="button" class="studio-button" data-test-fill>Use sample</button>
            </div>
            <div role="group" aria-label="Test results" data-test-results hidden>
                <button type="button" class="studio-button" aria-pressed="true">Confirmation</button>
                <button type="button" class="studio-button" aria-pressed="false">Inbox preview</button>
                <button type="button" class="studio-button" aria-pressed="false" data-test-compare hidden>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <rect x="2" y="4" width="20" height="16" rx="2"/><path d="M12 4v16M5 9h4m6 0h4M5 13h3m7 0h3"/>
                    </svg>
                    Compare
                </button>
            </div>
            <button type="button" class="studio-button" data-test-back hidden>Back to form</button>
            <p role="status" data-test-status>Loading your draft…</p>
            <button type="button" class="studio-button" data-test-retry hidden>Try again</button>
        </div>
        <div class="contact-test-paper" data-test-paper>
            <p class="test-side" data-test-visitor hidden>Visitor confirmation</p>
            <p class="test-side" data-test-owner hidden>Your inbox</p>
            <div class="contact-test-inbox" data-test-inbox tabindex="0" role="region" aria-label="Sample inbox message" hidden>
                <article>
                    <p>Sample message</p>
                    <h3 data-sender dir="auto"></h3>
                    <p data-contact-details dir="auto"></p>
                    <dl class="sample-answer" hidden>
                        <dt dir="auto"></dt>
                        <dd dir="auto"></dd>
                    </dl>
                    <div data-message-copy dir="auto"></div>
                </article>
            </div>
        </div>
        <div class="contact-test-action" data-test-outside hidden>
            <button type="button" class="studio-button studio-primary">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>
                </svg>
                Preview result
            </button>
        </div>
    </dialog>
    <dialog class="contact-receipt" aria-labelledby="contact-receipt-title" aria-describedby="contact-receipt-notice">
        <div>
            <div>
                <h2 id="contact-receipt-title">Confirmation preview</h2>
                <p id="contact-receipt-notice">Preview only. No message was sent.</p>
            </div>
            <button type="button" data-close-receipt aria-label="Close confirmation preview">
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <iframe title="Visitor confirmation" sandbox="allow-same-origin" referrerpolicy="no-referrer"
                data-receipt-html="<?= e(\App\Services\FormReceipt::saved('Thanks. Your submission was received.', true)) ?>"></iframe>
    </dialog>
</template>
