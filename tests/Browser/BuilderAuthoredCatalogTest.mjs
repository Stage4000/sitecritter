import {registerQuickFactFlowTests} from './builder-quick-fact-flow-cases.mjs';
import {fixtureDocumentReader} from './builder-fixture-documents.mjs';
import {registerPrincipleReflowTests} from './builder-principle-reflow-cases.mjs';
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {mkdirSync,readFileSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';

const root=fileURLToPath(new URL('../../',import.meta.url));
const origin='https://authored-audit.example.test';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
 ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const normalize=value=>value.replace(/\s+/gu,' ').trim();
registerPrincipleReflowTests(chromium);
registerQuickFactFlowTests(chromium);
const artDirectionReflowIds=new Set(['section-facts-workshop-checkin-tally','section-faq-museum-visit-reference-desk','section-features-library-resource-threads','section-process-field-service-commissioning-ribbon','section-testimonials-statement-image-diptychs','section-testimonials-illustrated-quote-covers','section-testimonials-working-principle-trail','section-cta-consultation-statement','section-cta-title-led-invitation','section-cta-enquiry-tab-header','section-form-enquiry-pavilion','section-form-brief-first-contact-spread','section-testimonials-open-principle-posters','section-testimonials-principle-reference-plates','section-cards-enquiry-decision-bands','section-content-setting-note-reading','section-cta-invitation-anchor','section-pricing-offer-title-address','section-pricing-handover-premise','section-testimonials-principle-headwords','section-testimonials-principle-image-folios','section-testimonials-principle-cut-in-spreads','section-content-cut-corner-letter','section-content-studio-three-zone-article','section-content-photo-led-occasion-article','section-gallery-asymmetric-stay-lookbook','section-gallery-editorial-cover-spread']);
for(const id of ['section-gallery-expanding-scene-sequence','section-gallery-equal-proof-sheet','section-gallery-chapter-break-essay','section-form-field-chapters','section-form-parallel-reply-lanes','section-cta-conversation-seal'])artDirectionReflowIds.add(id);

for(const id of ["section-content-composite-masthead-flow","section-content-picture-title-masthead","section-features-nested-scope-boundaries","section-features-shared-purpose-compass","section-facts-scope-bookends","section-facts-shared-title-compass","section-process-stage-placards","section-process-preparation-bridge","section-pricing-scope-surround","section-pricing-purpose-headline","section-faq-question-cover","section-faq-stepped-visit-trail"])artDirectionReflowIds.add(id);

for(const id of ["section-cards-picture-spine-briefs","section-cards-image-essay-columns","section-cards-subject-caption-spreads","section-cards-image-bookmark-openings","section-cta-action-masthead","section-gallery-reference-canopy","section-gallery-persistent-comparator"])artDirectionReflowIds.add(id);

for(const id of ["section-cards-illustrated-service-deck","section-cards-scene-title-tiles","section-pricing-consultation-duo","section-pricing-proposal-panels","section-faq-question-card-grid","section-faq-answer-reading-sheets","section-facts-enquiry-signal-tiles","section-facts-planning-diptych","section-cta-enquiry-doorway","section-cta-occasion-centre-stage","section-form-studio-enquiry-wall","section-form-correspondence-sheet","section-testimonials-illustrated-principle-notes","section-testimonials-source-headed-quotations","section-features-opening-brief-checks","section-features-editorial-preparation-notes"])artDirectionReflowIds.add(id);

for(const id of ["section-faq-school-admissions-drawer","section-process-repair-cafe-workbench","section-facts-community-stage-callcard","section-features-garden-shared-bed-plan"])artDirectionReflowIds.add(id);

for(const id of ["section-cards-repair-coop-help-roster","section-faq-equipment-loan-fit-screen","section-features-shared-kitchen-preparation-plates","section-process-archive-reading-room-slip"])artDirectionReflowIds.add(id);

for(const id of ["section-faq-venue-quiet-visit-sidebar","section-facts-harbor-departure-board","section-features-venue-access-handoff-map","section-process-makers-market-foldout","section-cards-dining-counter-dispatch","section-cta-print-class-reservation-half-sheet","section-facts-fitting-room-preparation-tags","section-faq-climbing-centre-induction-dossier"])artDirectionReflowIds.add(id);

for(const id of ["section-pricing-cafe-counter-menu-folio","section-pricing-tea-tasting-service-column","section-gallery-stay-room-contact-rail","section-gallery-supper-worktop-image-docket","section-cards-guesthouse-extra-folders","section-faq-group-table-booking-register","section-features-dining-request-table-flags","section-facts-breakfast-service-dialboard","section-process-event-room-reset-workorder","section-cta-shared-table-correspondence"])artDirectionReflowIds.add(id);

for(const id of ["section-content-restoration-condition-field-file","section-content-maker-materials-captioned-register","section-testimonials-installation-principle-margin-citations","section-testimonials-repair-principle-commonplace","section-form-service-visit-intake-bench","section-facts-service-van-arrival-signals","section-faq-restricted-access-appointment-tabs","section-features-maintenance-preparation-offset","section-process-collection-day-lead-ticket","section-cta-trade-sample-approval-rail","section-cards-training-offer-class-board","section-faq-repair-quote-clause-index"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-workshop-evening-clockboard","section-gallery-studio-classroom-hanging-panels","section-pricing-evening-class-registration-slips","section-cta-learning-session-registration-counter","section-faq-family-workshop-question-pockets","section-testimonials-classroom-principles-evidence-board","section-form-workshop-access-request-mat","section-process-evening-repair-lab-walkthrough","section-content-study-notes-lenticular-reader","section-cards-learning-entry-door-board","section-facts-equipment-pickup-slot-rack","section-features-community-learning-shared-table"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-trail-status-recreation-ledger","section-process-allotment-orientation-signposts","section-cards-outdoor-stay-alternate-route-cards","section-faq-equipment-hire-fit-reference","section-gallery-garden-stay-illustrated-plates","section-content-garden-almanac-walk-note","section-form-outdoor-group-visit-request","section-pricing-garden-club-session-stubs","section-testimonials-garden-workday-practice-quotes","section-cta-garden-workday-yard-gate","section-features-shared-trail-stewardship-planks","section-facts-camp-arrival-four-corners","section-faq-foster-walk-handoff-questions"])artDirectionReflowIds.add(id);

for(const id of ["section-pricing-creative-commission-scope-fan","section-form-exhibition-questionnaire-desk","section-gallery-studio-assemblage-bookends","section-gallery-reference-file-image-index","section-content-direction-brief-corner-plate","section-content-catalogue-half-title-image-sheet","section-faq-commission-decision-narrow-notes","section-facts-design-handoff-inventory-strips","section-process-print-preparation-embossed-strip","section-cards-material-sample-pockets","section-cards-revision-handoff-feedback-ledges","section-cta-commission-handoff-reply-band","section-testimonials-studio-principles-caption-footnotes","section-features-first-meeting-margin-notes"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-neighborhood-hours-arch","section-content-community-bulletin-announcement-band","section-cards-donation-dropoff-counter-rhythm","section-faq-pickup-options-bank-book","section-form-volunteer-skills-interview-sheet","section-pricing-membership-contribution-ledger","section-process-community-pantry-visit-rail","section-gallery-market-day-wide-centre-plates","section-cta-community-evening-open-envelope","section-testimonials-volunteer-welcome-quoted-broadsheet","section-features-library-volunteer-starter-routes","section-cards-neighborhood-directory-contact-ladders"])artDirectionReflowIds.add(id);

for(const id of ["section-faq-stock-collection-flip-stand","section-facts-tailor-appointment-day-panels","section-pricing-repair-estimate-scope-tabs","section-gallery-object-study-atlas","section-cards-special-order-decision-shelves","section-process-returns-counter-tickets","section-cta-shop-front-question-callout","section-content-materials-care-hanglabel","section-content-first-collection-reading-break","section-form-special-order-ruled-request","section-features-seasonal-shelf-sign-cards","section-features-online-pickup-preparation-pocket","section-testimonials-repair-counter-practice-banner","section-cards-fitting-and-repair-entry-plates"])artDirectionReflowIds.add(id);

for(const id of ["section-cta-groomer-first-visit-salon-ledge","section-facts-boarding-handoff-four-corners","section-process-pet-sitter-access-checkpoints","section-faq-pet-adoption-aftercare-drawer","section-pricing-dog-walker-visit-comparison-book","section-cards-rescue-volunteer-role-crossroads","section-features-foster-room-reading-rail","section-form-pet-grooming-quiet-visit-intake","section-testimonials-training-practice-conversation","section-gallery-pet-boarding-space-photo-index","section-content-cat-visits-quiet-room-folio","section-facts-adoption-meet-join-notice-strip"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-station-information-twin-timetable","section-cta-service-change-corner-notice","section-faq-community-shuttle-accordion-desk","section-process-public-service-request-spine","section-cards-district-services-heading-ledger","section-pricing-community-room-access-rate-matrix","section-features-route-reading-zigzag-milestones","section-content-archive-reading-room-overview-folio","section-gallery-civic-exhibit-contact-sheet-wings","section-testimonials-public-consultation-contrast-leaves","section-form-public-visit-access-question-counter","section-facts-civic-venue-reach-us-mini-switchboard"])artDirectionReflowIds.add(id);

for(const id of ["section-cards-stage-department-scenic-callboard","section-facts-gallery-installation-wide-label-stub","section-process-show-call-cue-to-clear-columns","section-cta-preview-screening-side-admit-ticket","section-faq-exhibition-borrower-open-twin-manual","section-pricing-rehearsal-hours-long-short-strip","section-features-theater-front-house-mini-program","section-gallery-production-design-vertical-twin-contact-rail","section-testimonials-scene-rehearsal-side-note-margin","section-form-program-submission-narrow-spine","section-content-show-program-cover-plate","section-facts-screening-copy-tech-check-spine","section-cards-exhibit-credit-with-companion-panel"])artDirectionReflowIds.add(id);

for(const id of ["section-cards-maker-market-stall-fit-bays","section-facts-grower-market-daily-message-pockets","section-process-harvest-box-pickup-order-receipt","section-cta-farm-stand-after-hours-break-label","section-faq-market-vendor-weather-help-window","section-pricing-subscription-box-calendar-stubs","section-features-food-coop-first-visit-field-notes","section-gallery-market-fresh-display-contact-diagonal","section-form-vendor-market-application-open-fold","section-testimonials-cooperative-grower-note-annotated-quote","section-content-farm-store-season-preview-reading-folio","section-facts-maker-fair-end-of-day-note-rule","section-cards-market-kitchen-order-two-level-plates","section-features-farmbox-texture-handling-side-tabs"])artDirectionReflowIds.add(id);

for(const id of ["section-content-study-retreat-reading-vignette-inset","section-cards-coworking-seat-mode-index-cards","section-facts-focus-room-house-rules-compact-dials","section-cta-writing-retreat-one-page-first-step","section-process-research-room-citation-three-line-sheet","section-faq-silent-study-room-topics-bridge","section-pricing-workspace-trial-stepwise-rate-card","section-features-study-desk-circulating-note-layout","section-gallery-research-notebook-sample-margins-gallery","section-form-coworking-quiet-seat-enquiry-ribbon","section-testimonials-peer-review-annotated-comment-ladder","section-facts-retreat-break-time-mini-balance","section-cards-study-group-quiet-options-slot-switch","section-features-writing-room-before-leaving-edge-sheet"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-hire-desk-collection-two-column-tags","section-cta-repair-booking-corner-punch-card","section-process-workshop-intake-three-tier-checklog","section-faq-tool-library-late-return-split-manual","section-pricing-tool-hire-time-window-margin-notes","section-cards-repair-pickup-two-window-route","section-features-equipment-issue-handover-offset-squares","section-gallery-equipment-bench-inspection-sequence","section-testimonials-maintenance-note-diagnosis-credits-column","section-form-workbench-service-request-clamp-sheet","section-content-repair-studio-before-after-reading-strip","section-facts-service-centre-parts-list-wrap-bands","section-cards-service-item-four-state-bench-grid","section-features-tool-loan-safety-reference-leaf","section-cta-equipment-return-number-ticket-action"])artDirectionReflowIds.add(id);

for(const id of ["section-process-moving-day-room-label-inset-index","section-cards-home-reset-room-service-board","section-facts-relocation-desk-address-change-tags","section-faq-move-planning-bookend-open-cards","section-cta-home-setup-visit-request-bottom-window","section-pricing-home-reset-support-ledger-stack","section-features-downsizing-sorting-drawer-stepfold","section-gallery-home-settle-view-pair-gallery","section-form-room-reset-one-area-intake-riser","section-content-unpack-first-night-lead-and-coda","section-testimonials-relocation-check-in-exchange-margin","section-facts-property-walkthrough-room-notes-reverse","section-cards-home-storage-capture-two-pockets","section-features-moving-week-shared-contact-reference-rail"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-recreation-drop-in-board-postmarks","section-cta-beginner-sports-tryout-outer-corner","section-process-club-session-first-to-last-clock-strip","section-faq-sports-club-guest-visit-ticket-bands","section-pricing-community-league-entry-day-rate-hybrid","section-cards-club-roles-roster-pullout","section-features-club-outing-four-corner-check-leaf","section-gallery-recreation-club-social-space-staggered-windows","section-form-recreation-trial-visit-phone-fold","section-testimonials-club-mentor-question-and-next-step-index","section-content-club-practice-visitor-brief-cover-and-strip","section-facts-venue-check-in-recreation-house-rail","section-cards-recreation-session-mode-looseleaf","section-features-beginner-club-session-closed-loop-list","section-faq-recreation-rain-day-callout-decision-dock"])artDirectionReflowIds.add(id);

for(const id of ["section-facts-chapter-meeting-time-place-panel-rail","section-cards-member-chapter-role-slotted-desk","section-process-committee-agenda-before-during-after-rail","section-cta-join-chapter-note-and-outer-counter","section-faq-association-membership-renewal-page-tabs","section-pricing-membership-options-short-form-matrix","section-features-committee-brief-write-a-decision-leaf","section-gallery-chapter-gathering-visual-program-board","section-form-membership-question-routed-contact-card","section-testimonials-member-assembly-quote-spread-window","section-content-chapter-welcome-short-reading-referral","section-facts-member-workgroup-commitment-scale-notes","section-cards-volunteer-starter-pack-resource-catalog","section-features-association-officer-transition-check-ledge","section-faq-working-group-new-member-ask-first-block"])artDirectionReflowIds.add(id);

for(const id of ["section-gallery-photo-print-contact-proof-aframe","section-facts-print-order-paper-and-size-check","section-cta-framing-desk-bring-the-work-caption","section-cards-photo-session-brief-service-docket","section-faq-print-proof-reading-side-flap","section-pricing-photo-print-edition-three-labels","section-process-framer-piece-measure-protect-handoff","section-features-framing-sample-choices-four-window","section-form-print-project-first-quote-reading-lane","section-testimonials-photo-proof-annotated-reply-corner","section-content-photography-selects-essay-cutout-plate","section-facts-digital-prints-file-check-three-keys","section-cards-artist-edition-delivery-three-compartments","section-features-artist-print-edition-proof-milestone-shelf","section-faq-photo-studio-image-delivery-full-rail"])artDirectionReflowIds.add(id);

for(const id of ["section-content-small-press-release-introduction-spine","section-facts-bookshop-event-seat-info-gutter","section-cta-literary-reading-reserve-margin-stop","section-cards-bookshop-reading-route-pullout-cover","section-faq-author-event-signing-question-covers","section-pricing-bookshop-special-order-edition-checklist","section-process-bookseller-hold-request-press-proof-rail","section-features-literary-event-moderator-question-rail","section-form-independent-author-visit-booking-counterfoil","section-gallery-literary-program-cover-and-detail-spreads","section-testimonials-reading-group-question-response-folios","section-content-book-launch-event-takeaway-endpaper","section-facts-publisher-review-copy-response-tabs","section-cards-publisher-library-order-planning-cards","section-features-book-group-host-closed-reading-brief","section-faq-publisher-return-and-order-bridge-note"])artDirectionReflowIds.add(id);

for(const id of ["section-content-watch-care-bench-card","section-facts-instrument-case-intake-key","section-cta-heirloom-repair-decision-gate","section-cards-precision-repair-triage-workbench","section-faq-watch-intake-open-or-closed-tray","section-pricing-instrument-service-work-order-compare","section-process-jewelry-service-stop-points","section-features-reed-instrument-repair-preflight","section-form-collectible-condition-intake-sidecar","section-gallery-repair-documentation-pair-and-swatch","section-testimonials-repair-scope-customer-notes","section-content-guitar-restoration-scope-edge-label","section-facts-jewelry-collection-ticket-panes","section-features-camera-repair-comparison-drawers","section-faq-clock-workshop-return-guidance","section-cards-ceramic-repair-object-record"])artDirectionReflowIds.add(id);

for(const id of ["section-content-film-program-poster-and-intent-leaf","section-facts-cinema-entry-stub-tiers","section-cta-screening-show-of-interest-marquee","section-cards-film-program-double-feature-deck","section-faq-screening-format-viewing-choices","section-pricing-film-club-pass-spec-sheet","section-process-film-night-partner-projection-handoff","section-features-outdoor-film-weather-plan-cues","section-form-cinema-host-group-screening-slip","section-gallery-screening-room-context-and-detail","section-testimonials-cinema-post-screening-questions","section-content-film-festival-schedule-caption-frame","section-facts-cinema-seat-details-table-tabs","section-features-film-club-host-materials-sidebar","section-faq-cinema-ticket-group-change-drawer","section-cards-film-program-community-companions"])artDirectionReflowIds.add(id);

for(const id of ["section-content-language-access-request-first-read","section-facts-interpreter-visit-callout-stack","section-cta-translation-draft-sample-window","section-cards-localization-review-roles-desk","section-faq-interpreter-booking-use-cases","section-pricing-translation-project-quote-ladder","section-process-interpreter-project-check-in-rail","section-features-plain-language-review-memo","section-form-language-support-request-paired-form","section-gallery-translated-sample-workflow-gallery","section-testimonials-language-support-review-questions","section-content-translated-notice-context-proof","section-facts-bilingual-event-room-source-ledger","section-features-subtitles-playback-device-strip","section-faq-translated-page-maintenance-ledger","section-cards-language-request-contact-routing-switchboard"])artDirectionReflowIds.add(id);

for(const id of ["section-content-energy-advice-community-brief-window","section-facts-community-energy-session-visit-placard","section-cta-neighborhood-energy-question-hour-door","section-cards-community-energy-resident-paths-divider","section-faq-community-energy-decision-timing-desk","section-pricing-energy-advice-scope-comparison-fold","section-process-energy-advice-next-step-foldout","section-features-energy-advice-shared-household-note","section-form-community-energy-advice-desk-enquiry","section-gallery-neighborhood-energy-program-scene-board","section-testimonials-community-energy-session-feedback-slips","section-content-renter-energy-information-interior-note","section-facts-bill-review-question-pins","section-features-community-workshop-room-preparation","section-faq-energy-program-assistance-referral-check","section-cards-energy-workshop-take-home-index"])artDirectionReflowIds.add(id);

for(const id of ["section-content-materials-exchange-usable-offcuts-leaf","section-facts-materials-library-sample-hold-register","section-cta-creative-reuse-bulk-dropoff-preflight-cta","section-cards-materials-exchange-choice-swatchboard","section-faq-materials-donation-acceptance-split-ticket","section-pricing-maker-materials-access-option-counter","section-process-materials-exchange-donation-sort-line","section-features-material-sample-before-commit-cues","section-form-materials-exchange-stock-check-docket","section-gallery-material-library-mood-to-sample","section-testimonials-materials-exchange-maker-questions","section-content-reuse-room-starter-materials-map","section-facts-repair-cafe-materials-table-index","section-features-creative-reuse-storage-shelf-cues","section-faq-sample-room-group-visit-questions","section-cards-makerspace-material-study-reference-drawers"])artDirectionReflowIds.add(id);

for(const id of ["section-content-music-ensemble-start-note-and-stage","section-facts-ensemble-rehearsal-message-dock","section-cta-ensemble-open-rehearsal-observer-slot","section-cards-community-music-rehearsal-path-set","section-faq-ensemble-joining-voice-and-part-guide","section-pricing-ensemble-membership-cost-breakout","section-process-ensemble-program-rehearsal-week-plan","section-features-choir-score-marking-visual-key","section-form-music-group-placement-enquiry-pad","section-gallery-ensemble-concert-space-and-program-board","section-testimonials-ensemble-rehearsal-check-out-notes","section-content-ensemble-concert-night-guest-note","section-facts-concert-tech-setup-arrival-cues","section-features-choir-warmup-preflight-table","section-faq-music-group-season-break-questions","section-cards-music-ensemble-rehearsal-takeaway-pack"])artDirectionReflowIds.add(id);

for(const id of ["section-content-local-shuttle-plan-a-trip-fold","section-facts-neighborhood-shuttle-arrival-board","section-cta-local-ride-access-request-step","section-cards-community-ride-trip-types-station","section-faq-shuttle-missed-pickup-questions","section-pricing-community-ride-fare-comparison-window","section-process-community-ride-schedule-change-receipt","section-features-ride-stop-directions-shortlist","section-form-volunteer-ride-request-brief","section-gallery-local-ride-pickup-landmark-strip","section-testimonials-ride-feedback-trip-clarity-slips","section-content-ride-transfer-connection-reading-note","section-facts-ride-change-message-lines","section-features-neighborhood-shuttle-pretrip-pins","section-faq-shared-ride-items-and-guest-policy","section-cards-regional-shuttle-help-desk-outcomes"])artDirectionReflowIds.add(id);

for(const id of ["section-content-independent-course-overview-syllabus-lens","section-facts-course-session-at-a-glance-registration-slip","section-cta-independent-course-fit-question-side-note","section-cards-independent-course-learning-path-drawer","section-faq-course-recordings-and-session-policy","section-pricing-short-course-enrollment-option-deck","section-process-course-first-day-readiness-line","section-features-independent-course-practice-planner","section-form-independent-course-availability-enquiry","section-gallery-course-studio-context-and-practice-board","section-testimonials-course-session-reflection-tabs","section-content-course-follow-up-reading-bridge","section-facts-course-access-requirements-ledger","section-features-class-instructor-lesson-prep-strips","section-faq-small-course-materials-swap-questions","section-cards-course-after-class-resource-switches"])artDirectionReflowIds.add(id);

for(const id of ["section-content-lighting-showroom-room-first-brief","section-facts-lighting-sample-visit-things-to-bring","section-cta-showroom-lighting-demo-appointment-window","section-cards-lighting-showroom-compare-sample-stations","section-faq-lighting-demo-stock-and-sample-answers","section-pricing-lighting-consult-scope-comparison","section-process-lighting-showroom-compare-at-equal-steps","section-features-decor-sample-at-home-checklist","section-form-lighting-showroom-sample-request-register","section-gallery-decor-showroom-light-and-surface-frames","section-testimonials-showroom-demo-visitor-note-tabs","section-content-lighting-finish-decision-takeaway","section-facts-showroom-delivery-and-collection-logistics","section-features-furniture-showroom-demo-checks","section-faq-furniture-finish-and-fabric-sample-terms","section-cards-showroom-specialty-purchase-questions-desk"])artDirectionReflowIds.add(id);

for(const id of ["section-content-historic-house-tour-story-ribbon","section-facts-historic-house-visit-door-tickets","section-cta-historic-house-visit-group-inquiry","section-cards-heritage-house-visit-reading-choices","section-faq-heritage-house-step-free-visit-questions","section-pricing-heritage-house-visit-choice-comparison","section-process-heritage-site-label-research-trail","section-features-heritage-guided-tour-group-cues","section-form-house-museum-tour-request-form-docket","section-gallery-heritage-house-object-and-room-sequence","section-testimonials-house-museum-post-tour-question-rail","section-content-heritage-garden-visit-before-you-go","section-facts-historic-collection-reading-room-slip","section-features-heritage-volunteer-opening-room-checks","section-faq-house-museum-photo-and-note-policy","section-cards-heritage-tour-follow-up-reference-boxes"])artDirectionReflowIds.add(id);

for(const id of ["section-content-community-food-pickup-welcome-note","section-facts-community-food-pickup-check-in-slip","section-cta-food-pickup-help-before-arrival","section-cards-community-food-program-visit-choices","section-faq-food-program-pickup-plan-questions","section-pricing-community-kitchen-participation-options","section-process-community-food-volunteer-first-shift","section-features-community-food-share-notice-list","section-form-community-food-pickup-private-enquiry","section-gallery-community-kitchen-room-guide-photos","section-testimonials-food-pickup-visitor-feedback-card","section-content-community-food-share-change-notice","section-facts-neighborhood-food-donation-intake-lines","section-features-food-share-shift-end-checklist","section-faq-community-meal-visit-options","section-cards-community-food-share-resource-handoff"])artDirectionReflowIds.add(id);

for(const id of ["section-content-guesthouse-stay-overview-room-window","section-facts-guesthouse-check-in-arrival-plain-keys","section-cta-small-inn-ask-a-date-window","section-cards-guesthouse-room-choices-footnotes","section-faq-guesthouse-early-and-late-arrival-questions","section-pricing-guesthouse-stay-option-counterpanes","section-process-independent-inn-booking-to-arrival","section-features-guesthouse-quiet-hours-and-shared-spaces","section-form-guesthouse-access-route-enquiry","section-gallery-guesthouse-room-and-arrival-scene-strip","section-testimonials-guesthouse-check-in-feedback-cards","section-content-small-inn-shared-room-guest-expectations","section-facts-small-inn-checkout-leave-room-slip","section-features-guesthouse-compare-room-access-details","section-faq-guesthouses-change-room-booking-questions","section-cards-guesthouse-visitor-information-station"])artDirectionReflowIds.add(id);

for(const id of ["section-content-mentor-program-first-conversation-map","section-facts-mentor-program-meeting-details-list","section-cta-mentor-match-question-before-signup","section-cards-mentorship-program-participant-routes","section-faq-mentor-program-goals-and-expectations","section-pricing-mentoring-participation-scope-grid","section-process-mentor-pair-cycle-first-check","section-features-mentor-meeting-questions-prep-deck","section-form-mentoring-program-fit-enquiry","section-gallery-mentoring-program-session-context","section-testimonials-mentor-meeting-next-step-reflections","section-content-mentor-program-contact-boundaries-note","section-facts-mentor-program-coordinator-check-in-keys","section-features-mentoring-program-first-cycle-agreement","section-faq-mentor-program-changing-match-help","section-cards-mentor-coordinator-resource-cutaways"])artDirectionReflowIds.add(id);

for(const id of ["section-content-trail-stewardship-project-first-map","section-facts-trail-volunteer-meeting-area-cues","section-cta-trail-crew-join-a-workday-tile","section-cards-trail-stewardship-volunteer-task-routes","section-faq-trail-workday-weather-and-arrival","section-pricing-trail-program-ways-to-participate","section-process-trail-workday-signin-to-wrap","section-features-trail-crew-day-notice-checklist","section-form-trail-volunteer-crewhost-enquiry","section-gallery-trail-approach-crew-briefing-moodboard","section-testimonials-trail-crew-shift-checkout-feedback","section-content-trail-update-visitor-route-note","section-facts-trail-crew-volunteer-start-readback","section-features-trail-crew-hand-off-cues","section-faq-trail-workday-accommodation-questions","section-cards-trail-stewardship-follow-up-resource-panes"])artDirectionReflowIds.add(id);

for(const id of ["section-content-artist-residency-call-studio-frontpiece","section-facts-artist-residency-application-gate-facts","section-cta-artist-residency-fit-ask-before-applying","section-cards-residency-studio-use-paths-ribbon","section-faq-residency-submission-materials-details","section-pricing-artist-residency-studio-arrangement-grid","section-process-artist-residency-preparation-pack","section-features-artist-residency-stay-planning-cues","section-form-artist-residency-studio-question-intake","section-gallery-residency-studio-room-and-work-detail-strip","section-testimonials-artist-residency-studio-handback-prompts","section-content-artist-residency-public-open-studio-note","section-facts-artist-studio-residency-arrival-keys","section-features-artist-residency-end-of-stay-handoff","section-faq-artist-residency-public-output-questions","section-cards-residency-application-follow-up-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-sign-shop-custom-order-intro-leaf","section-facts-sign-shop-quote-request-keys","section-cta-sign-production-sample-finish-request","section-cards-sign-display-job-type-choice-boards","section-faq-sign-shop-proof-and-revision-details","section-pricing-custom-sign-order-scope-options","section-process-custom-sign-proof-to-pickup-track","section-features-sign-proof-three-things-to-review","section-form-sign-shop-quote-request-intake","section-gallery-sign-shop-context-detail-and-surface","section-testimonials-sign-project-feedback-at-handoff","section-content-custom-graphic-install-day-brief","section-facts-sign-quote-approval-file-labels","section-features-portable-display-take-down-notes","section-faq-sign-shop-pickup-or-delivery-choices","section-cards-sign-project-post-approval-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-recording-studio-session-start-window","section-facts-recording-studio-session-start-keys","section-cta-recording-studio-availability-question","section-cards-recording-studio-session-type-paths","section-faq-recording-studio-files-and-session-prep","section-pricing-recording-studio-booking-scope-panel","section-process-session-recording-start-to-handoff","section-features-recording-studio-take-notes-shortlist","section-form-recording-studio-session-request-brief","section-gallery-recording-studio-session-room-and-notes","section-testimonials-recording-studio-session-close-prompts","section-content-recording-studio-voice-session-guidance","section-facts-recording-studio-delivery-file-checklist","section-features-recording-studio-shared-listen-notes","section-faq-recording-studio-cancel-and-reschedule","section-cards-studio-session-prep-and-followup-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-garden-nursery-plan-a-visit-leaf","section-facts-nursery-visit-stock-availability-keys","section-cta-garden-shop-send-space-photo-request","section-cards-nursery-shopping-paths-and-help","section-faq-nursery-stock-hold-and-pickup","section-pricing-garden-nursery-visit-service-choices","section-process-nursery-reserve-to-pickup-check","section-features-garden-nursery-take-placement-notes","section-form-plant-nursery-stock-request-slip","section-gallery-garden-nursery-item-and-place-photos","section-testimonials-garden-shop-visit-feedback-labels","section-content-garden-shop-container-fit-cue","section-facts-nursery-plant-order-readback-cues","section-features-garden-shop-return-with-label-note","section-faq-independent-nursery-delivery-pickup-change","section-cards-nursery-seasonal-ask-the-desk-choices"])artDirectionReflowIds.add(id);

for(const id of ["section-content-web-studio-project-brief-first-read","section-facts-web-studio-project-start-clarity-facts","section-cta-web-studio-scope-call-slot","section-cards-web-studio-project-type-route-cards","section-faq-web-studio-content-and-review-questions","section-pricing-web-studio-quote-scope-compare","section-process-small-web-studio-draft-to-launch-line","section-features-website-owner-content-handoff-keys","section-form-web-studio-project-enquiry-brief","section-gallery-website-project-context-and-draft-board","section-testimonials-website-owner-launch-feedback-cards","section-content-web-studio-preview-notes-rail","section-facts-website-handoff-contacts-and-roles","section-features-site-refresh-before-and-after-walkthrough","section-faq-web-studio-after-launch-help-questions","section-cards-web-project-next-review-links"])artDirectionReflowIds.add(id);

for(const id of ["section-content-commercial-cleaning-space-scope-lead","section-facts-commercial-cleaning-site-walkthrough-keys","section-cta-commercial-cleaning-walkthrough-request","section-cards-commercial-cleaning-job-scope-options","section-faq-cleaning-site-prep-before-visit","section-pricing-cleaning-quote-frequency-scope-table","section-process-commercial-cleaning-first-week-plan","section-features-cleaning-crew-shift-site-note","section-form-cleaning-site-walkthrough-booking-enquiry","section-gallery-cleaning-quote-room-and-surface-board","section-testimonials-cleaning-visit-review-questions","section-content-cleaning-service-change-notice-caption","section-facts-commercial-cleaning-scope-readback-facts","section-features-cleaning-office-finish-check-notes","section-faq-commercial-cleaning-day-of-service-questions","section-cards-cleaning-service-next-visit-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-floral-studio-event-order-intro","section-facts-floral-order-event-start-keys","section-cta-floral-event-ask-for-color-sample","section-cards-floral-event-order-scope-paths","section-faq-floral-studio-season-and-swap-questions","section-pricing-floral-event-order-quote-compare","section-process-florist-event-order-date-to-handoff","section-features-florist-shared-vision-list","section-form-floral-event-date-enquiry-slip","section-gallery-florist-event-room-and-detail-boards","section-testimonials-floral-event-handoff-review-prompts","section-content-floral-pickup-care-note","section-facts-floral-event-order-count-and-room-map","section-features-floral-event-final-venue-cues","section-faq-florist-event-cancel-or-adjust-questions","section-cards-florist-event-next-note-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-waterfront-marina-visitor-arrival-note","section-facts-waterfront-guest-check-in-keys","section-cta-marina-visitor-request-date-panel","section-cards-marina-office-visitor-route-cards","section-faq-marina-visitor-change-and-access-answers","section-pricing-marina-visitor-service-scope-compare","section-process-marina-office-visit-confirmation-flow","section-features-waterfront-visitor-notice-brief-list","section-form-marina-visitor-office-enquiry","section-gallery-marina-reception-landmark-and-detail-photos","section-testimonials-waterfront-visitor-signage-feedback","section-content-marina-group-guest-plan-caption","section-facts-waterfront-handoff-readback-tickets","section-features-waterfront-visitor-follow-up-checks","section-faq-marina-access-and-shared-areas-questions","section-cards-waterfront-office-contact-next-steps"])artDirectionReflowIds.add(id);

for(const id of ["section-content-astronomy-viewing-night-first-look","section-facts-astronomy-night-arrival-three-cues","section-cta-astronomy-club-ask-about-first-visit","section-cards-night-sky-club-viewing-paths","section-faq-public-astronomy-night-cancel-and-access","section-pricing-astronomy-club-visit-options-sample","section-process-astronomy-club-event-weather-flow","section-features-public-stargazing-first-visitor-notes","section-form-astronomy-club-visit-question-form","section-gallery-night-viewing-guide-scene-and-detail","section-testimonials-astronomy-public-night-visit-reflections","section-content-astronomy-club-indoor-fallback-note","section-facts-public-telescope-night-host-brief-facts","section-features-night-sky-outreach-volunteer-shift-note","section-faq-astronomy-session-gear-and-visitor-questions","section-cards-night-sky-club-next-visit-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-tailor-studio-fitting-first-note","section-facts-tailor-fitting-what-to-bring-cues","section-cta-tailor-alteration-time-check","section-cards-tailoring-service-first-route-types","section-faq-tailor-before-buying-for-alterations","section-pricing-tailor-fitting-service-scope-comparison","section-process-tailor-fitting-to-pickup-route","section-features-tailor-first-fitting-prep-notes","section-form-tailor-fitting-date-enquiry-form","section-gallery-tailor-workshop-garment-and-detail-frames","section-testimonials-tailor-pickup-review-cards","section-content-tailor-garment-repair-scope-note","section-facts-tailoring-order-final-pickup-readback","section-features-tailor-studio-final-care-notes","section-faq-tailor-fittings-change-or-reschedule","section-cards-tailor-fitting-next-visit-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-digital-help-desk-first-visit-note","section-facts-digital-help-clinic-visit-keys","section-cta-digital-skills-help-ask-what-to-bring","section-cards-digital-coaching-topic-route-boards","section-faq-digital-help-desk-password-privacy-questions","section-pricing-digital-skills-program-participation-options","section-process-digital-help-clinic-start-to-practice","section-features-public-device-help-visit-notes","section-form-digital-clinic-ask-a-help-question","section-gallery-digital-skills-clinic-room-and-materials","section-testimonials-digital-help-visit-reflection-card","section-content-digital-class-follow-up-plain-note","section-facts-community-computer-class-next-visit-keys","section-features-public-computer-help-class-reminders","section-faq-digital-help-session-device-options","section-cards-digital-help-desk-follow-up-resource-paths"])artDirectionReflowIds.add(id);

for(const id of ["section-content-family-archive-scan-project-starter","section-facts-family-archive-scan-intake-keys","section-cta-archive-digitization-batch-sample-request","section-cards-family-archive-organize-scan-paths","section-faq-archive-scan-return-and-file-questions","section-pricing-family-archive-scan-quote-scopes","section-process-family-archive-scan-order-to-return","section-features-family-archive-scan-what-to-label","section-form-family-archive-scan-enquiry-intake","section-gallery-family-archive-source-and-detail-photo-plan","section-testimonials-archive-scan-originals-return-review","section-content-archive-digitization-file-handoff-reading-note","section-facts-archive-scan-intake-count-and-labels-readback","section-features-archive-scan-privacy-first-pass-cues","section-faq-family-archive-scan-edit-and-order-questions","section-cards-archive-project-next-stage-resource-cards"])artDirectionReflowIds.add(id);

for(const id of ["section-content-maker-fair-exhibitor-visit-intro","section-facts-maker-fair-vendor-load-in-keys","section-cta-maker-fair-vendor-space-check","section-cards-maker-fair-stall-visit-pathways","section-faq-maker-fair-tables-and-shared-space-rules","section-pricing-maker-fair-stall-scope-compare","section-process-maker-fair-day-check-in-to-open","section-features-maker-fair-visitor-information-checks","section-form-maker-fair-stall-enquiry-brief","section-gallery-maker-fair-stall-and-room-photo-map","section-testimonials-maker-fair-end-of-day-review-notes","section-content-maker-stall-packout-end-of-day-note","section-facts-maker-fair-vendor-confirmation-readback","section-features-maker-fair-shared-display-brief","section-faq-maker-fair-vendor-change-questions","section-cards-maker-fair-vendor-next-note-resources"])artDirectionReflowIds.add(id);

for(const id of ["section-content-movement-studio-first-class-room-intro","section-facts-beginner-studio-class-arrival-keys","section-cta-movement-studio-class-fit-question","section-cards-movement-studio-first-visit-route-cards","section-faq-movement-class-first-visit-prep-questions","section-pricing-movement-studio-class-access-comparison","section-process-movement-class-booking-confirm-to-visit","section-features-studio-visit-what-to-share-privacy-list","section-form-movement-studio-class-enquiry-pane","section-gallery-movement-studio-visit-guide-room-photos","section-testimonials-movement-class-visit-reflection-tabs","section-content-movement-studio-session-change-note","section-facts-movement-class-booking-readback-items","section-features-movement-studio-class-transition-notes","section-faq-movement-studio-class-change-questions","section-cards-movement-studio-visit-details-navigation","section-facts-movement-studio-wait-list-status-stubs","section-process-movement-studio-try-and-choose-next"])artDirectionReflowIds.add(id);

for (const layout of ['studio', 'ticket', 'letter']) artDirectionReflowIds.add('section-form-contact-' + layout);

// Copy comes from the canonical authored catalog, including curated replacements.
// This deliberately does not use the old rotating composition sample kits.
function visibleCopy(value,key=''){
 // Gallery alternatives belong on the images. Captions also have to be visible on the corresponding tile.
 if(key==='photo_settings'&&Array.isArray(value))return value.flatMap(photo=>visibleCopy(photo?.caption));
 if(['type','style','layout','image_url','image_alt','image_alts','url','success_message'].includes(key))return [];
 if(typeof value==='string')return value.trim()&&!/^(?:https?:\/\/|\/(?:assets|uploads|media)\/)/u.test(value)?[normalize(value)]:[];
 if(Array.isArray(value))return value.flatMap(item=>visibleCopy(item,key));
 if(value&&typeof value==='object')return Object.entries(value).flatMap(([name,item])=>visibleCopy(item,name));
 return [];
}

artDirectionReflowIds.add('section-gallery-comparison-workboard');
artDirectionReflowIds.add('section-gallery-whole-image-reader');

function actions(block){
 const entries=block.type==='cards'?block.items:block.type==='pricing'?block.plans:[block];
 return entries.filter(entry=>entry.button?.label&&entry.button?.url).map(entry=>({label:entry.button.label,href:entry.button.url}));
}

test('canonical authored sections survive typed parsing batched saves immutable media and responsive delivery',
 {timeout:240000},async t=>{
 const php=String.raw`
 require 'tests/bootstrap.php';
 require 'tests/Support/BuilderSectionLibraryFixture.php';
 require 'tests/Support/BuilderFixtureDocuments.php';
 $documents=new Tests\Support\BuilderFixtureDocuments();
 $fixture=new Tests\Support\BuilderSectionLibraryFixture();
 try {
  $catalog=App\Services\BuilderAuthoredCatalog::snapshot();
  $requested=array_values(array_unique(array_filter(explode(',',getenv('BUILDER_AUTHORED_IDS')?:''))));
  if($requested!==[]){
   $missing=array_diff($requested,array_column($catalog,'id'));
   if($missing!==[])throw new RuntimeException('Unknown focused authored IDs: '.implode(',',$missing));
   $catalog=array_values(array_filter($catalog,static fn($design)=>in_array($design['id'],$requested,true)));
  }
  $builder=$fixture->app->builder();$pageId=$fixture->source->source->homePageId;
  $ownedPath='/uploads/service-10/authored-fixture.webp';
  $private='AUTHORED_PRIVATE_MEDIA_DESCRIPTION';
  $bytes=file_get_contents('public/assets/builder-demos/studio-hero.webp');
  if($bytes===false||file_put_contents($fixture->source->source->root.$ownedPath,$bytes)===false)throw new RuntimeException('Owned image fixture is unavailable');
  $insert=$fixture->pdo->prepare('INSERT INTO website_assets(id,website_id,public_path,stored_name,alt_text,original_name,size_bytes,mime_type,created_at) VALUES(2,20,?,?,?,?,?,?,?)');
  $insert->execute([$ownedPath,basename($ownedPath),$private,'Owned layout illustration.webp',strlen($bytes),'image/webp','2026-12-05 00:00:00']);
  $owned=[['public_path'=>$ownedPath]];
  $plain=['type'=>'content','heading'=>'Ordinary project information','body'=>'Keep existing ordinary content alongside every authored family.','image_url'=>'','image_alt'=>'','style'=>['layout'=>'stacked','tone'=>'light','spacing'=>'normal']];
  $plainBefore=$builder->sectionPreviewHtml(1,10,$plain);
  $media=[];
  $remember=static function(string $path,string $body)use(&$media):void{
   $size=getimagesizefromstring($body);
   if(!is_array($size))throw new RuntimeException('Unreadable fixture image');
   $record=['base64'=>base64_encode($body),'width'=>$size[0],'height'=>$size[1],'mime'=>$size['mime']];
   if(isset($media[$path])&&$media[$path]!==$record)throw new RuntimeException('Media path changed bytes');
   $media[$path]=$record;
  };
  $remember($ownedPath,$bytes);
  $libraryPaths=App\Services\BuilderLibraryMedia::paths();
  foreach($libraryPaths as $path)$remember($path,App\Services\BuilderLibraryMedia::read($path));
  $libraryAdmitted=App\Services\BuilderLibraryMedia::admitted();
  $images=static function(array $block)use($ownedPath,$bytes):array{
   $found=[];
   $add=static function(string $path,string $alt)use(&$found,$ownedPath,$bytes):void{
    if($path==='')return;
    $body=$path===$ownedPath?$bytes:App\Services\BuilderLibraryMedia::read($path);
    $found[]=['path'=>$path,'checkedPath'=>'/media/'.hash('sha256',$body).'.webp','alt'=>$alt];
   };
   if($block['type']==='gallery'){
    foreach($block['items'] as $index=>$path){
     $add($path,$block['photo_settings'][$index]['alt']??App\Services\BuilderLibraryMedia::alternative($path));
    }
    // Opted-in galleries also render the native fallback views after the grid.
    if(($block['style']['expand_photos']??false)===true)$found=array_merge($found,$found);
   }
   elseif($block['type']==='cards')foreach($block['items'] as $entry)$add($entry['image_url'],$entry['image_alt']);
   elseif($block['type']==='testimonials')foreach($block['quotes'] as $entry)$add($entry['image_url'],$entry['image_alt']);
   elseif($block['type']==='content')$add($block['image_url'],$block['image_alt']);
   return $found;
  };
  $parse=static fn(array $block)=>App\Services\BuilderBlockStack::parse(json_encode([$block],JSON_THROW_ON_ERROR),$owned,'https://platform.example.test')[0];
  $namedTypes=(new ReflectionClass(App\Services\BuilderAuthoredCatalog::class))->getConstant('NAMED_TYPES');
  $identity=new ReflectionMethod(App\Services\BuilderAuthoredCatalog::class,'curationIdentity');
  $cases=[];$seen=[];$types=[];$compatibility=[];$skippedHeroes=0;$negativeCount=0;
  foreach($catalog as $design){
   $seed=$design['content'];$type=$seed['type'];$id=$design['id'];
   if(isset($seen[$id]))throw new RuntimeException('Duplicate canonical authored choice');$seen[$id]=true;
   if($type==='hero'){$skippedHeroes++;continue;}
   if($type==='gallery'&&!$libraryAdmitted)throw new RuntimeException('Gallery appeared before ordinary parser admission');
   $types[$type]=($types[$type]??0)+1;
   if($parse($seed)!==$seed)throw new RuntimeException('Canonical typed fields changed for '.$id);
   $wrongType=$type==='content'?'features':'content';
   if(str_starts_with($id,'section-')||str_starts_with($id,'composition-')){
    if(!App\Services\BuilderCompositionCatalog::supports($id,$type)||App\Services\BuilderCompositionCatalog::supports($id,$wrongType))throw new RuntimeException('Registered type boundary failed for '.$id);
    $wrong=['type'=>$wrongType,'heading'=>'Wrong type probe','style'=>['layout'=>$id],'body'=>'Keep plain content plain.','items'=>['A plain feature']];
    if($parse($wrong)['style']['layout']!=='stacked')throw new RuntimeException('Cross-type layout survived for '.$id);
   }else{
    // The old named-layout parser whitelist is intentionally unchanged. Its
    // curation source guard is typed; do not claim a new runtime policy here.
    if(!is_array($namedTypes)||($namedTypes[$id]??null)!==$type||!$identity->invoke(null,$id,$type,$design)||$identity->invoke(null,$id,$wrongType,$design))throw new RuntimeException('Named curation source identity failed for '.$id);
    $compatibility[]=$id;
   }
   $unknown=$seed;$unknown['style']['layout']='section-'.$type.'-not-a-registered-design';
   if($parse($unknown)['style']['layout']!=='stacked')throw new RuntimeException('Unknown authored layout survived');$negativeCount++;
   if(in_array($type,['cards','content','testimonials','gallery'],true)){
    $foreign=$seed;
    if($type==='cards')$foreign['items'][0]['image_url']='/uploads/service-11/not-owned.webp';
    elseif($type==='testimonials')$foreign['quotes'][0]['image_url']='/uploads/service-11/not-owned.webp';
    elseif($type==='gallery')$foreign['items'][0]='/uploads/service-11/not-owned.webp';
    else $foreign['image_url']='/uploads/service-11/not-owned.webp';
    try{$parse($foreign);throw new RuntimeException('Unowned image survived for '.$id);}catch(App\Services\BuilderPageValidationException $expected){}$negativeCount++;
   }
   $variants=['base'=>$seed];
   $alt='Illustrated green studio with a curved desk, shelving and plants; a layout fixture.';
   if($type==='cards'){
    if(array_filter($seed['items'],static fn(array $entry):bool=>$entry['image_url']!==''))$variants['library-seed']=$seed;
    foreach($variants['base']['items'] as &$entry){$entry['image_url']='';$entry['image_alt']='';}unset($entry);
    foreach(['first-owned','all-owned'] as $mode){
     $variant=$variants['base'];foreach($variant['items'] as $index=>&$entry)if($mode==='all-owned'||$index===0){$entry['image_url']=$ownedPath;$entry['image_alt']=$alt;}unset($entry);$variants[$mode]=$variant;
    }
    if(($design['native_scroll']??false)===true){
     $variant=$variants['base'];foreach($variant['items'] as &$entry)$entry['button']=['label'=>'','url'=>''];unset($entry);$variants['no-actions']=$variant;
     $variant=$variants['base'];$variant['items'][0]['button']=['label'=>'','url'=>''];$variants['first-action-removed']=$variant;
    }
   }elseif($type==='content'){
    if($seed['image_url']!=='')$variants['library-seed']=$seed;
    $variants['base']['image_url']='';$variants['base']['image_alt']='';
    $variant=$variants['base'];$variant['image_url']=$ownedPath;$variant['image_alt']=$alt;$variants['owned']=$variant;
   }elseif($type==='testimonials'){
    if(array_filter($seed['quotes'],static fn(array $entry):bool=>$entry['image_url']!==''))$variants['library-seed']=$seed;
    foreach($variants['base']['quotes'] as &$entry){$entry['image_url']='';$entry['image_alt']='';}unset($entry);
    $variant=$variants['base'];foreach($variant['quotes'] as &$entry){$entry['image_url']=$ownedPath;$entry['image_alt']='Illustrated green studio with a curved desk, shelving and plants; not a portrait of the quoted speaker.';}unset($entry);$variants['owned']=$variant;
   }elseif($type==='gallery'&&($seed['style']['expand_photos']??false)===true){
    $variant=$seed;
    unset($variant['style']['expand_photos']);
    $variant['style']['fit_photos']=true;
    $variants['fit-no-viewer']=$variant;
    foreach([1,3,12] as $count){
     $variant=$seed;
     $variant['items']=$variant['photo_settings']=[];
     for($i=0;$i<$count;$i++){
      $slot=$i%count($seed['items']);
      $variant['items'][]=$seed['items'][$slot];
      $variant['photo_settings'][]=$seed['photo_settings'][$slot]??null;
     }
     $variants['count-'.$count]=$variant;
    }
   }elseif($type==='gallery'&&in_array($id,['section-gallery-expanding-scene-sequence','section-gallery-equal-proof-sheet','section-gallery-chapter-break-essay'],true)){
    foreach([0,1,12] as $count){$variant=$seed;$variant['items']=[];for($i=0;$i<$count;$i++)$variant['items'][]=$seed['items'][$i%count($seed['items'])];$variants['count-'.$count]=$variant;}
   }elseif($type==='form'){
    $variant=$seed;$variant['collect_phone']=!$seed['collect_phone'];$variants[$variant['collect_phone']?'phone-on':'phone-off']=$variant;
   }
   if(in_array($id,['section-content-composite-masthead-flow','section-content-picture-title-masthead','section-features-nested-scope-boundaries','section-features-shared-purpose-compass','section-facts-scope-bookends','section-facts-shared-title-compass','section-process-stage-placards','section-process-preparation-bridge','section-pricing-scope-surround','section-pricing-purpose-headline','section-faq-question-cover','section-faq-stepped-visit-trail'],true)){
    $field=match($type){'facts'=>'facts','process'=>'steps','features'=>'items','faq'=>'entries','pricing'=>'plans',default=>null};
    if($field!==null){$maximum=match($type){'features'=>12,'faq'=>8,default=>6};foreach([1,$maximum] as $count){$variant=$seed;$variant[$field]=[];for($i=0;$i<$count;$i++)$variant[$field][]=$seed[$field][$i%count($seed[$field])];$variants['count-'.$count]=$variant;}}
   }
   if(in_array($id,['section-pricing-scope-surround','section-pricing-purpose-headline'],true)){foreach([0,1,12] as $count){$variant=$seed;foreach($variant['plans'] as $i=>&$plan){$features=$seed['plans'][$i]['features'];$plan['features']=[];for($j=0;$j<$count;$j++)$plan['features'][]=$features[$j%count($features)];}unset($plan);$variants['inclusions-'.$count]=$variant;}}
   if(in_array($id,['section-cards-picture-spine-briefs','section-cards-image-essay-columns','section-cards-subject-caption-spreads','section-cards-image-bookmark-openings','section-cta-action-masthead','section-gallery-reference-canopy','section-gallery-persistent-comparator'],true)){
    if($type==='cards'){
     foreach([1,6] as $count){$variant=$seed;$variant['items']=[];for($i=0;$i<$count;$i++)$variant['items'][]=$seed['items'][$i%count($seed['items'])];$variants['count-'.$count]=$variant;}
     $variant=$variants['base'];foreach($variant['items'] as &$entry)$entry['button']=['label'=>'','url'=>''];unset($entry);$variants['no-actions']=$variant;
     $variant=$variants['base'];$variant['items'][0]['button']=['label'=>'','url'=>''];$variants['first-action-removed']=$variant;
     $variant=$variants['count-6'];foreach($variant['items'] as &$entry){$entry['image_url']='';$entry['image_alt']='';}unset($entry);$variants['six-no-images']=$variant;
    }elseif($type==='gallery'){
     foreach([0,1,12] as $count){$variant=$seed;$variant['items']=[];for($i=0;$i<$count;$i++)$variant['items'][]=$seed['items'][$i%count($seed['items'])];$variants['count-'.$count]=$variant;}
    }elseif($type==='cta'){
     $variant=$seed;$variant['heading']='A useful place to start the next conversation';$variant['body']=trim(str_repeat('Bring the practical details and the question you want to resolve. ',8));$variant['button']['label']='Start a useful conversation';$variants['edited-long']=$variant;
    }
   }
   if(in_array($id,['section-cta-consultation-statement','section-cta-title-led-invitation','section-cta-enquiry-tab-header'],true)){$variant=$seed;$variant['button']=['label'=>'','url'=>''];$variants['no-action']=$variant;}
   if($id==='section-content-artist-residency-call-studio-frontpiece'){
    foreach(['base','owned'] as $mode){
     $variant=$variants[$mode];
     $variant['body']='The print studio has room for two artists to work side by side.';
     $variants[$mode.'-short']=$variant;
    }
   }
   if($id==='section-process-artist-residency-preparation-pack'||$id==='section-faq-artist-residency-public-output-questions'){
    $field=$type==='process'?'steps':'entries';
    foreach($type==='process'?[1,4,5,6]:[1,2,8] as $count){
     $variant=$seed;
     $variant[$field]=[];
     for($i=0;$i<$count;$i++)$variant[$field][]=$seed[$field][$i%count($seed[$field])];
     $variants['count-'.$count]=$variant;
    }
   }
   if($id==='section-form-artist-residency-studio-question-intake'){
    $variant=$seed;
    $variant['submit_label']='Ask about access to the print studio';
    $variants['long-label']=$variant;
   }
   foreach($variants as $mode=>$block)foreach(['light','tint','dark'] as $tone){
    $block['style']['tone']=$tone;
    if($parse($block)!==$block)throw new RuntimeException('Variant typed fields changed for '.$id.' '.$mode);
    $cases[]=['id'=>$id,'type'=>$type,'variant'=>$mode,'tone'=>$tone,'defaultTone'=>$seed['style']['tone'],'content'=>$block,'images'=>$images($block),'nativeScroll'=>($design['native_scroll']??false)===true,'mediaBeforeBody'=>($design['media_before_body']??false)===true];
   }
  }
  if($cases===[])throw new RuntimeException('No authored cases were tested');
  if(App\Services\BuilderAuthoredCatalog::supports('section-content-not-registered','content')||App\Services\BuilderCompositionCatalog::supports('composition-not-registered','cards'))throw new RuntimeException('Unknown registry identity supported');
  // First-fit allocation fills existing pages, including pages created for forms.
  // Each page has at most twelve cases, one native form, and one ordinary block.
  $batches=[];
  $allocation=array_merge(array_values(array_filter($cases,static fn($case)=>$case['type']==='form')),array_values(array_filter($cases,static fn($case)=>$case['type']!=='form')));
  foreach($allocation as $case){
   $placed=false;
   foreach($batches as &$batch)if(count($batch['cases'])<12&&($case['type']!=='form'||!$batch['form'])){$batch['cases'][]=$case;$batch['form']=$batch['form']||$case['type']==='form';$placed=true;break;}unset($batch);
   if(!$placed)$batches[]=['cases'=>[$case],'form'=>$case['type']==='form'];
  }
  $pages=[];
  foreach($batches as $batch){
   $blocks=array_column($batch['cases'],'content');$blocks[]=$plain;
   if(count(array_filter($blocks,static fn($block)=>$block['type']==='form'))>1||count($blocks)>13)throw new RuntimeException('Unsafe fixture batch');
   $builder->saveDraft(1,10,$pageId,['title'=>'Authored catalog audit','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','accent_color'=>'#c62828','block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],1);
   $preview=$fixture->dispatch('GET','/services/10/builder/pages/'.$pageId.'/preview');
   if($preview['status']!==200)throw new RuntimeException('Saved authored preview unavailable');
   $artifact=(new App\Services\BuilderReleaseAssets($fixture->app))->snapshot($builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid',''),$builder->websiteForCustomerService(1,10));
   App\Services\BuilderReleaseAssets::verify($artifact);
   foreach($artifact['files'] as $file=>$body)if(str_starts_with($file,'media/'))$remember('/'.$file,$body);
   foreach([$preview['body'],$artifact['files']['index.html']] as $html)if(str_contains($html,$private)||str_contains($html,'PRIVATE_LIBRARY_ALT'))throw new RuntimeException('Private media metadata leaked');
   $pages[]=['cases'=>$batch['cases'],'preview'=>$documents->capture($preview['body']),'checked'=>$documents->capture($artifact['files']['index.html'])];
  }
  if($builder->sectionPreviewHtml(1,10,$plain)!==$plainBefore)throw new RuntimeException('Ordinary block bytes changed');
  echo json_encode(['pages'=>$pages,'styles'=>$documents->styles(),'media'=>$media,'platformOrigin'=>$fixture->app->config('url'),'pageId'=>$pageId,'types'=>$types,'designs'=>array_sum($types),'cases'=>count($cases),'skippedHeroes'=>$skippedHeroes,'galleryAdmitted'=>$libraryAdmitted,'namedCompatibility'=>$compatibility,'negativeCases'=>$negativeCount,'fieldLimits'=>App\Services\FormService::FIELD_LIMITS,'plain'=>$plain,'selection'=>$requested],JSON_THROW_ON_ERROR);
 }finally{$fixture->close();}
 `;
 const data=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{
  cwd:root,encoding:'utf8',maxBuffer:64*1024*1024,
 }));
 const readDocument=fixtureDocumentReader(data.styles);
 const ids=new Set(data.pages.flatMap(batch=>batch.cases.map(item=>item.id)));
 assert.equal(ids.size,data.designs);
 assert.equal(data.pages.reduce((sum,batch)=>sum+batch.cases.length,0),data.cases);
 if(!data.selection.length){
  for(const type of ['cards','process','pricing','content','cta','facts','faq','features','form','testimonials'])assert.ok(data.types[type]>0,'actual catalog covers '+type);
  assert.equal(Boolean(data.types.gallery),data.galleryAdmitted,'gallery admission is an explicit owner gate');
 }else assert.deepEqual([...ids].sort(),data.selection.slice().sort(),'every requested real design is tested');
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
 t.after(()=>browser.close());
 const report={designs:data.designs,cases:data.cases,batches:data.pages.length,types:data.types,selection:data.selection,
  widths:[320,768,1200],tones:['light','tint','dark'],outputs:['preview','checked'],renders:0,enlargedReflows:0,
  skippedHeroes:data.skippedHeroes,galleryAdmitted:data.galleryAdmitted,immutableMediaFiles:Object.keys(data.media).filter(path=>path.startsWith('/media/')).length,
  sourceNegativeCases:data.negativeCases,namedCompatibility:data.namedCompatibility,
  namedPolicy:'Legacy runtime whitelist retained; typed curation source guard checked separately.',
  status:'Backend fixture evidence only; no editor integration or new accepted inventory claimed.',
  caseInventory:data.pages.flatMap((batch,batchIndex)=>batch.cases.map((item,index)=>({batch:batchIndex,index,id:item.id,type:item.type,variant:item.variant,tone:item.tone,images:item.images.length,collectPhone:item.type==='form'?item.content.collect_phone:null,nativeScroll:item.nativeScroll}))),
  screenshots:[],checks:[]};
 const screenshotModes=new Map();
 for(const batch of data.pages)for(const item of batch.cases)if(item.images.length&&item.variant!=='base'&&!screenshotModes.has(item.id))screenshotModes.set(item.id,item.variant);
 for(const width of report.widths){
  const page=await browser.newPage({viewport:{width,height:900}});
  page.setDefaultTimeout(7000);
  let current='';const unexpected=[];const pageErrors=[];
  page.on('pageerror',error=>pageErrors.push(error.message));
  const platformOrigin=new URL(data.platformOrigin).origin;
  const allowedOrigins=new Set([origin,platformOrigin]);
  const formAttemptScript=readFileSync(new URL('../../public/assets/builder-form-attempt.js',import.meta.url));
  await page.route('**/*',route=>{
   const request=route.request(),url=new URL(request.url());
   if(request.method()!=='GET'){unexpected.push(request.method()+' '+url.href);return route.abort();}
   if(url.origin===origin&&url.pathname==='/case')return route.fulfill({contentType:'text/html',body:current});
   if(url.href===platformOrigin+'/assets/builder-form-attempt.js'&&request.resourceType()==='script'){
    return route.fulfill({contentType:'application/javascript',body:formAttemptScript});
   }
   if(allowedOrigins.has(url.origin)&&Object.hasOwn(data.media,url.pathname)){
    const media=data.media[url.pathname];return route.fulfill({contentType:media.mime,body:Buffer.from(media.base64,'base64')});
   }
   if(url.origin===origin&&url.pathname==='/favicon.ico')return route.fulfill({status:204});
   unexpected.push(url.href);return route.abort();
  });
  for(const [batchIndex,batch] of data.pages.entries())for(const kind of report.outputs){
   current=readDocument(batch[kind]);await page.goto(origin+'/case?batch='+batchIndex+'&kind='+kind);
   const blocks=page.locator('[data-builder-block]');
   assert.equal(await blocks.count(),batch.cases.length+1,'every case plus the ordinary block reaches '+kind);
   assert.equal(await page.locator('form.contact-form').count(),kind==='checked'?batch.cases.filter(item=>item.type==='form').length:0,'one live form at most');
   // Lazy images in lower blocks must decode too, rather than merely have boxes.
   await page.locator('[data-builder-block] img').evaluateAll(async images=>{
    images.forEach(image=>image.loading='eager');
    await Promise.all(images.map(image=>Promise.race([image.decode(),new Promise((_,reject)=>setTimeout(()=>reject(new Error('Actual image bytes did not decode')),5000))])));
   });
   for(const [index,item] of batch.cases.entries())if(item.type==='faq'){
    const first=blocks.nth(index).locator('summary').first();
    await first.focus();await first.press('Enter');
    assert.equal(await first.evaluate(summary=>summary.parentElement.open),true,'native Enter opens '+item.id);
    const mixed=await blocks.nth(index).evaluate(block=>{
     const fields=Array.from(block.querySelectorAll('summary,.builder-faq-entries .content-copy')).map(field=>{
      if(!field.matches('summary')&&!field.closest('details')?.open)return[];
      const range=document.createRange();range.selectNodeContents(field);
      return Array.from(range.getClientRects()).filter(r=>r.width&&r.height).map(r=>({left:r.left,right:r.right,top:r.top,bottom:r.bottom}));
     });
     const collisions=[];
     for(let a=0;a<fields.length;a++)for(let b=a+1;b<fields.length;b++)for(const x of fields[a])for(const y of fields[b])if(Math.min(x.right,y.right)-Math.max(x.left,y.left)>1&&Math.min(x.bottom,y.bottom)-Math.max(x.top,y.top)>1)collisions.push([a,b]);
     return{collisions,overflow:fields.flat().some(r=>r.left<0||r.right>innerWidth+1)};
    });
    assert.deepEqual(mixed,{collisions:[],overflow:false},'mixed disclosure text fits without collisions '+item.id+' '+width);
    if(process.env.BUILDER_AUTHORED_EVIDENCE&&kind==='checked'&&item.variant==='base'&&item.tone===item.defaultTone&&width!==768){mkdirSync(process.env.BUILDER_AUTHORED_EVIDENCE,{recursive:true});await blocks.nth(index).screenshot({path:resolve(process.env.BUILDER_AUTHORED_EVIDENCE,`${item.id}-mixed-${width}.png`)});}
    await first.press('Space');
    assert.equal(await first.evaluate(summary=>summary.parentElement.open),false,'native Space closes '+item.id);
   }
   await page.locator('[data-builder-block] details').evaluateAll(items=>items.forEach(item=>item.open=true));
   // Establish keyboard modality, then inspect every real action/focus target in
   // one browser evaluation. No link is activated and no form is submitted.
   await page.keyboard.press('Tab');
   const actual=await page.locator('[data-builder-block]').evaluateAll(elements=>{
    const rgb=value=>{const values=value.match(/[\d.]+/g)?.map(Number)||[];if(values.length<3)throw new Error('Unsupported computed color: '+value);return values;};
    const blend=(front,back)=>{const alpha=front[3]??1;return front.slice(0,3).map((value,index)=>value*alpha+back[index]*(1-alpha));};
    const background=node=>{const ancestors=[];for(let n=node;n;n=n.parentElement)ancestors.unshift(n);let color=[255,255,255];for(const ancestor of ancestors){const style=getComputedStyle(ancestor);if(style.backgroundImage!=='none')throw new Error('Contrast needs a solid-text-surface review');color=blend(rgb(style.backgroundColor),color);}return color;};
    const luminance=rgbValues=>rgbValues.map(value=>{const v=value/255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((sum,value,index)=>sum+value*[.2126,.7152,.0722][index],0);
    const ratio=(a,b)=>{const first=luminance(a),second=luminance(b);return(Math.max(first,second)+.05)/(Math.min(first,second)+.05);};
    const visible=node=>getComputedStyle(node).visibility!=='hidden'&&node.getClientRects().length>0;
    return elements.map(element=>{
     const overflow=[];const contrast=[];const focus=[];
     for(const node of [element,...element.querySelectorAll('*')]){
      const style=getComputedStyle(node);
      const inlineContents=style.display==='contents'&&style.visibility!=='hidden'&&Array.from(node.childNodes).some(child=>child.nodeType===Node.TEXT_NODE&&child.textContent.trim());
      if((!visible(node)&&!inlineContents)||['BR','IMG','INPUT','TEXTAREA'].includes(node.tagName))continue;
      const nativeScroller=style.overflowX==='auto'||style.overflowX==='scroll';
      if(style.display!=='contents'&&!nativeScroller&&node.scrollWidth>node.clientWidth+1&&style.display!=='inline')overflow.push({tag:node.tagName,class:node.className,scroll:node.scrollWidth,client:node.clientWidth});
      const directText=Array.from(node.childNodes).some(child=>child.nodeType===Node.TEXT_NODE&&child.textContent.trim());
      if(directText&&!node.matches(':disabled')){
       const bg=background(node),fg=blend(rgb(style.color),bg);contrast.push({text:node.textContent.slice(0,100),ratio:ratio(fg,bg),minimum:parseFloat(style.fontSize)>=24||(parseFloat(style.fontSize)>=18.66&&parseFloat(style.fontWeight)>=700)?3:4.5});
      }
     }
     for(const target of element.querySelectorAll('a[href],button:not(:disabled),summary,input:not([type="hidden"]),textarea,[tabindex]')){
      if(!visible(target))continue;target.focus();const style=getComputedStyle(target),box=target.getBoundingClientRect();
      focus.push({tag:target.tagName,height:box.height,width:box.width,active:target===document.activeElement,tabIndex:target.tabIndex,outline:parseFloat(style.outlineWidth),outlineStyle:style.outlineStyle});
     }
     const entryList=element.querySelector('.builder-structured-list,.builder-pricing-list,.builder-fact-list,.builder-faq-entries,.feature-list,.gallery-grid');
     return {id:element.dataset.layout,tone:element.dataset.tone,text:element.textContent,overflow,contrast,focus,
      className:element.className,entryCount:entryList?.children.length??0,
      actions:Array.from(element.querySelectorAll('a[href]')).map(anchor=>({label:anchor.textContent.trim(),href:anchor.getAttribute('href')})),
      images:Array.from(element.querySelectorAll('img')).map(image=>({src:image.getAttribute('src'),alt:image.getAttribute('alt'),complete:image.complete,width:image.naturalWidth,height:image.naturalHeight})),
      answers:Array.from(element.querySelectorAll('details')).map(details=>({open:details.open,visible:visible(details.querySelector('.content-copy')),height:details.querySelector('.content-copy').getBoundingClientRect().height})),
      hasContent:Boolean(element.querySelector('.builder-block-copy .content-copy')),hasForm:Boolean(element.querySelector('.contact-form'))};
    });
   });
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,kind+' document fits '+width);
   for(const [index,item] of batch.cases.entries()){
    const result=actual[index],block=blocks.nth(index),label=`${item.id} ${item.variant} ${item.tone} ${kind} ${width}`;
    assert.equal(result.id,item.id,label+' stable identity at global block index');
    assert.equal(result.tone,item.tone,label+' selected tone');
    // Empty galleries deliberately omit their grid instead of reserving blank tiles.
    if(item.id.startsWith('section-'))assert.equal(await block.locator('[data-builder-authored-design]').count(),item.type==='gallery'&&item.content.items.length===0?0:1,label+' authored grid decoration matches its actual content');
    if(item.mediaBeforeBody&&item.images.length){assert.equal(await block.locator('.builder-block-copy > .hero-image').count(),1,label+' reviewed image stays in the reading flow');assert.equal(await block.locator('.builder-block-copy > .content-copy').evaluate(el=>el.previousElementSibling?.classList.contains('hero-image')),true,label+' image precedes prose without changing typed fields');}
    const text=normalize(result.text);for(const value of visibleCopy(item.content))assert.ok(text.includes(value),label+' complete authored text: '+value);
    assert.deepEqual(result.overflow,[],label+' cells and text fit');
    for(const metric of result.contrast)assert.ok(metric.ratio+.01>=metric.minimum,label+' contrast '+JSON.stringify(metric));
    for(const target of result.focus){
     assert.ok(target.active&&target.tabIndex>=0&&target.outline>=3&&target.outlineStyle!=='none',label+' visible native focus '+JSON.stringify(target));
     assert.ok(target.height>=44&&target.width>=44,label+' native target size '+JSON.stringify(target));
    }
    assert.deepEqual(result.actions,actions(item.content),label+' authored action labels/URLs');
    if(['cards','process','pricing','facts','faq','testimonials','cta'].includes(item.type))assert.ok(result.className.split(/\s+/).includes('builder-'+item.type),label+' actual typed renderer');
    const fields={cards:'items',process:'steps',pricing:'plans',facts:'facts',faq:'entries',features:'items',gallery:'items',testimonials:'quotes'};
    if(fields[item.type])assert.equal(result.entryCount,item.content[fields[item.type]].length,label+' every typed entry');
    if(item.type==='content')assert.equal(result.hasContent,true,label+' actual prose renderer');
    if(item.type==='gallery'&&item.content.photo_settings){
     const tiles=await block.locator('.gallery-card').evaluateAll(nodes=>nodes.map(node=>{
      const caption=node.querySelector('.gallery-caption');
      return caption?.getClientRects().length ? caption.textContent : '';
     }));
     assert.deepEqual(tiles,item.content.photo_settings.map(photo=>photo?.caption||''),label+' every visible tile caption');
     const count=item.content.style.expand_photos ? item.content.items.length : 0;
     assert.equal(await block.locator('.gallery-card > button.gallery-zoom').count(),count,label+' photo controls');
     assert.equal(await block.locator('[data-gallery-view][popover] > img').count(),count,label+' uncropped views');
    }
    assert.equal(result.images.length,item.images.length,label+' expected image count');
    for(const [imageIndex,expected] of item.images.entries()){
     const image=result.images[imageIndex],path=new URL(image.src,origin).pathname;
     assert.equal(path,kind==='checked'?expected.checkedPath:expected.path,label+' immutable checked or owned preview source');
     const bytes=data.media[path];assert.ok(bytes,label+' source is in exact local media map');
     assert.equal(image.alt,expected.alt,label+' authored or approved descriptive alternative');
     assert.ok(image.complete&&image.width===bytes.width&&image.height===bytes.height,label+' actual decoded image bytes');
     assert.ok(!image.alt.includes('PRIVATE_'),label+' private metadata fence');
    }
    if(item.type==='faq')assert.ok(result.answers.length===item.content.entries.length&&result.answers.every(answer=>answer.open&&answer.visible&&answer.height>0),label+' all answers visible when opened');
    if(item.type==='form'){
     assert.equal(result.hasForm,true,label+' native form workspace');
     const form=block.locator('.contact-form');const submit=form.locator('button');
     assert.equal(await submit.textContent(),item.content.submit_label);
     const fields=await form.locator('label').evaluateAll(labels=>labels.map(node=>node.getBoundingClientRect().toJSON()));
     for(const [index,a] of fields.entries()){
      for(const b of fields.slice(index+1)){
       assert.ok(Math.min(a.right,b.right)-Math.max(a.left,b.left)<=1||Math.min(a.bottom,b.bottom)-Math.max(a.top,b.top)<=1,
        label+' contact fields have separate writing areas');
      }
     }
     for(const field of ['name','email','message']){
      const control=form.locator('[name="'+field+'"]');assert.equal(await control.getAttribute('required'),'');
      assert.equal(await control.getAttribute('maxlength'),String(data.fieldLimits[field]));
     }
     assert.equal(await form.locator('input[name="phone"]').count(),item.content.collect_phone?1:0,label+' phone variant');
     if(item.content.collect_phone){assert.equal(await form.locator('input[name="phone"]').getAttribute('type'),'tel');assert.equal(await form.locator('input[name="phone"]').getAttribute('required'),null);}
     assert.ok(normalize(await form.textContent()).includes('The website owner receives the details you enter so they can reply.'),label+' handling note');
     if(kind==='preview'){
      assert.equal(await block.locator('form').count(),0);assert.equal(await submit.isDisabled(),true);assert.equal(await submit.getAttribute('type'),'button');
      assert.ok(text.includes('Sending is off in preview.'));assert.equal(await form.locator('[name="contact_extra"]').count(),0);
     }else{
      assert.equal(await form.evaluate(element=>element.tagName),'FORM');assert.equal(await form.getAttribute('method'),'post');
      const action=new URL(await form.getAttribute('action'));assert.equal(action.origin,new URL(data.platformOrigin).origin);assert.equal(action.pathname,'/forms/submit/20/'+data.pageId);
      assert.equal(await submit.isDisabled(),false);assert.equal(await submit.getAttribute('type'),'submit');
      assert.equal(await form.locator('input[type="hidden"][name="contact_extra"]').inputValue(),'');
     }
    }
    if(item.nativeScroll){
     const gallery=block.getByRole('region',{name:item.type==='cards'?'Card choices':'Photo gallery',exact:true});assert.equal(await gallery.count(),1);assert.equal(await gallery.getAttribute('tabindex'),'0');
     await gallery.evaluate(element=>element.scrollLeft=0);await gallery.focus();
     if(await gallery.evaluate(element=>element.scrollWidth>element.clientWidth+1)){
      await gallery.press('ArrowRight');
      await gallery.evaluate(element=>new Promise((resolve,reject)=>{const start=performance.now();const check=()=>{if(element.scrollLeft>0)return resolve(true);if(performance.now()-start>1500)return reject(new Error('Native ArrowRight did not move the section rail'));requestAnimationFrame(check);};check();}));
     }
     assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,label+' native scroll stays internal');
     await gallery.evaluate(element=>element.scrollLeft=0);
    }
    if(item.id==='section-faq-question-opening-reading'&&width===1200){
     const recovery=await block.evaluate(section=>{if(!CSS.supports('selector(details::details-content)'))return null;return [...section.querySelectorAll('details')].map(detail=>{const q=detail.querySelector('summary').getBoundingClientRect(),answer=detail.querySelector('.content-copy'),box=answer.getBoundingClientRect(),ranges=[];const walk=document.createTreeWalker(answer,NodeFilter.SHOW_TEXT);let node;while(node=walk.nextNode()){const range=document.createRange();range.selectNodeContents(node);for(const r of range.getClientRects())if(r.width>1&&r.height>1)ranges.push({left:r.left,top:r.top});}return{beside:ranges.some(r=>r.top<q.bottom&&r.left>=q.right),recovered:ranges.some(r=>r.top>q.bottom+1&&Math.abs(r.left-(box.left+parseFloat(getComputedStyle(answer).paddingLeft)))<1)};});});
     if(recovery)for(const answer of recovery){assert.ok(answer.beside,'answer begins beside its own question');assert.ok(answer.recovered,'answer recovers its full reading measure below the question');}
    }
    if(['section-cards-picture-edge-headlines','section-cards-invitation-first-briefs'].includes(item.id)&&width===1200){
     const cards=await block.evaluate(section=>[...section.querySelectorAll('.builder-entry')].map(entry=>{const box=selector=>{const n=entry.querySelector(selector);if(!n)return null;const r=n.getBoundingClientRect();return{left:r.left,right:r.right,top:r.top,bottom:r.bottom,font:parseFloat(getComputedStyle(n).fontSize),background:getComputedStyle(n).backgroundColor};};return{heading:box('h3'),body:box('.content-copy'),action:box('.builder-entry-action'),image:box('img')};}));
     for(const card of cards){
      if(item.id==='section-cards-picture-edge-headlines'&&card.image){
       assert.ok(card.heading.left<card.image.left&&card.heading.right>card.image.left,'the subject bridges the image edge');
       assert.ok(card.heading.top>=card.image.top&&card.heading.bottom<=card.image.bottom,'the subject stays within its own image stage');
       assert.ok(card.body.top>=card.image.bottom&&card.action.top>=card.image.bottom,'complete brief and action follow outside the image');
       assert.notEqual(card.heading.background,'rgba(0, 0, 0, 0)','the heading has its own opaque reading surface');
      }else if(item.id==='section-cards-invitation-first-briefs'){
       assert.ok(card.action.font>card.heading.font*1.4,'the actual enquiry link carries the primary visual role');
       assert.ok(card.action.bottom<=card.heading.top&&card.action.bottom<=card.body.top,'subject and preparation explain the invitation below it');
      }
     }
    }
    if(item.id==='section-process-artist-residency-preparation-pack'&&width===1200){
     const steps=await block.locator('.builder-structured-list>.builder-entry').evaluateAll(
      nodes=>nodes.map(node=>node.getBoundingClientRect().toJSON())
     );
     for(let i=1;i<steps.length;i+=2){
      assert.ok(steps[i].left>=steps[i-1].right&&Math.abs(steps[i].top-steps[i-1].top)<1,label+' two separate preparation cards');
     }
     if(steps.length>1&&steps.length%2===1){
      assert.ok(steps.at(-1).width>=steps[0].width+steps[1].width,label+' unpaired final step spans both columns');
     }
    }
    if(item.id==='section-content-reference-spine-reading'&&width===1200&&item.images.length){
     const spine=await block.evaluate(section=>{const box=selector=>{const r=section.querySelector(selector).getBoundingClientRect();return{left:r.left,right:r.right,top:r.top,bottom:r.bottom};};return{heading:box('h2'),image:box('.hero-image'),before:box('.builder-reading-before'),after:box('.builder-reading-after')};});
     assert.ok(spine.before.right<spine.heading.left&&spine.heading.right<spine.after.left,'the shared reference sits between two complete reading measures');
     assert.ok(Math.abs(spine.before.top-spine.after.top)<1,'both outer readings begin at the shared spine');
     assert.ok(Math.abs(spine.heading.left-spine.image.left)<1&&Math.abs(spine.heading.right-spine.image.right)<1,'title and image occupy one reference spine');
     assert.ok(spine.image.top>=spine.heading.bottom&&spine.image.top-spine.heading.bottom<33,'the image follows its title without an artificial empty track');
    }
    if(item.id==='section-content-handover-marginal-record'&&width===1200){
     const correspondence=await block.evaluate(section=>{const record=node=>{const r=node.getBoundingClientRect();return{top:r.top,left:r.left,right:r.right,font:parseFloat(getComputedStyle(node).fontSize)};};return{main:[...section.querySelectorAll('.builder-reading-before>p')].map(record),notes:[...section.querySelectorAll('.builder-reading-after>p')].map(record)};});
     assert.equal(correspondence.main.length,3);assert.equal(correspondence.notes.length,3);
     for(let row=0;row<3;row++){assert.ok(Math.abs(correspondence.main[row].top-correspondence.notes[row].top)<1,'reference note aligns with its source passage');assert.ok(correspondence.main[row].right<correspondence.notes[row].left,'reference has a distinct margin');assert.ok(correspondence.main[row].font>correspondence.notes[row].font,'main reading retains visual priority');}
    }
    if(item.id==='section-process-gathering-planning-cycle'){
     assert.equal(await block.getByRole('list').count(),1,'cycle retains a native ordered list');
     assert.equal(await block.getByRole('listitem').count(),6,'six real stages remain accessible');
     const geometry=await block.evaluate(section=>{const box=node=>{const r=node.getBoundingClientRect();return{left:r.left,top:r.top,right:r.right,bottom:r.bottom,cx:(r.left+r.right)/2};};return{heading:box(section.querySelector('h2')),stages:[...section.querySelectorAll('.builder-entry')].map(box)};});
     const q=geometry.stages;
     if(width===1200){
      assert.ok(q[0].top<q[1].top&&q[1].top<q[2].top&&q[2].top<q[3].top,'cycle proceeds down its right side');
      assert.ok(Math.abs(q[4].top-q[2].top)<1&&Math.abs(q[5].top-q[1].top)<1,'review returns up the left side');
      assert.ok(q[5].right<q[0].left&&q[0].right<q[1].left,'stages surround the shared purpose');
      assert.ok(Math.abs(geometry.heading.cx-q[0].cx)<1,'purpose and opening stage share the cycle centre');
     }else{
      for(let step=1;step<q.length;step++){assert.ok(q[step].top>=q[step-1].bottom,'narrow stages read in source order');assert.ok(Math.abs(q[step].left-q[0].left)<1,'narrow cycle is one reading sequence');}
     }
    }
    if(item.id==='section-cards-outline-enquiry-pockets'){
     const images=await block.locator('.builder-entry-image').evaluateAll(nodes=>nodes.map(image=>{const bounds=image.getBoundingClientRect();const unit=parseFloat(getComputedStyle(document.documentElement).fontSize);return{width:bounds.width,height:bounds.height,unit,fit:getComputedStyle(image).objectFit};}));
     for(const image of images){assert.ok(image.width<=22*image.unit+1,'enquiry reference remains compact');assert.ok(image.height<=14*image.unit+1,'reference image cannot dominate the enquiry choices');assert.equal(image.fit,'contain','complete uploaded reference remains visible');}
    }
    if(item.id==='section-gallery-sticky-image-leaves'&&width===1200&&item.tone===item.defaultTone){
     await page.evaluate(()=>scrollTo({top:0,behavior:'instant'}));
     const anchors=await block.locator('.gallery-card').evaluateAll(cards=>cards.map(card=>scrollY+card.getBoundingClientRect().top));
     for(const [leaf,anchor] of anchors.entries()){
      await page.evaluate(top=>scrollTo({top:Math.max(0,top-24),behavior:'instant'}),anchor);
      const exposure=await block.locator('img').nth(leaf).evaluate(img=>{const r=img.getBoundingClientRect();return{whole:r.top>=-1&&r.bottom<=innerHeight+1,topmost:document.elementFromPoint(r.left+r.width/2,r.top+r.height/2)===img,fit:getComputedStyle(img).objectFit};});
      assert.deepEqual(exposure,{whole:true,topmost:true,fit:'contain'},label+' each whole leaf is reachable in ordinary document scrolling');
     }
     await page.evaluate(()=>scrollTo({top:0,behavior:'instant'}));
    }
    if(item.id==='section-gallery-persistent-comparator'&&width===1200&&item.tone===item.defaultTone&&item.content.items.length>1&&['base','count-12'].includes(item.variant)){
     const reference=block.locator('.gallery-card img').first(),last=block.locator('.gallery-card img').last();
     const target=await last.evaluate(image=>scrollY+image.getBoundingClientRect().top-32);
     await page.evaluate(top=>scrollTo({top,behavior:'instant'}),target);
     const a=await reference.boundingBox(),b=await last.boundingBox();
     assert.ok(a&&b&&a.y>=0&&a.y+a.height<=900&&a.x+a.width<b.x,'whole reference remains beside a later comparison image: '+label);
     await page.evaluate(()=>scrollTo({top:0,behavior:'instant'}));
    }
    if(process.env.BUILDER_AUTHORED_EVIDENCE&&kind==='checked'&&item.tone===item.defaultTone&&width!==768&&(item.variant==='base'||screenshotModes.get(item.id)===item.variant)){
     mkdirSync(process.env.BUILDER_AUTHORED_EVIDENCE,{recursive:true});
     await page.evaluate(()=>document.activeElement?.blur());
     if(item.nativeScroll){
      const region=block.locator('[data-builder-authored-design][tabindex]');
      // Native key scrolling may continue after its first positive movement.
      // Wait for it to settle before capturing the initial layout.
      await region.evaluate(element=>new Promise((resolve,reject)=>{
       const start=performance.now();let last=element.scrollLeft,stable=start;
       const frame=()=>{const now=performance.now();if(element.scrollLeft!==last){last=element.scrollLeft;stable=now;}
        if(now-stable>=120)return resolve(true);if(now-start>3000)return reject(new Error('Native section scrolling did not settle'));requestAnimationFrame(frame);};frame();
      }));
      await region.evaluate(element=>element.scrollTo({left:0,behavior:'instant'}));
      assert.equal(await region.evaluate(element=>element.scrollLeft),0,'initial-state screenshot starts at the first item');
     }
     // A tall locator screenshot scrolls its centre into view, pinning sticky
     // headings midway through the evidence. Clip the real document at its
     // initial scroll position so running headers start at their own stage.
     await page.evaluate(()=>scrollTo({top:0,behavior:'instant'}));
     const clip=await block.boundingBox();assert.ok(clip,'actual section bounds are available');
     const name=`${item.id}-${item.variant}-${width}.png`;await page.screenshot({path:resolve(process.env.BUILDER_AUTHORED_EVIDENCE,name),fullPage:true,clip});report.screenshots.push(name);
    }
    if(artDirectionReflowIds.has(item.id)){
     const originalSize=await page.evaluate(()=>document.documentElement.style.fontSize);
     await page.evaluate(()=>document.documentElement.style.fontSize='32px');
     const fractures=await block.evaluate(element=>{
      const failures=[],walker=document.createTreeWalker(element,NodeFilter.SHOW_TEXT);let text;
      while(text=walker.nextNode())for(const word of text.textContent.matchAll(/[\p{L}\p{N}]+/gu)){
       const range=document.createRange();range.setStart(text,word.index);range.setEnd(text,word.index+word[0].length);
       const boxes=[...range.getClientRects()].filter(box=>box.width>0&&box.height>0);
       if(boxes.length>1||boxes.some(box=>box.left<-.5||box.right>innerWidth+.5))failures.push(word[0]);
      }
      return failures;
     });
     assert.deepEqual(fractures,[],label+' enlarged text retains complete words within the viewport');
     await page.evaluate(size=>document.documentElement.style.fontSize=size,originalSize);
     report.enlargedReflows++;
    }
    report.renders++;
   }
   const ordinary=actual.at(-1);assert.equal(ordinary.id,'stacked');assert.ok(normalize(ordinary.text).includes(data.plain.body));assert.deepEqual(ordinary.overflow,[],'ordinary block keeps fitting');
   report.checks.push({width,kind,batch:batchIndex,cases:batch.cases.length,complete:true});
  }
  assert.deepEqual(unexpected,[],'only exact fixture documents, approved media, and the first-party form helper are requested');
  assert.deepEqual(pageErrors,[],'rendered authored pages produce no browser errors');
  await page.close();
 }
 assert.equal(report.renders,data.cases*report.widths.length*report.outputs.length);
 if(process.env.BUILDER_AUTHORED_EVIDENCE){mkdirSync(process.env.BUILDER_AUTHORED_EVIDENCE,{recursive:true});writeFileSync(resolve(process.env.BUILDER_AUTHORED_EVIDENCE,'authored-render-audit.json'),JSON.stringify(report,null,2)+'\n');}
 t.diagnostic(JSON.stringify({designs:report.designs,cases:report.cases,batches:report.batches,renders:report.renders,enlargedReflows:report.enlargedReflows,types:report.types,galleryAdmitted:report.galleryAdmitted,status:report.status}));
});
