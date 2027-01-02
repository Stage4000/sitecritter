# Rollback queue contract acceptance model (Card 04)

A matching dispatch name is necessary but not sufficient for a safe rollback.
The existing read-only queue inventory and before-claim guard check handler
names, not payload meaning or external effects. This synthetic acceptance
model exercises the separate contract review without opening a real queue,
running a worker, changing attempts, or accessing a provider.

## Negative control and reviewed pair

SiteCritter [PR #135](https://github.com/Stage4000/sitecritter/pull/135) is an
actual historical regression example. Before the provider-binding fix
([prior](https://github.com/Stage4000/sitecritter/tree/a39700adca197d784b546127dc04e7ec99e45b34),
[fix](https://github.com/Stage4000/sitecritter/commit/99b377bd9047de4e6194321cb6c8e92ab29cba88)),
the same domain registration and renewal handler names could report simulated
success for a held NameSilo operation after an adapter change. The original
`RegistrarQueuedProviderTest.php` reproduces and prevents this effect.
The acceptance model uses synthetic digests for those distinct contracts;
they are not actual payload digests or an assertion that these historical
revisions are installed.

The Card 04 disposable rehearsal currently records the following archive pair:

| Role | Commit | SHA-256 |
| --- | --- | --- |
| Prior | `63eb862cf9da668be503b4d27c633ed279753dbd` | `2ca7c8eb0c0651362871a6649f5224c82eaeb0eb53f4cd87a7606e6d9dab80eb` |
| Candidate | `7901d4adb530be9d3ebabb54633be8b5643bcdf8` | `d970fb64285c6931f384742d3eef573189eb342710977eaa846f0fea76ad3a12` |

This is the pair recorded on the roadmap card, not a verified installed
release. The candidate's interrupted lifecycle recovery adds explicit effect
review and evidence, preserving the running job reservation while setting the
attempt to held for an unknown effect. That particular running reservation
already blocks the existing inventory. The reviewed source difference does
**not** establish a same-name/type-only-green payload mismatch for this exact
archive pair. Such a mismatch must be proven independently on disposable
data when reviewing the actual proposed artifacts.

## Acceptance boundary

The model binds an immutable candidate and rollback artifact, a snapshot
receipt, verified restored schema, and separate producer, worker and timer
quiescence. For each queued job, including delayed and exhausted records, a
reviewed mapping must bind the exact producer and rollback revisions, handler
name and normalized payload/business-effect contract. These input facts are
synthetic in the test. A contract digest alone cannot establish compatibility.

- Missing, duplicate, unsupported or conflicting contract evidence holds.
- Any running/held reservation or uncertain external effect holds, including
  uncertain effects recorded on failed/completed work.
- A changed artifact, schema, snapshot or unknown quiescence invalidates the
  previous review; repeat the evidence stage rather than consuming attempts.
- Do not delete, reset, claim or retry jobs to obtain a green result. Reconcile
  effects independently, preserve attempts and record a new reviewed snapshot.
- A compatible result only admits an **isolated fixture rehearsal**. It does
  not authorize a live restart. Actual worker/timer identity, schema restore,
  shared files, post-backup data and operational rollback remain separate.

For migration failure after database DDL has committed, retain the independent
verified archive/database restore procedure. This model is not a substitute
for the existing failed-migration rehearsal or a genuine host test.

Run using the Python standard library only:

```sh
python3 -B tests/Integration/RollbackQueueContractTest.py
```
