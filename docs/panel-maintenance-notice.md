# Planned maintenance notice

The signed-in SiteCritter panel can show a scheduled maintenance window
without emailing customers or changing service availability. This is a
display-only notice. Hosted customer sites and anonymous panel visitors do
not receive it. Treat a displayed window as a schedule, not an uptime result.

Both settings are blank by default. In an authorized environment, specify
PANEL_MAINTENANCE_START_UTC and PANEL_MAINTENANCE_END_UTC in the exact
YYYY-MM-DDTHH:MM:SSZ format. The notice appears at most seven days before the
start, changes wording at the start time, and disappears at the end time.
Invalid, incomplete, inverted, or longer-than-48-hour windows are not shown.
To cancel a notice, remove the two values. Applying configuration follows
the environment's existing deployment procedure; this feature does not
schedule work, lock the panel, or send any notifications.
