# Coordinated raw-site backup capture window

`native/raw_recovery_capture_window.py` orders the two private captures
inside one current protected write reservation. A separately authorized
controller must block and drain the site's HTTP, runtime/background, file
transfer, database data and database schema writers. This is not a billing
suspension, Apache-only observation, or an independent write controller.
An unknown writer scope is a reason to refuse rather than claim a single
recovery point.

Pin customer, service, job, attempt, reservation generation and kernel boot.
Observe the still-enforced reservation before the file capture, before the
database capture, and after both have finished. A lost and reacquired pause
must change generation; changed, expired or unavailable proof yields no
pair. Keep capture operations private; validate their individual receipts
and recheck current authority before durable publication. This does not
create an active worker, make any backup available or perform a restore.

A separate-target validation should compare a restored uploaded file and
the MariaDB row holding that file's path and digest. Exercise a change
between the two captures and verify it cannot become an available backup.
The scoped MariaDB component does not include views, triggers, routines or
events; a base-table inventory is not evidence those objects do not exist.

Contract tests: `python3 -B tests/Integration/RawRecoveryCaptureWindowTest.py`.
