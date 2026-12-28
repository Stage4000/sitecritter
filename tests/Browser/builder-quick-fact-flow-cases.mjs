import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {test} from 'node:test';
import {fileURLToPath} from 'node:url';
import {fixtureDocumentReader} from './builder-fixture-documents.mjs';

// Desktop widths in twelfths for a complete six-entry example. Checking
// row ends alone would let a regression to a single column pass.
const layouts = new Map();
for (const [spans, ids] of [
    [[3, 3, 3, 3, 6, 6], [
        'section-facts-focus-room-house-rules-compact-dials',
    ]],
    [[3, 6, 3, 3, 6, 3], [
        'section-facts-property-walkthrough-room-notes-reverse',
        'section-facts-guesthouse-check-in-arrival-plain-keys',
        'section-facts-neighborhood-shuttle-arrival-board',
        'section-facts-retreat-break-time-mini-balance',
    ]],
    [[3, 9, 8, 4, 6, 6], [
        'section-facts-community-energy-session-visit-placard',
    ]],
    [[4, 4, 4, 4, 4, 4], [
        'section-facts-bookshop-event-seat-info-gutter',
        'section-facts-breakfast-service-dialboard',
        'section-facts-captioned-preparation',
        'section-facts-fitting-room-preparation-tags',
        'section-facts-grower-market-daily-message-pockets',
        'section-facts-member-workgroup-commitment-scale-notes',
        'section-facts-neighborhood-hours-arch',
    ]],
    [[6, 6, 4, 8, 6, 6], [
        'section-facts-showroom-delivery-and-collection-logistics',
        'section-facts-trail-crew-volunteer-start-readback',
    ]],
    [[6, 6, 6, 6, 6, 6], [
        'section-facts-boarding-handoff-four-corners',
        'section-facts-course-access-requirements-ledger',
        'section-facts-enquiry-signal-tiles',
        'section-facts-neighborhood-food-donation-intake-lines',
        'section-facts-planning-diptych',
        'section-facts-station-information-twin-timetable',
        'section-facts-tailor-appointment-day-panels',
    ]],
    [[7, 5, 4, 8, 6, 6], [
        'section-facts-archive-scan-intake-count-and-labels-readback',
        'section-facts-artist-studio-residency-arrival-keys',
        'section-facts-commercial-cleaning-scope-readback-facts',
        'section-facts-community-computer-class-next-visit-keys',
        'section-facts-floral-event-order-count-and-room-map',
        'section-facts-maker-fair-vendor-confirmation-readback',
        'section-facts-mentor-program-coordinator-check-in-keys',
        'section-facts-movement-class-booking-readback-items',
        'section-facts-public-telescope-night-host-brief-facts',
        'section-facts-recording-studio-delivery-file-checklist',
        'section-facts-sign-quote-approval-file-labels',
        'section-facts-tailoring-order-final-pickup-readback',
    ]],
    [[7, 5, 5, 7, 6, 6], [
        'section-facts-bilingual-event-room-source-ledger',
        'section-facts-waterfront-handoff-readback-tickets',
        'section-facts-website-handoff-contacts-and-roles',
    ]],
    [[8, 4, 4, 8, 6, 6], [
        'section-facts-historic-collection-reading-room-slip',
        'section-facts-nursery-plant-order-readback-cues',
    ]],
    [[4, 8, 12, 4, 8, 12], [
        'section-facts-concert-tech-setup-arrival-cues',
        'section-facts-mentor-program-meeting-details-list',
        'section-facts-web-studio-project-start-clarity-facts',
    ]],
    [[5, 7, 12, 5, 7, 12], [
        'section-facts-nursery-visit-stock-availability-keys',
    ]],
    [[6, 6, 12, 6, 6, 12], [
        'section-facts-jewelry-collection-ticket-panes',
        'section-facts-small-inn-checkout-leave-room-slip',
    ]],
    [[7, 5, 12, 7, 5, 12], [
        'section-facts-cinema-entry-stub-tiers',
    ]],
    [[12, 4, 4, 4, 4, 8], [
        'section-facts-equipment-pickup-slot-rack',
    ]],
    [[12, 4, 8, 4, 8, 12], [
        'section-facts-artist-residency-application-gate-facts',
        'section-facts-beginner-studio-class-arrival-keys',
        'section-facts-community-food-pickup-check-in-slip',
    ]],
    [[12, 5, 7, 5, 7, 12], [
        'section-facts-astronomy-night-arrival-three-cues',
        'section-facts-family-archive-scan-intake-keys',
        'section-facts-ride-change-message-lines',
    ]],
    [[12, 6, 6, 6, 6, 12], [
        'section-facts-harbor-departure-board',
        'section-facts-maker-fair-vendor-load-in-keys',
        'section-facts-waterfront-guest-check-in-keys',
    ]],
    [[12, 7, 5, 7, 5, 12], [
        'section-facts-commercial-cleaning-site-walkthrough-keys',
        'section-facts-course-session-at-a-glance-registration-slip',
        'section-facts-digital-help-clinic-visit-keys',
        'section-facts-floral-order-event-start-keys',
        'section-facts-tailor-fitting-what-to-bring-cues',
    ]],
    [[12, 8, 4, 8, 4, 12], [
        'section-facts-trail-volunteer-meeting-area-cues',
    ]],
]) {
    for (const id of ids) {
        assert.ok(!layouts.has(id), id);
        layouts.set(id, spans);
    }
}

const facts = [
    ['10–18 guests', 'Around a single table in the private dining room'],
    ['6 or 7 pm', 'Choose an arrival time'],
    ['Three hours', 'With the room to yourselves'],
    ['The courtyard', 'Step-free entrance via the garden'],
    ['One week ahead', 'Tell us about any dietary requirements'],
    ['24 hours', 'Final confirmation and seating plan'],
].map(([value, label]) => ({value, label}));

function documents(ids) {
    const php = String.raw`
    require 'tests/bootstrap.php';
    require 'tests/Support/BuilderSectionLibraryFixture.php';
    require 'tests/Support/BuilderFixtureDocuments.php';

    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $documents = new Tests\Support\BuilderFixtureDocuments();
    $fixture = new Tests\Support\BuilderSectionLibraryFixture();
    try {
        $builder = $fixture->app->builder();
        $pageId = $fixture->source->source->homePageId;
        $designs = array_column(App\Services\BuilderAuthoredCatalog::snapshot(), 'content', 'id');
        $pages = [];
        foreach (array_chunk($input['ids'], 3) as $batch) {
            $blocks = [];
            foreach ($batch as $id) {
                if (($designs[$id]['type'] ?? '') !== 'facts') throw new RuntimeException($id);
                for ($n = 1; $n <= 6; $n++) {
                    $block = $designs[$id];
                    $block['facts'] = array_slice($input['facts'], 0, $n);
                    // Only complete entries should take up space in the published grid.
                    if ($n === 5) array_unshift($block['facts'], ['value' => 'Incomplete', 'label' => '']);
                    $blocks[] = $block;
                }
            }
            $builder->saveDraft(1, 10, $pageId, [
                'title' => 'The Garden Room', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'accent_color' => '#802638', 'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
            ], 1);
            $preview = $fixture->dispatch('GET', '/services/10/builder/pages/'.$pageId.'/preview');
            if ($preview['status'] !== 200) throw new RuntimeException('Saved preview unavailable');
            $release = (new App\Services\BuilderReleaseAssets($fixture->app))->snapshot(
                $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', ''),
                $builder->websiteForCustomerService(1, 10)
            );
            App\Services\BuilderReleaseAssets::verify($release);
            $pages[] = [
                'ids' => $batch,
                'preview' => $documents->capture($preview['body']),
                'checked' => $documents->capture($release['files']['index.html']),
            ];
        }
        echo json_encode(['pages' => $pages, 'styles' => $documents->styles()], JSON_THROW_ON_ERROR);
    } finally {
        $fixture->close();
    }
    `;
    return JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', php], {
        cwd: fileURLToPath(new URL('../../', import.meta.url)),
        input: JSON.stringify({ids, facts}), encoding: 'utf8', maxBuffer: 32 * 1024 * 1024,
    }));
}

function measure(scale) {
    document.documentElement.style.fontSize = scale * 100 + '%';
    return Array.from(document.querySelectorAll('main [data-builder-block]'), block => {
        const list = block.querySelector('.builder-fact-list');
        const bounds = list.getBoundingClientRect();
        const items = [...list.children];
        const boxes = items.map(item => item.getBoundingClientRect());
        const completeRows = boxes.every((box, index) => {
            const prev = boxes[index - 1];
            const next = boxes[index + 1];
            // Some designs align on the bottom edge, so use horizontal
            // wrap to detect a new row instead of comparing top offsets.
            if ((!prev || prev.right > box.left + 1) && Math.abs(box.left - bounds.left) > 2) return false;
            if ((!next || next.left < box.right - 1) && Math.abs(box.right - bounds.right) > 2) return false;
            return boxes.slice(0, index).every(earlier =>
                earlier.right <= box.left + 1 || earlier.bottom <= box.top + 1);
        });
        const readable = [...list.querySelectorAll('li, strong, span')].every(node => {
            const rect = node.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0 && rect.left >= -1 && rect.right <= innerWidth + 1 &&
                node.scrollWidth <= node.clientWidth + 1 && node.scrollHeight <= node.clientHeight + 1;
        });
        const values = items.map(item => ({
            value: item.querySelector('strong').textContent,
            label: item.querySelector('span').textContent,
        }));
        const spans = boxes.map(box => Math.round(12 * box.width / bounds.width));
        return {id: block.dataset.layout, completeRows, readable, values, spans};
    });
}

export function registerQuickFactFlowTests(chromium) {
    test('Quick facts fill each row after editing one to six entries in preview and checked output', async t => {
        const requested = (process.env.BUILDER_AUTHORED_IDS || '').split(',').filter(Boolean);
        const ids = [...layouts.keys()].filter(id => !requested.length || requested.includes(id));
        if (!ids.length) return t.skip('No matching Quick facts layouts in this shard');
        const data = documents(ids);
        const read = fixtureDocumentReader(data.styles);
        assert.deepEqual(data.pages.flatMap(batch => batch.ids), ids);
        const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(() => browser.close());
        const page = await browser.newPage({reducedMotion: 'reduce'});
        const origin = 'https://site.customer-1.invalid/';
        const unexpected = [];
        let html;
        await page.route('**/*', route => {
            const url = route.request().url();
            if (url === origin) return route.fulfill({contentType: 'text/html', body: html});
            if (url === origin + 'favicon.ico') return route.fulfill({status: 204});
            unexpected.push(url);
            return route.abort();
        });
        for (const batch of data.pages) for (const kind of ['preview', 'checked']) {
            html = read(batch[kind]);
            await page.goto(origin);
            for (const width of [320, 768, 1200]) {
                await page.setViewportSize({width, height: 900});
                for (const scale of [1, 2]) {
                    const sections = await page.evaluate(measure, scale);
                    assert.equal(sections.length, batch.ids.length * facts.length);
                    for (const [i, section] of sections.entries()) {
                        const id = batch.ids[Math.floor(i / facts.length)];
                        const count = i % facts.length + 1;
                        const label = [id, count, kind, width, scale].join(' ');
                        assert.equal(section.id, id, label);
                        assert.deepEqual(section.values, facts.slice(0, count), label);
                        assert.ok(section.readable, label + ' keeps each value and label visible');
                        assert.ok(section.completeRows, label + ' uses the full row');
                        if (width === 1200 && scale === 1 && count === 6) {
                            assert.deepEqual(section.spans, layouts.get(id), label + ' preserves the column pattern');
                        }
                    }
                }
            }
        }
        assert.deepEqual(unexpected, []);
        t.diagnostic(ids.length + ' Quick facts layouts checked with one to six visible entries');
    });
}
