# Development runtime checkpoint

This checkpoint assembles the code already running at `test.sitecritter.com`
with the corresponding regression tests. It is based on Store Media source
`1b3f1de6fd85c06c7a940dfbab76271712c1303e`, which includes main
`316378f608de2ac866b752e9931b0971e6a410bb`, shared Media and the earlier
development integration repairs.

The ten application paths changed after that baseline were captured from
`dev-builder-clean-starters-c1fde881`. Test changes were applied from each
source increment, retaining the baseline's Media and Store fixture changes.
The source documentation retains the newer Media/Store guidance rather than
copying the older documentation left in the running release.

| Source PR | Included behavior |
| --- | --- |
| [210](https://github.com/Stage4000/sitecritter/pull/210) | Blog topic empty-preview guidance |
| [211](https://github.com/Stage4000/sitecritter/pull/211) | Checked Builder release link summary |
| [213](https://github.com/Stage4000/sitecritter/pull/213) | Statistics dark theme |
| [214](https://github.com/Stage4000/sitecritter/pull/214) | Launch checklist review order |
| [215](https://github.com/Stage4000/sitecritter/pull/215) | Message reading before secondary details |
| [217](https://github.com/Stage4000/sitecritter/pull/217) | Builder block search |
| [218](https://github.com/Stage4000/sitecritter/pull/218) | Blank Photo and text block |
| [219](https://github.com/Stage4000/sitecritter/pull/219) | Article list actions |
| [221](https://github.com/Stage4000/sitecritter/pull/221) | Builder page outline |
| [222](https://github.com/Stage4000/sitecritter/pull/222) | Dashboard Media shortcut |
| [223](https://github.com/Stage4000/sitecritter/pull/223) | Statistics period-change wording |
| [225](https://github.com/Stage4000/sitecritter/pull/225) | Launch checklist jump links |
| [226](https://github.com/Stage4000/sitecritter/pull/226) | Builder picker disclosure and focus |
| [228](https://github.com/Stage4000/sitecritter/pull/228) | Blank hero, text and highlights starter fields |

Both primary and compatibility CI explicitly run `BuilderQuickFactsTest.mjs`
so the composed search, outline, picker and blank-starter interactions remain
covered alongside the existing Media editor checks. Full PHP, lint, static
analysis and browser results must be recorded for the assembled commit; green
checks on individual feature branches alone do not validate this composition.

Deployment must use the immutable checkpoint commit and verify every packaged
file against its Git blob. Shared environment, storage and upload links are
persistent state, outside that source inventory. The deployment record must
identify the actual current release and distinguish the immediate rollback
release from historical migration rollback records. If current source or
metadata changes during validation, stop promotion and reconcile the new
release before continuing.

This checkpoint introduces no application behavior beyond the recorded dev
increments, no migration and no provider activation. The separate native
listener/TLS review bundles in PR224/227 remain outside this deployed application
composition. Their review, native hosting/full recovery, platform replacement
and human acceptance gates remain open. This checkpoint is for development;
it is not a production release or approval to merge the source PRs.
