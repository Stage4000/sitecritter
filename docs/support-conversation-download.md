# Download a customer conversation

A signed-in agent can open an authorized ticket and choose **Download customer conversation**. The plain-text file includes the subject and all customer-visible messages in saved order, with UTC timestamps. It deliberately omits internal notes, other tickets, agent identity, reply drafts and requester access credentials. Review the file before passing it on; customer messages can contain private details.

The export rechecks current workspace membership and ticket scope. It requires a live SiteCritter session, not a remembered support device or a customer preview session. It does not mark messages read, change the ticket or send the transcript elsewhere. The inbox remains the source of truth: over 250 public messages or 512 KiB, the download is refused instead of producing a partial transcript.
