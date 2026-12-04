# SiteCritter product design pass

This is a living checklist for the draft PR. Do not mark it ready just because the first screen looks better or CI is green.

## Standard for each surface

- The heading tells someone where they are. The next useful action stands out without competing equally with another primary button.
- Show the saved state in plain language. Make loading, empty, unavailable, failed, and confirmed states distinct. Never imply live verification, publication, or payment from a preview or a record.
- Preserve ownership, roles, confirmations, URLs, and native form behavior. The redesign must not turn a read into a write or change the product's boundaries.
- Inspect the flow on desktop and a 320px phone, in light and dark, at 200% text, with keyboard focus visible and reduced motion respected. Where native controls already work without JavaScript, keep that path.
- Keep custom-site hosting independent of Builder. Use the existing mascot only where it helps orient people. Keep the public sites independent of the panel's visual styling.

## Beginner and power-user paths

- Default to one recommended next step and clearly explain why it matters. Use short optional help where a beginner may need it.
- Keep native deep links, action shortcuts, search, filters and full saved records available to experienced operators. No forced tour or extra confirmation for a read-only action.
- An expert shortcut must land at the intended control. A beginner must be able to recover from a blocked step without guessing what to do next.

## Dashboard-first content management

- Use the website dashboard to manage products, blog articles, form submissions, discussions and paid access. An eligible owner should not have to launch the editor to complete these everyday tasks.
- Use Builder to design pages, place content blocks and review the layout before publishing. Put operational shortcuts on the website overview rather than hiding them in an editor menu.
- The Form Inbox returns to the website tools by keyboard and distinguishes saved messages from alerts. Empty filtered views can clear the search and page filter without changing the current folder or alert scope.
- Blog drafts keep the website-tools return and make older drafts reachable before the list. Recover from a failed title search without clearing the chosen topic; drafting and preview still do not publish.
- Store product drafts distinguish private editing from public catalog review. Recover from a dead-end search without losing the saved availability filter, or keep the query while widening availability.
- Forum moderation keeps the return to the originating report queue above the decision, explains report resolution separately from thread visibility, and links the queue back to website tools.
- Backup requests show current scope before submission: where no Builder website record exists, the request covers service information only. Past entries keep their recorded coverage. Existing custom sites have a separate hosting path: connect a domain or check saved launch evidence, then review what backups cover. Do not imply an upload, database, or live recovery tool is available when it is not.
- Verify each module opens directly with its existing role, plan and enrollment rules. Do not imply that a custom hosting site has modules it does not have or that editing content publishes it.

## Review and delivery gates

| Surface | Expected design and behavior | Status in this draft |
| --- | --- | --- |
| Customer dashboard | Clear next step, readable status on phones, direct links to service sections, useful first-time setup | First implementation |
| Website, Domains, DNS, HTTPS, Backups, Email | One task at a time, understandable authority and status, safe empty/failed paths | Website and email overviews and the DNS-to-HTTPS flow have guided steps and direct task controls; Mailbox operations now separate first setup, saved mailbox management and mail app instructions with native shortcuts. Successful mailbox edits return to the exact saved mailbox and preserve independent searches. Broader mailbox recovery and native hosting recovery are still pending |
| Builder and content workspaces | Consistent task header, deliberate save, preview, publish and recovery states, predictable mobile tools | Builder landing: create is separate from review; saved status cards and native mobile tools implemented. Editor and release-review structure now separates draft/preview/publish; deeper editing controls and other modules pending |
| Billing and onboarding | Clear terms, invoices and payment state, no misleading completion or repeated charges | Plans, saved invoice records and trial review summaries implemented; broader billing operations and human review pending |
| Staff workspace, support, monitoring | Clear role and ownership boundaries, queues and status, concise high-density layout | Staff home and open-alert shortcuts implemented. Staff inbox now separates the SiteCritter queue from customer-site visitor support, with always-visible queue and conversation jumps and optional guidance. Staff billing and other operations remain pending |
| Public onboarding, catalog, forum, and support flows | Steady brand, helpful waiting/empty/error states, independent styling for customer sites | Public home, account entry, Store catalog, read-only Forum and Support visitor intake implemented; finer Support states and human review pending |
| Cross-surface browser, human/device and assistive technology review | Visual review, keyboard and screen-reader review, narrow/zoom layout, permission and action regressions | Pending |

Do not count fixture coverage as live customer acceptance. Do not promote or deploy merely because this draft is open.
