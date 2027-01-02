# Review development storage before allocating more space

Run `python3 -I -S -B bin/dev-storage-headroom.py < "$PRIVATE_POLICY"`
from reviewed source as an unprivileged local observer. Supply a private UTF-8
JSON file on standard input. Keep it outside the repository and webroot.
The command reads directory and filesystem metadata only. It cannot reserve
space, start a job, send alerts or authorize gateway service.

## Measure first

1. Identify the actual local directories for each load and check each
   filesystem with `stat -c %d -- "$DIRECTORY"`. Group all directories with
   the same device number in **one** entry. Use existing, absolute paths
   without symlinks. Reconfirm mappings after a mount change or restart.
   Do not use this check for shared pools spanning devices, unaccounted
   quotas, remote mounts or filesystems without meaningful inode counts.
2. Measure peak allocated bytes and inode growth in disposable rehearsals.
   Account for attachments, rotation, simultaneous backup and rollback,
   retained files, filesystem overhead and sparse files expanding during copy.
   Model **additional** demand from the current baseline. The free reading
   already reflects existing releases and backups. Preserve both.
3. Set a whole-hour outage window rounded up. Use upper bounds for log and
   inbound mail growth per hour. Include other concurrent work and operating
   headroom in each margin. Include enough extra growth during detection
   and response in each warning buffer. Record the owner, measurement
   interval, rationale and alert destination privately.

## Input shape

This example is synthetic. Replace every path, device number, duration and
cost with verified local measurements. There are no default reservations.
The limit is 32 KiB. Counts are positive whole numbers. Specify each load once.
When storage is split, move each load to the entry for its actual device
and give every entry its own margin and warning buffer.

```json
{
  "outage_hours": 3,
  "filesystems": [{
    "device": 123,
    "margin": {"bytes": 65536, "inodes": 16},
    "warning": {"bytes": 32768, "inodes": 8},
    "loads": {
      "logs_per_hour": {"directory": "/fixture/log", "bytes": 4096, "inodes": 1},
      "mail_per_hour": {"directory": "/fixture/queue", "bytes": 8192, "inodes": 2},
      "backup": {"directory": "/fixture/backup", "bytes": 65536, "inodes": 4},
      "rollback": {"directory": "/fixture/releases", "bytes": 32768, "inodes": 2},
      "archive": {"directory": "/fixture/incoming", "bytes": 16384, "inodes": 1},
      "verification": {"directory": "/fixture/temp", "bytes": 49152, "inodes": 2},
      "extraction": {"directory": "/fixture/releases", "bytes": 65536, "inodes": 16},
      "audit": {"directory": "/fixture/temp", "bytes": 49152, "inodes": 2}
    }
  }]
}
```

For each device, the reserve includes the margin, hourly growth over the
outage, backup, rollback, the incoming archive and the larger of two peaks.

- At initial `verification`, add **both** the private compressed snapshot and
  expanded tar, including both inodes. These close before extraction.
- At the later [release audit](development-release-audit.md), the full
  `extraction` tree and its directories still occupy space. Add the second
  temporary pair under `audit`. Use the actual temporary directory for each
  invocation, which may be on a different device from the release.

Calculate each peak on each filesystem independently for bytes and inodes.
Account for other overlapping work separately. The example needs
`331776` bytes and `50` inodes before the warning buffer.

## Respond to the result

The JSON identifies devices by load names in input order. It omits paths and
device numbers. Each resource shows the lowest unprivileged availability,
reserve, warning threshold and signed remainder. Negative values show exactly
how much is missing. The worst state determines the exit code.

| Exit | State | Response |
| --- | --- | --- |
| 0 | ok | Both resources meet the reserve plus warning buffer. Check outstanding reservations before considering new work. |
| 1 | warning | Reserve still fits. Pause new work and investigate the resource below its warning threshold. |
| 2 | critical | A reserve no longer fits. Stop admission and follow the approved capacity incident plan. |
| 3 | unknown | No usable reading. Check the policy, mounts, permissions and observations before retrying. |

A timeout, missing result or stale observation must also stop admission.
A free-space sample can change immediately. Keep a separate coordinated
reservation for concurrent test jobs. Never delete mail, releases or customer
files in response to a reading.

## Supply a reading to an existing monitor

For a supervised check on Linux, use the same policy and choose a positive
whole-second deadline shorter than the monitor's own timeout.

```sh
python3 -ISB bin/dev-storage-headroom.py --monitor "$CHECK_SECONDS" < "$PRIVATE_POLICY"
```

This mode returns the same exit codes and a single line for the operator.
Warnings give the bytes or inodes left before reserve. Critical readings
give the shortfall. Volume numbers follow the policy order. Only fixed load
names appear, so operators can locate the affected resource without sending
private paths or device numbers to an alert destination.

The deadline includes reading the policy, measuring every filesystem and
rechecking all directory identities. A changed directory or expired check,
including elapsed time across host suspend, produces `UNKNOWN`. No previous
reading is reused. Paths can still change after the final check.

Configure the approved supervisor to expect a **new** result each interval.
Alert on any nonzero exit, missed run, stale result, missing output or
supervisor timeout, including a process stuck in kernel I/O. Clear the
capacity warning only after a fresh successful run. Record the run time
and acknowledgment outside the affected volume. This command does not
install a schedule, choose a recipient or send a notification.

Run `python3 -B tests/Integration/DevStorageHeadroomTest.py` and
`python3 -B tests/Integration/DevReleaseAuditTest.py` on disposable storage.
The tests exercise warning, shortage and recovery without filling a disk.
For operational acceptance, separately prove an approved monitor detects
pressure and missing results, reaches the designated operator and clears
after recovery. Retain the revision, time, thresholds and acknowledgments.
