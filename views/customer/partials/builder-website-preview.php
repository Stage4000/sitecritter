<template data-website-preview-template>
    <dialog class="website-preview" aria-labelledby="website-preview-heading" aria-describedby="website-preview-help">
        <header class="wpv-tools">
            <div class="wpv-identity">
                <button type="button" data-website-close aria-label="Close website preview" title="Close website preview" autofocus>
                    <svg width="21" height="21" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                </button>
                <h2 id="website-preview-heading">Website preview</h2>
            </div>
            <div class="wpv-devices" role="group" aria-label="Website preview width">
                <?php foreach ([
                    'fit' => ['Fit', 'M8 4H4v4m12-4h4v4M8 20H4v-4m12 4h4v-4M4 12h16m-3-3 3 3-3 3M7 9l-3 3 3 3'],
                    '1200' => ['Desktop', 'M3 4h18v13H3zM12 17v3m-4 0h8'],
                    '768' => ['Tablet', 'M5 3h14v18H5zM11 18h2'],
                    '390' => ['Phone', 'M7 3h10v18H7zM11 18h2'],
                ] as $width => [$name, $icon]): ?>
                    <button type="button" data-website-size="<?= $width ?>" aria-label="<?= $name ?>"
                            title="<?= $name ?><?= $width === 'fit' ? '' : ' · ' . $width . ' px' ?>" aria-pressed="<?= $width === 'fit' ? 'true' : 'false' ?>">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $icon ?>"/></svg>
                        <span><?= $name ?></span>
                    </button>
                <?php endforeach; ?>
                <div class="wpv-switch" role="group" aria-label="Comparison view">
                    <button type="button" data-website-side="desktop" aria-label="Show desktop" title="Show desktop" aria-pressed="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v13H3zM12 17v3m-4 0h8"/></svg><span>Desktop</span>
                    </button>
                    <button type="button" data-website-side="phone" aria-label="Show phone" title="Show phone" aria-pressed="false">
                        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v18H7zM11 18h2"/></svg><span>Phone</span>
                    </button>
                </div>
                <button type="button" data-website-compare aria-label="Compare desktop and phone"
                        title="Compare desktop and phone" aria-pressed="false" disabled>
                    <svg width="21" height="21" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 17H3V4h17v4M9 17v3m-3 0h5"/><rect x="14" y="10" width="8" height="12" rx="1.5"/></svg>
                    <span>Compare</span>
                </button>
            </div>
            <button type="button" class="wpv-forward" aria-label="Continue review" title="Continue review" data-website-continue hidden>
                <span>Continue review</span>
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
            </button>
        </header>
        <div class="wpv-loading" data-website-state>
            <div>
                <img src="/assets/scenes/sitecritter-release-scene-v1-640.webp" alt="" width="640" height="427">
                <h3 role="status" tabindex="-1">Preparing your saved pages…</h3>
                <p></p>
                <button type="button" data-website-checks hidden>Review website</button>
                <button type="button" data-website-retry hidden>Try again</button>
                <button type="button" data-website-return hidden>Back to review</button>
            </div>
        </div>
        <div class="wpv-workspace" hidden>
            <aside class="wpv-rail" aria-labelledby="website-preview-pages" id="website-preview-nav">
                <div class="wpv-count">
                    <h3 id="website-preview-pages">Pages</h3>
                    <span data-website-count></span>
                    <progress aria-label="Pages viewed" value="0" max="1"></progress>
                </div>
                <label class="wpv-search" hidden>
                    <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                    <input type="search" aria-label="Find a saved page" placeholder="Find a page" autocomplete="off" maxlength="255">
                </label>
                <ul data-website-pages role="list"></ul>
                <p data-website-empty role="status" hidden>No matching pages. Try another name or address.</p>
                <button type="button" data-website-next>
                    Next unviewed page
                    <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                </button>
                <template data-website-row>
                    <li>
                        <button type="button">
                            <span class="wpv-cover" aria-hidden="true">
                                <svg width="19" height="19" viewBox="0 0 24 24"><path d="M5 3h10l4 4v14H5zM14 3v5h5M9 12h6m-6 4h4"/></svg>
                            </span>
                            <span><strong></strong><bdi></bdi><small hidden></small></span>
                            <span class="wpv-seen" hidden>
                                <svg width="16" height="16" viewBox="0 0 24 24" role="img" aria-label="Viewed"><path d="m5 12 5 5 9-10"/></svg>
                            </span>
                        </button>
                    </li>
                </template>
            </aside>
            <div class="wpv-desk">
                <div class="wpv-navigation">
                    <button type="button" data-website-toggle aria-controls="website-preview-nav" aria-expanded="false" aria-label="Show saved pages">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v16H3zM10 4v16M6 8h1m-1 4h1"/></svg>
                        <span>Pages</span>
                    </button>
                    <button type="button" data-website-back aria-label="Previous view" title="Previous view" disabled>
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
                    </button>
                    <button type="button" data-website-forward aria-label="Forward" title="Forward" disabled>
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                    </button>
                    <button type="button" data-website-home aria-label="Preview homepage" title="Preview homepage">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 9-8 9 8v10h-7v-7h-4v7H3z"/></svg>
                    </button>
                    <div class="wpv-address" aria-label="Preview address" role="group">
                        <span data-website-host></span><bdi data-website-path></bdi>
                    </div>
                    <button type="button" data-website-pick aria-label="Edit a block" title="Choose a block to edit" hidden>
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v6H3zM3 14h7v6H3zM13 20l1-3 6-6 2 2-6 6z"/></svg>
                        <span>Edit<span> a block</span></span>
                    </button>
                    <a data-website-edit target="_blank" rel="noopener noreferrer" aria-label="Edit this page in a new tab" title="Edit this page in a new tab" hidden>
                        <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true"><path d="m4 16 12-12 4 4-12 12H4zM14 6l4 4M13 20h7"/></svg>
                        <span>Edit page</span>
                    </a>
                    <div class="wpv-pick" role="group" aria-label="Choose a block to edit" hidden>
                        <button type="button" data-website-cancel-pick aria-label="Cancel block selection" title="Cancel block selection">
                            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5 3 11l6 6m-6-6h11a6 6 0 0 1 6 6v2"/></svg>
                            <span>Cancel</span>
                        </button>
                        <select data-website-block aria-label="Block to edit" aria-describedby="website-preview-help"></select>
                        <button type="button" data-website-resume aria-label="Edit block" hidden>Edit<span> block</span></button>
                        <a data-website-open-block target="_blank" rel="noopener noreferrer" aria-label="Edit block in a new tab" title="Edit block in a new tab" hidden>
                            Edit<span> block</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M20 4 10 14M10 5H4v15h15v-6"/></svg>
                        </a>
                    </div>
                </div>
                <div class="wpv-stage">
                    <div class="wpv-surfaces">
                        <div class="wpv-comparison" hidden>
                            <div class="wpv-compare-bar">
                                <label class="wpv-measure wpv-measure-desktop">
                                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v13H3zM12 17v3m-4 0h8"/></svg>
                                    <span>Desktop</span>
                                    <select data-website-desktop-width aria-label="Desktop width">
                                        <option value="1024">1024 px</option>
                                        <option value="1200" selected>1200 px</option>
                                        <option value="1440">1440 px</option>
                                    </select>
                                </label>
                                <div class="wpv-jump" role="group" aria-label="Review sections">
                                    <button type="button" data-website-up aria-label="Previous section" title="Previous section">
                                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>
                                    </button>
                                    <select aria-label="Jump to section" data-website-section></select>
                                    <button type="button" data-website-down aria-label="Next section" title="Next section">
                                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                    </button>
                                </div>
                                <button type="button" data-website-sync aria-label="Scroll together" aria-pressed="true" title="Scroll both views together">
                                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14a5 5 0 0 0 7 0l4-4a5 5 0 0 0-7-7l-2 2m4 5a5 5 0 0 0-7 0l-4 4a5 5 0 0 0 7 7l2-2"/></svg>
                                    <span>Scroll together</span>
                                </button>
                                <label class="wpv-measure wpv-measure-phone">
                                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v18H7zM11 18h2"/></svg>
                                    <span>Phone</span>
                                    <select data-website-phone-width aria-label="Phone width">
                                        <option value="320">320 px</option>
                                        <option value="375">375 px</option>
                                        <option value="390" selected>390 px</option>
                                        <option value="430">430 px</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                        <div class="wpv-viewport" aria-busy="true"></div>
                        <div class="wpv-phone" aria-busy="true" hidden></div>
                    </div>
                </div>
                <div class="wpv-foot">
                    <p id="website-preview-help">Preview only. Forms and external links are off.</p>
                    <p data-website-note role="status" aria-live="polite" aria-atomic="true"></p>
                    <span data-website-width></span>
                </div>
            </div>
        </div>
    </dialog>
</template>
