# Inspect a native restore reservation without changing it

From trusted source and using the private ledger's own service account, run
`python3 -E -B native/raw_restore_reservation_inspect.py --ledger /approved/private/ledger --service 24`
with the exact independently known target service ID. It does not find a ledger,
enumerate other targets, open their records, use provider credentials or write to
the restore target. The ledger and its ancestors must be managed and stable; do
not point this command at an untrusted path or use it as a cross-tenant endpoint.

- Exit 0, `not_observed`: no exact reservation was seen in this private ledger.
- Exit 1, `incomplete_reservation`: the private target directory exists without
  the receipt, as can happen if the worker stopped while reserving it.
- Exit 1, `unresolved_reservation`: the exact binding is readable and the saved
  reservation still requires separate investigation.
- Exit 2, `unverified`: the evidence could not be safely attributed.

All outcomes explicitly prohibit an automatic retry. None shows whether files or
SQL were changed, whether a target is safe to serve, or whether a restore
succeeded. Do not clear or remove a reservation based on this output.
