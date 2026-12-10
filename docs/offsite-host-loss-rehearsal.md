# Rehearse Builder archive recovery after host loss

A matching encrypted copy proves that the bytes agree with a trusted receipt.
It does not prove that a replacement host can find either the receipt or the
key needed to authenticate those bytes. The offsite v1 envelope does not
carry a key generation identifier. Keep the key and trusted record separate
from the copied object.

## Synthetic component rehearsal

Run this from the reviewed source checkout in an isolated Linux environment
with PHP OpenSSL, PDO SQLite, unshare and ip already available:

```sh
unshare -Urn -- sh -ec '
  ip link set lo up
  test "$(ip -o link show | wc -l)" -eq 1
  test -z "$(ip -4 route show)"
  test -z "$(ip -6 route show)"
  php tests/Integration/OffsiteArchiveCustodyRehearsal.php
'
```

The fixture takes no arguments or credentials. It produces two random
synthetic key generations and two v1 ciphertexts. Inside the disposable
namespace it removes the source catalog and current configuration, creates a
new empty target catalog, and then checks:

1. The ciphertext and even a correct key cannot substitute for an exact
   trusted receipt.
2. The recovered receipt makes the byte check pass. Missing or wrong
   decryption keys still refuse recovery, without creating a recovered file.
3. The trusted receipt and matching separately retained key restore the exact
   synthetic plaintext into the clean target. Both generations are tested.

The source, target and the simulated receipt, key and object stores are
separate directories in the same lab, not independent real infrastructure.
The test prints input checkpoint times and local elapsed time for this fixture
only. It does not measure production restore time, rotate real keys, contact
SFTP or apply a backup to a website. It does not establish recovery of
custom-site files or databases, uploads, visitor data or mail.

## Evidence for an approved whole-host recovery pilot

- Confirm the trusted receipt catalog can be recovered without the original
  application database or the copied object. Retain the precise service,
  backup and copy references, format, digest, byte count, covered data and
  opaque key-generation reference needed to identify the exact copy.
- Confirm separately that the archived decryption-key generation is
  recoverable by the approved operator for every retained copy that still
  depends on it. No secret belongs in receipts, status text or evidence logs.
  Do not infer the generation from the ciphertext or discard an old key based
  on successful ciphertext read-back.
- With the original host, local disk and control-plane secrets unavailable,
  recover the exact receipt and separately held key on an isolated target,
  then authenticate the archive and perform the separately approved restore
  and content checks for that format. Record the most recent recoverable
  timestamp, measured elapsed time and uncovered data. Report unavailable
  evidence explicitly; do not change provider or production settings.
- Keep [detached ciphertext verification](offsite-backup-copy-verification.md)
  and full recovery separate. The protected host and provider pilot remains
  open until independent custody and actual restore are verified.
