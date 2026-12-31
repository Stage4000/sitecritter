# Public website and plan selection

Valid registration submissions also pass a network-scoped admission limit before account creation. The default is 12 per configured registration window (one hour by default), independent of the per-email/IP failed-attempt counter. Successful registrations do not reset the network allowance. This uses the existing hashed security counter, not tracking or advertising telemetry, and leaves invalid form feedback intact. Set `AUTH_REGISTER_ADMISSION_ATTEMPTS` for the permitted number of valid submissions on a shared network; review false positives before changing the default. Distributed abuse requires additional controls; this is not a CAPTCHA or proof of identity.

The guest homepage presents eligible Builder plans, separates email add-ons
from initial website selection, and explains account creation, plan review and
setup. It uses the existing Critter asset, native links, scoped Light/Dark colors,
keyboard focus and a layout that reflows with large text. No availability, uptime,
instant provisioning or real-host acceptance is implied by account creation.

For new standard website orders, a plan must include Builder and the runtime
must support provisioning. Both the catalog and the order transaction check
the stored plan. Free enrollment and trials retain their additional approval
rules. Operators can still review and retire older custom plans. Earlier
orders, existing services and completed checkout receipts remain in place.

A custom site requires a separate owner-managed exception. The private pilot
checks its designated plan, approved customer, payment and runtime availability
independently. A capable runtime alone never makes a legacy plan public.

**Lowest price** and **Most storage** compare the visible monthly website rates
and site storage, including ties. Optional email estimates are separate.
Removing a budget or storage filter leaves signup details and the estimate
intact. A saved design can follow either Builder plan without becoming an order.

A website plan link carries `plan=<id>` to `/register`. The bounded canonical
positive-decimal hint survives the alternative sign-in link, native form POST,
both header entry links,
CSRF rejection, validation, duplicate signup, login failure and rate-limit redirects.
The hint is not a quote, reservation, cart, return URL or order instruction. Names
and prices come from the current active catalog; email/domain/retired/unknown plan
hints do not become selected website plans. Structured, signed, leading-zero and
URL-shaped values are discarded. No price or external redirect destination is
accepted from the entry form.

After successful signup or customer sign-in with a hint, the destination is
`/catalog?plan=<id>#plan-<id>`. The catalog revalidates the choice, displays the
current price and highlights the matching website plan. Withdrawal shows an
unavailable message and leaves other plans available. `Create order` remains an
explicit POST with its existing CSRF, authorization and server-side price checks.
The existing email website hint and tenant-scoped parent service choices are
independent and retained.

## Shortlist designs before signup

Choose **Shortlist** on a design card or the bookmark in its preview. Search
for another business or change the filters to find your next pick.
**View shortlist** shows all your picks. **Back to list** restores your search
and filters. Use the bookmark again to remove a design.

**Compare picks** opens the first two designs you bookmarked. Use the
**Your shortlist** group in either menu to try another pairing. On a phone,
switch between **A** and **B**. Choose **Keep & see plans** when you have
decided which design to take into signup. On the plans page, use
**View shortlist** beside the kept design to compare again. Opening the
shortlist leaves the current choice in place.

The shortlist remembers public design IDs in this tab. If the browser blocks
storage, the list lasts only while you stay on the page. Search text stays
out of storage. Your shortlist stays separate from the design you keep for
Builder and from the links you share.

## Take a layout through signup

Under **Artwork**, choose **Photography** and search for a bakery, Pilates
or landscaping. **The morning bake** includes a priced menu and asks for a
pickup day. **Mat Pilates**
pairs the weekly timetable with a class preference. **Gardens to live in**
asks which service the visitor needs. You can mix these sections with other
designs or start with the whole page from the Builder page picker.

Replace the sample prices, hours and location details before publishing.
If you change a class or service name, update the answer choices in the
contact form too. After publishing, the selected answer travels with the
message to your site inbox. You still confirm requests yourself. The forms
do not reserve places, hold inventory or take payment.

Choose **Keep & see plans** on a design. On a Builder plan, **Review layout**
reopens the same sections on the plans page, during registration or sign-in,
and at the selected plan in the catalog. You can also select the thumbnail.
Choose **Switch design** and search by business or section, such as
“florist” or “pricing”. Press Enter in the search field to preview the first
match. **Use design** replaces the working layout and **Undo** brings back
the previous sections. **Update layout**
keeps the new selection in this tab. Go back to discard unconfirmed changes.

In **Customize**, switch between **Sections** and **Styles**. Try one of
six presets, or choose the accent color, backgrounds, headings and spacing
individually. Tab into either the presets or the accent colors, browse with
the arrow keys and press Enter or Space to apply a choice.
**Preview original style** keeps the current sections in place.
Choose **Back to my style** to continue. **Reset style** restores the design
defaults, while **Reset** in Sections restores the original section order and
content. Undo and redo cover both kinds of edits.

Choose **Review sections & styles** on an active website to check the page with its
site settings. A site-wide accent still takes precedence. Starting the page
puts the choices into the normal page accent and editable block settings.
It leaves other pages and website settings alone.

For the chosen layout, tab storage holds a catalog key, optional ordered
section IDs and optional style keys. The editor loads a public sample on request. It leaves
form fields, the plan, the price and checkout alone. **Forget design** removes the suggestion.
If storage is unavailable, continue with signup and choose a layout in Builder.

## Try a layout on another device

Open a design in the gallery or customize its sections and styles. Choose
**Share layout** and then **Copy link**. If the browser blocks copying, use
the selected address with your device’s Copy command. **Open review** lets
you check the link in a separate tab.

Anyone with the link can view the public sample, switch preview sizes and
jump between sections. The link includes the catalog design, any custom
section order and the chosen style. Account details, website content,
edited text, photos, prices and plan choices stay out of the link. The
sample follows the current catalog and can become unavailable if a design
is retired.

Choose **Customize** and then **Review changes** to try a different layout.
Each change has its own shareable address. Opening the address leaves any
existing suggestion alone. **Use layout** keeps it in this tab for Builder,
with confirmation before replacing a previous choice. Continue in the
same tab through signup to use it on a new page. If tab storage is off,
copy the link for later. Sharing and reviewing leave saved pages untouched.

## From an order to a working service

After **Create order**, the dashboard opens the saved invoice. For an initial
website or email order linked to one service, **Order progress** shows the amount,
the payment status and the next setup step. Use **Review charges** for line
items. To come back later, open **Invoices** and choose **Track order**.

Returning from checkout does not confirm payment. **Check for updates** reads
the latest saved status without starting another checkout. When a payment
needs review, keep your confirmation and use **Get a message for support**
to copy a question with the invoice number. You decide when and where to send
it. A waived invoice shows that no payment was collected.

During a new Builder website order you can still review the sample in
this tab. If you skipped the gallery, look for **Plan your homepage** while
setup is queued or in progress. Preview a design, select **Customize** and
then **Keep layout**. These actions work with sample content only. Your
website gets a draft when you save a page in Builder.

For a new paid Builder order, coverage starts when the verified workspace is
ready to edit. Publishing later does not change that date. See
[coverage and receipt handling](hosting-only-plans.md#new-paid-builder-orders).

Once an enrolled website is active, **Open Builder** opens that website. A
custom site links to website setup, and active email links to mailbox tools.
Publication and public access have their own checks. Renewals, assisted
sessions and invoices without a single matching service keep the invoice list.

Existing authenticated customer sessions go to the dashboard or selected plan
review; admins go to their admin area. This also applies to a stale login/signup
POST after valid CSRF, avoiding accidental replacement of an existing identity.
Invalid CSRF retains the existing rejection behavior. Noncredential old-input
policy, password clearing, rate limits and support-cookie rules are unchanged.
No passwords, prices or plan selection are added to session old-input storage.

`SignupFunnelTest.mjs` drives actual controllers, registration transactions,
password hashing/checks and catalog SQL on a disposable SQLite schema. Its identity
lookup replaces MySQL-only GROUP_CONCAT syntax. As in the existing Workspace/Forms
fixtures, actual redirect responses are recorded and followed using a Refresh
navigation because Chromium bypasses route interception after fulfilled redirects.
`Integration/AuthPrivacyTest.php` verifies actual MariaDB auth, plan continuity,
current pricing, withdrawn plans and the absence of orders/invoices/jobs. No real
customer registration or charge is needed for these component proofs.

This is the public entry and plan-review flow. Provider-backed hosting activation,
payment acceptance, accessibility review with users, real devices and production
launch remain separate acceptance work.
