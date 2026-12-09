# Durable private raw-backup store component

The protected worker supplies the already verified, authenticated encrypted
capture, its independent digest, and current customer, service, job and attempt
identity. Configure only an existing canonical worker-owned mode-0700 root
outside every webroot. Keep its ancestors and worker identity protected.
The store checks basic encrypted-envelope shape as a guard against accidental
plaintext writes; the caller, not a format check, authenticates encryption.

Use an exclusive per-attempt directory and exclusive mode-0600 files. A crash
or refusal after reservation retains private incomplete material and blocks
same-attempt reuse. Sync the opaque payload and verify its exact stored digest
before publishing a non-replacing receipt marker. Sync the files and directory
entries. Return only size and digests to the owner, never paths. On the read
path require the independent ledger receipt digest, the same authorized
binding, exact inventory, protected regular files and the full stored hash.

This component neither commits an application ledger record nor implies a
backup is available to customers. Only a future authorized worker can record
the returned receipt after success. The read operation returns ciphertext to
trusted code only and does not authorize a restore. No production worker,
public URL, retention or automatic reconciliation is supplied here.
