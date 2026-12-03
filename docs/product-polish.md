# Product experience and polish

SiteCritter should feel like one product. Its customer panel should make the
next useful action obvious, keep the selected website in view, and let people
finish everyday work without learning hosting terminology or opening Builder.
Source tests and successful deployment do not establish that the whole product
is ready for a novice to use end to end.

## Shared presentation

`panel-product.css` is the private-panel presentation layer over the existing
accessible palette and native controls. It defines the shell, typography,
spacing, action hierarchy, workspace navigation and responsive task layouts.
Published customer websites keep their own styles. Light, Dark and Device
appearance choices remain available in the native main Menu on small screens.
Foreground and background colors change together; color transitions must not
temporarily make action labels unreadable.

The customer dashboard has one contextual next step, a compact saved-service
summary, service cards with explicit primary actions, and secondary tools in
native disclosures. A new workspace emphasizes getting started rather than
repeating zero totals. The fallback next action opens an existing service when
one exists; it must not send someone back to buying a plan to continue setup.

Website navigation groups overview, content, hosting, and design/settings.
Role, site ownership, Builder enrollment and custom-hosting restrictions apply
before a link appears. The service overview uses a compact summary and a
full-width task flow. Long setup guidance and secondary DNS/HTTPS details are
disclosures; direct links reveal and focus their actual target, including with
JavaScript unavailable. Domain attachment is the primary domain action;
registering a new domain is a separate deliberate choice.

Staff land on four readable summaries, operator attention and recent work.
Secondary counters are grouped by subject. Manual automation sweeps live in a
closed Advanced operations disclosure, retain their original POST/CSRF guards,
and never run from a summary link.

## Everyday content workflows

Forms puts saved messages and the original message body before delivery
diagnostics. Search, folder selection and the return-to-row context use native
links and GET forms. Reply opens the sender's address in the user's mail app;
it does not send from SiteCritter. Email alert details remain available, and
states needing attention open their guidance without offering an unsafe resend.
An alert-setting validation response applies only to the address it checked.
A newer typed address keeps its draft state without stale feedback moving the
Save button when the user clicks it.

Blog uses one title/topic filter form. Saved topics are suggestions; a custom
topic remains valid, and applying filters starts on the newest matching page.
Preview keeps the filtered return context and prioritizes returning to the
draft or reviewing a release. Planning, exports, saved versions and appearance
remain deliberate secondary actions. Previewing does not publish content.

Store uses the same Products, Estimates, Quotes and Settings context across
catalog editing, variants, counts, saved history and quote review. Tabs and
actions follow the actual route permissions. Quotes and estimates are private
records; their presentation must not imply a working public checkout. Filters,
worksheet exports and return links keep their original saved context. Opening
history or downloading a worksheet must not save a typed stock count.

Admin products and templates prioritize saved records. Creation starts from a
native disclosure; rejected submissions retain only admitted fields on that
response. Numeric text that the browser would discard remains editable after
rejection. Stale or uncertain outcomes stop resubmission and provide retained
text alongside a route back to fresh saved state. Drafts are not persisted in
session or browser storage. Existing service validation remains authoritative.

## Evidence required for each pass

- Inspect realistic empty and populated screens at phone and desktop widths in
  Light and Dark, beyond checking that the document technically does not overflow.
- Follow real keyboard/native navigation, filters and direct section links.
- Preserve draft text, rejected edits, role boundaries and form payloads.
- Check contrast, large native text, visible focus and useful touch targets.
- Compare before/after placement of important work, minimum useful card widths
  and the amount of navigation competing with the task.
- Register meaningful regressions in the normal browser lanes. Do not replace
  visible behavior with direct focus shortcuts or relax accessibility thresholds.

The focused customer/admin polish suites cover hierarchy and native behavior.
The existing appearance, navigation and workflow suites remain required.
Synthetic browser evidence is separate from actual novice, assistive-technology,
physical-device, supported-host and provider acceptance.

## Remaining product work

The presentation and content passes do not finish these workflows:

- Complete Store's public storefront/cart/order/payment capabilities separately
  from the private catalog, estimate and quote workflows.
- Complete the public Forum/community journey separately from owner workspaces.
- Make operator incident triage complete: the existing recent-eight list can hide
  an older open alert; a count linking to that preview is not a complete queue.
- Improve saved-record dates, state labels, empty states and contextual help
  consistently across remaining staff and customer screens.
- Rehearse complete beginner tasks and resolve real dead ends, including actual
  hosting, mail, billing, installation and recovery acceptance on their authorized
  environments. A visual pass must not disguise missing backend capabilities.

Keep the existing Trello UX roadmap and module cards open until their complete
acceptance requirements are proved. Record bounded deliveries without claiming
release readiness from a test count or a small set of screenshots.
