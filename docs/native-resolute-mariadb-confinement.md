# Ubuntu 26.04 MariaDB confinement evidence

[Ubuntu 26.04 release notes](https://documentation.ubuntu.com/release-notes/26.04/changes-since-previous-interim/)
describe MariaDB’s Ubuntu AppArmor profile and hardened systemd service. On an
already authorized disposable Ubuntu 26.04 appliance, use this read-only observer
to verify the running daemon, not merely that package files exist.

Independently record the prior boot ID and the exact expected enforcing AppArmor
profile and systemd settings from the reviewed package/configuration. Do not
derive the profile or expected options from the observed service. Use the
operator already authorized to read the running daemon’s kernel identity:

```sh
python3 -I -S -B native/resolute_mariadb_confinement.py \
    --previous-boot-id '<independently recorded previous boot ID>' \
    --profile '<reviewed AppArmor profile label>' \
    --protect-system '<reviewed enabled ProtectSystem value>' \
    --private-tmp '<reviewed enabled PrivateTmp value>'
```

The tool only reads the fixed unit, boot ID, distro marker and its exact kernel
process. It rejects unchanged boots, missing or complain-mode enforcement,
service manager pending reload, wrong executable or cgroup, and observations
that change midway. Exit 0 gives a component result with only the current boot
ID hash, which may be correlated with other independently gathered receipts.
Exit 2 provides a fixed failure code. The observer changes no service,
filesystem configuration, AppArmor policy, database, or socket.

An enforcing process and matching loaded options do not establish same-host
provenance, working PHP-FPM socket access, correct MySQL grants, tenant isolation,
or separate-target restore after reboot. Those protections require independent
tests on the same approved disposable appliance. This tool issues no native
acceptance evidence usable for activation.
