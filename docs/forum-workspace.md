# Forum workspace

From a builder-enrolled website, choose **Forum** in the website navigation.
The category list belongs to that website. **Add category** opens a form for a
name and optional explanation. **Save category** returns to the list. **Edit
category** opens the saved category and its archive or restore action. Archiving
retains the category and description. Names are unique per website, including
archived categories, and are compared without case distinctions.

Every query uses the signed-in customer, selected service and current builder
enrollment. An edit or status change checks the category revision in the same
database statement as the change. If another tab saved a different version, the
form keeps the submitted text and opens a fresh copy for comparison. Visitor
routes and rendering remain future work.

## Thread and member workflows to implement

- **Threads** opens the selected website’s threads with category, author and
  activity filters. An operator opens a thread to read its replies, move it to
  another active category on the same website, or lock new replies. A locked
  thread stays readable to members who already have access. A moderator must
  see the thread and the effect of the change before confirming it.
- **Members** lists memberships of the selected website. An operator opens a
  member to review their status and site role, resend an invitation, adjust site
  permissions, or revoke access. Revocation applies to that website and keeps
  moderation history. Members from separate websites are never selected by a
  bare account ID.
- **Reports** opens the selected website’s open reports with a reason, affected
  content and handling state. An active member can report a thread or reply for
  spam, harassment or another issue. Show the reporter a receipt and keep the
  report details private to the site’s moderators and owner. A moderator can
  dismiss a report, lock a thread or hide a reply while retaining the evidence.
  The report remains open until a moderator records a dismissal or action.

| Role in this website | Access |
| --- | --- |
| Owner | Manage categories, memberships and moderators. Review reports and make moderation changes. |
| Moderator | Review reports, lock or unlock threads, and hide or restore replies. Membership and role changes stay with the owner. |
| Active member | Read allowed categories, participate in unlocked threads and submit reports. |
| Visitor or revoked member | Private categories, drafts, reports and member details are unavailable. |

For a moderation action, show the affected content, the requested change, and
what members will see afterward. The operator enters a reason and chooses an
action-specific confirmation or cancels. The write verifies the moderator’s
current role, website and content revision. On a stale request, keep the report
open, show the current state and let the operator review it again. The recorded
decision keeps the actor, time, reason and prior visibility state.

Theme inheritance, visitor access, member roles, reports, moderation, retention
and browser and human workflow acceptance remain open.
