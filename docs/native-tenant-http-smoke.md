# Native tenant HTTP component smoke

The optional **Native tenant HTTP component smoke** workflow runs on a GitHub-hosted Ubuntu 24.04 VM, using Noble distro packages in a disposable container for the Apache, PHP-FPM and MariaDB processes. Package installation stays inside the container image and suppresses service activation. The test container has no network other than loopback, no published ports, no repository write access, no persisted checkout token, and no provider or customer inputs. It is removed on exit.

The source under test is `RuntimeTarget::fromService`, `ApacheSiteConfig::render` and `PhpFpmPoolConfig::render`. A synthetic site, tenant OS account, isolated MariaDB database and low-privilege fixture-only SQL user are test glue, not application provisioning. The emitted FPM pool is unchanged. The single Apache vhost endpoint is translated from `*:80` to `127.0.0.1:18759`; the original Host gate, public-root controls and actual FastCGI mapping stay intact. The outer Apache/FPM process configurations are test glue. MariaDB is socket-only, and its fixture socket is placed in the test FPM jail. HTTP supplies the canonical Host header explicitly, without DNS. The test checks a static asset, execution by FPM, an insert/read through the fixture SQL user plus independent row read-back, rejection of the wrong Host, and absence of any other TCP listener inside the container.

The first smoke step is a native **component** test, not a clean-host/systemd install, reboot, platform provisioning, native activation or a production backend. It does not demonstrate protected multi-tenant admission, suspend/reactivate, isolation from a second tenant, DNS/HTTPS, mail, backup or restoration. Those and the protected custom-host commissioning pilot remain separate. The standard Ubuntu 24.04 SiteCritter control-plane installer uses `mod_php`, not this isolated tenant FPM frontend.

## Apache/FPM recovery component rehearsal

The same workflow also runs the six `MariaDbRecoveryTest.py` cases in a
second fresh network-none container. Capture/import, receipt/archive validation,
relational checkpoint comparisons, corrupt/missing/truncated archives, partial SQL,
foreign-schema denial, live-claim contention and SIGKILL-after-import/no-replay
assertions are reused.
The HTTP adapter serves the verified original and restored application copies
through the repository's unchanged FPM pool and Apache vhost renderers, with only
the outer vhost address translated to loopback. Source and restored requests run
as distinct fixture Unix accounts in separate FPM chroots. Actual FPM requests
verify their UID, denial of a real foreign-jail file and existing foreign SQL
tables, and absence of the fixture administrator credential in the worker's
cleared environment. The stopped fixture checkpoint has zero committed writes
lost; measured capture, restore and HTTP durations are fixture results, not an SLA.
Source HTTP responses, files, schema and rows are rechecked after every failure
case; this is a fresh request observation rather than a continuous-availability
claim during an interruption.

The private per-jail connection file, `index.php` HTTP entry adapter and outer
`FallbackResource` directive are explicit test glue outside the captured payload.
No production routing compatibility or secret restoration is inferred. SQL stays
outside the public tree; the isolated fixture uses only loopback TCP 3307 and HTTP
18759, without published ports or other network interfaces. Archive coverage is
retained unchanged; the separate HTTP report supplies this additional component
evidence rather than changing what capture claimed. The actual hosted PASS record
is required before reporting this rehearsal as successful.

This still does not prove platform-managed native provisioning, protected
multi-tenant admission, suspend/reactivate, full-appliance recovery, clean install,
reboot, mailbox recovery or production backup coverage. It starts no native service
on the development server. The protected disposable-appliance pilot stays open.
