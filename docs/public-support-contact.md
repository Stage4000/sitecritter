# Public support contact

Set `PUBLIC_SUPPORT_EMAIL` only to an address the operator has explicitly approved for public display. The signed-out homepage, sign-in, password-recovery request and unavailable reset pages, and the direct customer's failed website setup screen use this address to offer a native email link. It is intentionally separate from inbound mail, recovery delivery configuration, staff login addresses and customer records.

Leave the value blank until the operator verifies the public address. The homepage and sign-in omit the contact link when it is absent or invalid; unavailable recovery explains that no address is listed rather than displaying an invented one. The contact link contains only the validated mailbox and does not include an account identifier, password, recovery token, subject or body. Opening it uses the visitor's email application. It does not submit a server-side contact form, send a message, create a ticket, create an account, start hosting, or charge anyone.

Failed website setup retains the service activity/check-status links and optional copyable support message. The address link itself never pre-fills the service reference or private account details. Assisted customer sessions and held or healthy service states do not expose this direct-customer recovery action.

Before release, independently confirm the intended public mailbox, then check the configured homepage, account entry and failed website setup screens. The source tests use exclusively synthetic addresses and do not prove real inbox delivery, operator coverage or Support service acceptance.
