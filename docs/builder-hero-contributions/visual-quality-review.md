# Visual direction review

The earlier catalog work met functional checks but did not meet the requested visual-quality bar. The baseline of 217 entries is a technical candidate count. Visual acceptance requires a separate re-audit; it is not implied by parsing, responsive fit or green CI.

The preceding nine-layout unpublished batch is preserved outside this checkout at `/home/ubuntu/sitecritter-evidence/p1-quality-held-batch-20261205`. Its additions are not counted. The user confirmed that the two replacement heroes meet the requested visual quality level. They are recorded explicitly in qualityApprovedIds; the preceding 217 technical candidates are still subject to visual re-audit:

- **Studio project spotlight**, `hero-invitation-running-start`: oversized editorial typography, a warm canvas, an arched image composition, offset accent framing and restrained geometric detail. The compact service label, short copy and pill enquiry action form one clear introduction.
- **Workshop craft**, `hero-captioned-afterbrief`: charcoal and site-accent contrast, assertive uppercase typography, an angled image field and a direct enquiry action. Mobile gives the headline, image and practical message their own deliberate stages.

Both use existing editable hero fields, inherited site typography, site accent, native links and approved local images. The artwork remains a normal editable media field. Decorative shapes introduce no fake metrics, additional controls or external dependencies.

The review standard is visible composition and craft: a clear focal point; purposeful image/type relationships; intentional mobile layouts; concise usable sample copy; accessible contrast and focus; and distinct structure beyond recolors or copy changes. Quiet utility sections can use restrained typography and spacing, while visual sections need stronger art direction. Each future addition must satisfy that visual gate before it is counted as high-quality. The technical inventory is 219; the revised visual-quality count is two.

Technical evidence is in `/home/ubuntu/sitecritter-evidence/p1-art-direction-review-20261205`: actual saved/checked rendering at 320/768/1200 across tones and media states, native insertion/Undo, both heroes on a real thirteen-design/twelve-category mixed-industry saved iframe/checked page, privacy preservation and enlarged-text stress checks. Passed: 108 saved/checked renders; 48 enlarged-text/long-copy/media stress cases; four editor workflows; PHPStan; and the inventory/source guards. The desktop render test also asserts the approved studio side-by-side composition and workshop title/image overlap. These prove implementation behavior; the user separately confirmed the visual benchmark.

Use the existing local Playwright, Bootstrap CSS and Chromium configuration:

```sh
BUILDER_HERO_IDS=hero-invitation-running-start,hero-captioned-afterbrief node --test tests/Browser/BuilderHeroCatalogTest.mjs
BUILDER_EDITOR_HERO_IDS=hero-invitation-running-start,hero-captioned-afterbrief BUILDER_EDITOR_DESIGN_IDS=section-faq-question-chapters node --test --test-name-pattern='authored heroes are|owned-image heroes mix|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

Keep the PR in draft. No merge or deployment is implied; the 1,000 high-quality block target remains unmet.
