# Reading scheduled maintenance evidence

An administrator can open **Jobs → Scheduled maintenance** without starting a
job. The view shows the newest scheduled record found among the last 50 jobs
of each maintenance type, independent of unrelated jobs in the main list.
It checks the stored scheduler marker, so a manual run doesn't masquerade as
scheduler activity. Use the exact job link to inspect a record or get help.

A queued job eligible for at least 15 minutes or a running job reserved for at
least 15 minutes gets a review note, not a stuck or retry instruction. An empty
result only describes the bounded history: it does not prove the scheduler is
disabled. A recorded completion is not a provider check or worker heartbeat.
No raw job payloads or provider/SQL errors are sent to this view.

Migration 102 adds an index on job type and ID for bounded latest-by-type
reads. Apply it through the usual operator-controlled migration process.
