# Staff screen appearance

The thirteen ordinary staff views use the shared panel Light/Dark palette for cards, forms, tables, links, status labels and feedback. Buttons and status labels wrap within narrow cards when text is enlarged. Forms retain their native fields and actions. This changes presentation and table navigation; it does not change staff permissions or run billing, hosting, recovery, mail or provider operations.

Operational tables sit in named, keyboard-focusable scroll regions. A narrow screen scrolls a wide table within its card. Tab reaches the region; arrow keys scroll it. Reading text, focus outlines and status colors keep paired contrast. Code and payload text wrap without forcing the document sideways.

The browser appearance preference and JavaScript-disabled device preference apply as elsewhere in the panel. The dedicated Support inbox, isolated customer preview, customer screens and public/member documents retain their own presentation scopes.

`StaffAppearanceTest.mjs` checks all thirteen real-view fixtures with populated synthetic organizations, services, invoices, jobs, audit data, DNS and page rows. Its matrix covers phone Light, desktop Dark with opposite device preferences, and native 320px Dark with 200% text. Additional checks cover keyboard table scrolling without JavaScript, readable headings/IDs, forced colors and six scope controls. It captures 26 PNGs and writes a report; both hosted browser lanes retain the evidence. These are automated rendering/keyboard checks, not live authentication, staff-action, real-device or screen-reader acceptance.
