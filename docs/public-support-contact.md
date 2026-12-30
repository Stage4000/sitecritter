# Public support contact

Set `PUBLIC_SUPPORT_EMAIL` only to an address the operator has explicitly approved for public display. The signed-out homepage, sign-in and password-recovery request pages use this address to offer a native email link. It is intentionally separate from inbound mail, recovery delivery configuration, staff login addresses and customer records.

Leave the value blank until the operator verifies the public address. The homepage and sign-in omit the contact link when it is absent or invalid; unavailable recovery explains that no address is listed rather than displaying an invented one. The contact link contains only the validated mailbox and does not include an account identifier, password, recovery token, subject or body. Opening it uses the visitor's email application. It does not submit a server-side contact form, send a message, create a ticket, create an account, start hosting, or charge anyone.

Before release, independently confirm the intended public mailbox, then check the configured homepage and account entry screens. The source tests use exclusively synthetic addresses and do not prove real inbox delivery, operator coverage or Support service acceptance.
