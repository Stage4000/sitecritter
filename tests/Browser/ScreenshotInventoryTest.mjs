import { test } from 'node:test';
import assert from 'node:assert/strict';
import { dirname, resolve, join } from 'node:path';
import { mkdtempSync, mkdirSync, writeFileSync, rmSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';
import { isHtmlRoute, sourceInventory, validateCoverage } from './screenshot-inventory.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const fixture = () => ({ version: 1, routes: ['/'], templates: [{ id: 1, name: 'Seed', page_count: 1 }], entries: [
    { id: 'home', file: 'home.html', sha256: 'a'.repeat(64), status: 'synthetic-rendered-fixture', kind: 'route', route: '/', view: 'home', role: 'public' },
    { id: 'template-1', file: 'template-1.html', sha256: 'b'.repeat(64), status: 'synthetic-rendered-fixture', kind: 'template', template_id: 1, template_name: 'Seed', slug: '/', role: 'customer' },
] });
test('Media description routes and views stay explicitly registered', () => {
    const actual = sourceInventory(root);
    for (const route of ['/services/{id}/media/descriptions', '/services/{id}/media/descriptions/receipts/{operationKey}']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
    }
    for (const view of ['customer/media-descriptions', 'customer/media-description-review', 'customer/media-description-receipt', 'customer/media-descriptions-unavailable']) assert.ok(actual.views.includes(view));
});

test('Both named member screens stay in the screenshot inventory', () => {
    const actual = sourceInventory(root);
    for (const view of ['member/downloads', 'member/private-page']) {
        assert.ok(actual.views.includes(view));
        assert.equal(actual.inlineViews[view], 'src/View/MemberScreenView.php');
    }
});

const inventory = { routes: [{ method: 'GET', route: '/' }, { method: 'POST', route: '/orders' }], views: ['home'], templateNames: ['Seed'] };

test('Current actual route/view/template registry is readable and nonempty', () => {
    const actual = sourceInventory(root);
    const retentionScreen = existsSync(resolve(root, 'views/customer/forms-retention-preview.php'));
    const addedHtmlGets = Number(retentionScreen) + (existsSync(resolve(root, 'src/Controllers/MediaDescriptionsController.php')) ? 2 : 0)
        + (existsSync(resolve(root, 'views/admin/certificate-expiry.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/admin/domain-expiry.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/admin/registrar-holds.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'src/Controllers/StoreVariantBatchesController.php')) ? 2 : 0)
        + (existsSync(resolve(root, 'src/Controllers/StoreStockCountsController.php')) ? 2 : 0)
        + (existsSync(resolve(root, 'src/Controllers/BuilderSectionsController.php')) ? 5 : 0)
        + (existsSync(resolve(root, 'src/Controllers/BuilderProjectPreviewController.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'src/View/BuilderBlockPreviews.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/customer/builder-project-source-review.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/admin/failed-mailboxes.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/customer/invoice-details.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/customer/store-product-sheet.php')) ? 1 : 0)
        + (existsSync(resolve(root, 'views/customer/websites.php')) ? 2 : 0)
        + (existsSync(resolve(root, 'views/public/design-review.php')) ? 1 : 0);
    if (existsSync(resolve(root, 'views/customer/websites.php'))) {
        for (const route of ['/websites', '/services/{id}/switch-website']) {
            assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
        }
        assert.ok(actual.views.includes('customer/websites'));
    }
    const recoveryGets = existsSync(resolve(root, 'src/Controllers/PasswordRecoveryController.php')) ? 2 : 0;
    const projectImage = actual.routes.find(r => r.method === 'GET' && r.route === '/services/{id}/builder/project-media/{assetId}');
    assert.ok(projectImage && !isHtmlRoute(projectImage), 'Private project media is binary, never a screenshot route.');
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/designs/{key}/preview' && isHtmlRoute(r)));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/designs/{key}/review' && isHtmlRoute(r)));
    assert.ok(actual.views.includes('public/design-review'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/builder/releases/preview' && !isHtmlRoute(r)));
    assert.equal(actual.routes.filter(r => r.method === 'GET').length, 128 + addedHtmlGets + recoveryGets);
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/media/picker' && !isHtmlRoute(r)));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/store/products/catalog.csv' && !isHtmlRoute(r)));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/billing/invoices/{id}/summary' && !isHtmlRoute(r)));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/billing/invoices/{id}' && isHtmlRoute(r)));
    assert.ok(actual.views.includes('customer/invoice-details'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/forms/{submissionId}/download' && !isHtmlRoute(r)));
    assert.equal(actual.routes.filter(isHtmlRoute).length, 110 + addedHtmlGets + recoveryGets);
    for (const route of ['/forgot-password', '/reset-password']) assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
    for (const view of ['auth/forgot-password', 'auth/reset-password']) assert.ok(actual.views.includes(view));
    if (retentionScreen) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/forms/retention-preview' && isHtmlRoute(r)));
        assert.ok(actual.views.includes('customer/forms-retention-preview'));
    }
    for (const suffix of ['', '/{memberId}', '/{memberId}/access', '/{memberId}/code', '/{memberId}/remove']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/paid-access/members' + suffix && isHtmlRoute(r)));
    }
    for (const view of ['paid-members-index', 'paid-member-detail', 'paid-member-choices', 'paid-member-review', 'paid-member-code', 'paid-member-remove', 'paid-member-recovery', 'paid-members-unavailable']) {
        assert.ok(actual.views.includes('customer/' + view));
    }
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/connection' && isHtmlRoute(r)));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/connection/challenge/{challengeId}' && !isHtmlRoute(r)));
    assert.ok(actual.views.includes('customer/site-connection'));
    assert.ok(actual.views.includes('customer/site-connection-unavailable'));
    assert.ok(actual.views.includes('customer/site-connection-record'));
    for (const route of ['/store/{publicationKey}', '/store/{publicationKey}/list', '/store/{publicationKey}/products/{productId}', '/services/{id}/store/publication', '/services/{id}/store/publication/preview']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
    }
    for (const route of ['/store/{publicationKey}/media/{mediaFilename}', '/services/{id}/store/publication/preview/media/{mediaFilename}']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && !isHtmlRoute(r)));
        assert.ok(actual.routes.some(r => r.method === 'HEAD' && r.route === route));
    }
    for (const view of ['customer/store-catalog-publication', 'customer/store-catalog-publication-review', 'customer/store-catalog-publication-unavailable', 'customer/builder-public-store-link']) {
        assert.ok(actual.views.includes(view));
    }
    if (actual.views.includes('admin/certificate-expiry')) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/admin/certificates/expiring' && isHtmlRoute(r)));
    }
    if (actual.views.includes('admin/domain-expiry')) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/admin/domains/expiring' && isHtmlRoute(r)));
    }
    if (actual.views.includes('admin/registrar-holds')) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/admin/registrar-holds' && isHtmlRoute(r)));
    }
    for (const route of ['/admin/alerts', '/admin/alerts/{id}']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
    }
    if (actual.views.includes('admin/failed-mailboxes')) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/admin/mail/failed-mailboxes' && isHtmlRoute(r)));
    }
    for (const view of ['admin/operator-alerts', 'admin/operator-alert', 'admin/operator-alert-unavailable']) {
        assert.ok(actual.views.includes(view));
    }
    for (const route of ['/community/{publicationKey}', '/community/{publicationKey}/categories/{categoryId}', '/community/{publicationKey}/threads/{threadId}']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
        assert.ok(actual.routes.some(r => r.method === 'HEAD' && r.route === route));
    }
    assert.ok(actual.views.includes('customer/forum-publication'));
    assert.ok(actual.views.includes('customer/forum-publication-review'));
    assert.ok(actual.routes.some(r => isHtmlRoute(r) && r.route === '/trials/{id}'));
    assert.ok(actual.views.includes('customer/signup-trial'));
    for (const route of [
        '/services/{id}/articles/{articleId}/download',
        '/services/{id}/articles/{articleId}/versions/{version}/download',
    ]) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && !isHtmlRoute(r)));
    }
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/admin/trial-offers' && isHtmlRoute(r)));
    assert.ok(actual.views.includes('admin/trial-offers'));
    assert.ok(actual.views.includes('customer/builder-support-widget'));
    assert.ok(actual.routes.some(r => r.route === '/services/{id}/builder/releases'));
    assert.ok(actual.views.includes('customer/builder-publication'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/builder/project-preview' && isHtmlRoute(r)));
    assert.ok(actual.views.includes('customer/builder-project-preview'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/builder/project-source-review' && isHtmlRoute(r)));
    assert.ok(actual.views.includes('customer/builder-project-source-review'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/builder/content-export' && !isHtmlRoute(r)));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/builder/sections/download' && !isHtmlRoute(r)));
    assert.ok(actual.partials.includes('customer/partials/builder-content-export'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/statistics'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/articles/time-preview'));
    assert.ok(actual.views.includes('customer/article-time-preview'));
    assert.ok(actual.routes.some(r => isHtmlRoute(r) && r.route === '/services/{id}/articles/topics'));
    assert.ok(actual.views.includes('customer/article-topics'));
    assert.ok(actual.routes.some(r => isHtmlRoute(r) && r.route === '/services/{id}/articles/planner'));
    assert.ok(actual.views.includes('customer/article-planner'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/articles/{articleId}/release'));
    assert.ok(actual.views.includes('customer/blog-release-review'));
    assert.ok(actual.views.includes('customer/statistics') && actual.views.includes('customer/statistics-error'));
    assert.ok(actual.views.includes('customer/service-detail') && actual.views.includes('errors/404'));
    for (const suffix of ['', '/receipts/{operationKey}']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/store/products/{productId}/stock-count' + suffix && isHtmlRoute(r)));
    }
    for (const view of ['customer/store-stock-count', 'customer/store-stock-count-unavailable']) {
        assert.ok(actual.views.includes(view));
    }
    assert.equal(actual.routes.filter(r => r.method === 'HEAD').length, 12);
    assert.ok(actual.routes.some(r => r.route === '/services/{id}/paid-access/private-pages'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/forum/threads/{threadId}/replies'));
    assert.ok(actual.views.includes('customer/forum-replies'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/forum/appearance-preview'));
    assert.ok(actual.views.includes('customer/forum-appearance-preview'));
    assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/forum/threads/{threadId}/replies/{replyId}/moderation'));
    assert.ok(actual.views.includes('customer/forum-reply-decision'));
    for (const suffix of ['', '/capture', '/receipts/{operationKey}', '/examples/{layout}', '/{sectionId}', '/{sectionId}/preview']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === '/services/{id}/builder/sections' + suffix && isHtmlRoute(r)));
    }
    for (const view of ['builder-sections', 'builder-section-capture', 'builder-section-detail', 'builder-section-receipt', 'builder-sections-unavailable']) {
        assert.ok(actual.views.includes('customer/' + view));
    }
    for (const route of ['/services/{id}/store/products/{productId}/variant-batches/new', '/services/{id}/store/products/{productId}/variant-batches/receipts/{receiptId}']) {
        assert.ok(actual.routes.some(r => r.method === 'GET' && r.route === route && isHtmlRoute(r)));
    }
    for (const view of ['customer/store-variant-batch', 'customer/store-variant-batch-review', 'customer/store-variant-batch-receipt', 'customer/store-variant-batch-unavailable']) assert.ok(actual.views.includes(view));
    assert.equal(actual.templateNames.length, 10);
});
test('Screenshot inventory lists mutation exclusions rather than executing them', () => {
    const excluded = validateCoverage(inventory, fixture());assert.equal(excluded.length, 1);assert.equal(excluded[0].route, '/orders');
});
test('New GET routes, PHP views and seeded templates cannot be silently omitted', () => {
    for (const changed of [{ ...inventory, routes: [...inventory.routes, { method: 'GET', route: '/new' }] },
        { ...inventory, views: [...inventory.views, 'new-view'] }, { ...inventory, templateNames: [...inventory.templateNames, 'New'] }]) {
        assert.throws(() => validateCoverage(changed, fixture()));
    }
});
test('A named route without an actual rendered screen is refused', () => {
    const value = fixture();value.entries = value.entries.filter(e => e.kind !== 'route');assert.throws(() => validateCoverage(inventory, value));
});
test('Template page omissions, duplicate pages and foreign template IDs are refused', () => {
    const missing = fixture();missing.templates[0].page_count = 2;assert.throws(() => validateCoverage(inventory, missing));
    const foreign = fixture();foreign.entries[1].template_id = 2;assert.throws(() => validateCoverage(inventory, foreign));
    const duplicate = fixture();duplicate.templates[0].page_count = 2;duplicate.entries.push({ ...duplicate.entries[1], id: 'template-2', file: 'template-2.html' });assert.throws(() => validateCoverage(inventory, duplicate));
});
test('Unsafe fixture paths, duplicate IDs, invalid roles and unlabelled live claims are refused', () => {
    for (const replacement of [{ file: '../secret' }, { id: 'home', file: 'home.html' }, { role: 'root' }, { status: 'live-accepted' }, { sha256: 'not-a-hash' }]) {
        const value = fixture();Object.assign(value.entries[1], replacement);assert.throws(() => validateCoverage(inventory, value));
    }
});

test('Duplicate template identities and mismatched page names cannot hide missing coverage', () => {
    const duplicate = fixture();duplicate.templates.push({ ...duplicate.templates[0] });assert.throws(() => validateCoverage(inventory, duplicate));
    const mismatch = fixture();mismatch.entries[1].template_name = 'Foreign';assert.throws(() => validateCoverage(inventory, mismatch));
    const unknown = fixture();unknown.entries.push({ id: 'extra', file: 'extra.html', sha256: 'c'.repeat(64), status: 'synthetic-rendered-fixture', kind: 'invented', role: 'public' });assert.throws(() => validateCoverage(inventory, unknown));
});

// Minimal synthetic source trees exercise registry parsing only. No PHP, browser,
// application bootstrap, registrar request or live content is executed.
function withRouteSource(source, check) {
    const directory = mkdtempSync(join(tmpdir(), 'sc-route-inventory-'));
    try {
        for (const path of ['bootstrap', 'views', 'src/Services']) mkdirSync(join(directory, path), { recursive: true });
        writeFileSync(join(directory, 'bootstrap/app.php'), source);
        writeFileSync(join(directory, 'views/home.php'), '<?php // synthetic view');
        writeFileSync(join(directory, 'src/Services/TemplateService.php'), "$this->createTemplate(['name' => 'Seed']);");
        check(sourceInventory(directory, { inlineViews: {} }));
    } finally { rmSync(directory, { recursive: true, force: true }); }
}

test('Whitespace, line breaks, method case and literal quote style cannot hide registered pages', () => {
    for (const declaration of [
        "$app->router()->get ('/new', $handler);",
        "$app->ROUTER()->get('/new', $handler);",
        "$app->router /* comment */ ()->get('/new', $handler);",
        "$app->router() /* comment */ ->get('/new', $handler);",
        "$app->router( /* comment */ )->get('/new', $handler);",
        "$app->router // comment\n ()->get('/new', $handler);",
        "$app->router # comment\n ()->get('/new', $handler);",
        '$app->router()->get("/new", $handler);',
        "$app->router ( )-> get ( '/new' , $handler);",
        "$app->router()\n ->\n GET\n (\n '/new', $handler);",
    ]) {
        withRouteSource("$app->router()->get('/', $handler);\n" + declaration, actual => {
            assert.deepEqual(actual.routes, [{ method: 'GET', route: '/' }, { method: 'GET', route: '/new' }]);
            assert.throws(() => validateCoverage(actual, fixture()), /GET route inventory omission/);
        });
    }
});

test('Unsupported, computed, interpolated and escaped declarations fail closed instead of disappearing', () => {
    for (const declaration of [
        "$app->router()->put ('/new', $handler);",
        "$app->router()->get($path, $handler);",
        "$app->router()->get('/new' . $suffix, $handler);",
        '$app->router()->get("/new/$id", $handler);',
        '$app->router()->get("/new/{$id}", $handler);',
        '$app->router()->get("/new/\\x61", $handler);',
        "$app->router()->$method('/new', $handler);",
        "$app->router()->get(/* dynamic declaration */ '/new', $handler);",
    ]) {
        assert.throws(() => withRouteSource("$app->router()->get('/', $handler);\n" + declaration, () => {}),
            /Unrecognized route|Unsupported route|Interpolated route/);
    }
});

test('Duplicate route declarations are rejected but GET and POST on one path remain distinct', () => {
    assert.throws(() => withRouteSource("$app->router()->get('/', $a); $app->router()->GET (\"/\", $b);", () => {}), /Duplicate route/);
    withRouteSource("$app->router()->get('/', $a); $app->router()->post ('/', $b);", actual => {
        assert.deepEqual(actual.routes, [{ method: 'GET', route: '/' }, { method: 'POST', route: '/' }]);
        assert.equal(validateCoverage(actual, fixture())[0].method, 'POST');
    });
});


test('Shared partial coverage is explicit and missing partials fail closed', () => {
    const inv = { ...inventory, partials: ['customer/partials/site-navigation'] };
    assert.throws(() => validateCoverage(inv, fixture()), /Unrendered shared/);
    const manifest = fixture(); manifest.rendered_partials = [...inv.partials];
    assert.equal(validateCoverage(inv, manifest).length, 1);
});
test('Unrecognized download-like GET routes still require rendered coverage', () => {
    for (const route of ['/downloads/new', '/my-access/{portalKey}/pages/{pageId}', '/my-access/{portalKey}/pages/{pageId}/attachments/preview']) {
        assert.throws(() => validateCoverage({ ...inventory, routes: [...inventory.routes, { method: 'GET', route }] }, fixture()), /GET route inventory omission/);
    }
});

test('Only registered binary PDF handlers can bypass rendered page coverage', () => {
    const route = '/my-access/{portalKey}/pages/{pageId}/attachments/{generation}';
    const prefix = "$app->router()->get('/', $handler);" + "\n$app->router()->get('" + route + "', ";
    const handler = "[App\\Controllers\\MemberDownloadController::class, 'pageAttachment']";
    withRouteSource(prefix + handler + ');', actual => {
        const input = fixture();
        assert.equal(validateCoverage(actual, input)[0].status, 'excluded-binary-download');
        input.routes.push(route);
        assert.throws(() => validateCoverage(actual, input), /GET route inventory omission/);
    });
    assert.throws(() => withRouteSource(prefix + handler.replace('pageAttachment', 'page') + ');', () => {}),
        /Binary download route handler changed/);
});

test('Only the registered Builder and Media JSON handlers bypass HTML captures', () => {
    for (const [route, controller, action, coverage] of [
        ['/services/{id}/builder/support', 'BuilderController', 'supportWidget', /SupportBuilderTest/],
        ['/services/{id}/builder/releases/preview', 'BuilderSectionsController', 'releasePreview', /BuilderAuthoringReleaseTest/],
        ['/services/{id}/media/picker', 'MediaController', 'picker', /MediaPickerTest/],
    ]) {
        const prefix = "$app->router()->get('/', $handler);\n$app->router()->get('" + route + "', ";
        const handler = "[App\\Controllers\\" + controller + "::class, '" + action + "']";
        withRouteSource(prefix + handler + ');', actual => {
            const [excluded] = validateCoverage(actual, fixture());
            assert.equal(excluded.status, 'excluded-json-api');
            assert.match(excluded.reason, coverage);
        });
        for (const changed of [handler.replace(controller, 'OtherController'), handler.replace(action, 'index'), '$handler']) {
            assert.throws(() => withRouteSource(prefix + changed + ');', () => {}), /JSON route handler changed/);
        }
    }
});

test('Only the registered private media image handler bypasses HTML captures', () => {
    const route = '/services/{id}/media/{assetId}/image';
    const prefix = "$app->router()->get('/', $handler);\n$app->router()->get('" + route + "', ";
    withRouteSource(prefix + "[App\\Controllers\\MediaController::class, 'image']);", actual => {
        assert.equal(validateCoverage(actual, fixture())[0].status, 'excluded-image-preview');
    });
    for (const handler of ["[App\\Controllers\\OtherController::class, 'image']", "[App\\Controllers\\MediaController::class, 'index']", '$handler']) {
        assert.throws(() => withRouteSource(prefix + handler + ');', () => {}), /Image route handler changed/);
    }
});

test('Only explicit private saved-article text handlers bypass HTML captures', () => {
    for (const route of [
        '/services/{id}/articles/{articleId}/download',
        '/services/{id}/articles/{articleId}/versions/{version}/download',
    ]) {
        const prefix = "$app->router()->get('/', $handler);\n$app->router()->get('" + route + "', ";
        withRouteSource(prefix + "[App\\Controllers\\BlogController::class, 'download']);", actual => {
            assert.equal(validateCoverage(actual, fixture())[0].status, 'excluded-text-download');
        });
        for (const handler of ["[App\\Controllers\\OtherController::class, 'download']", "[App\\Controllers\\BlogController::class, 'preview']", '$handler']) {
            assert.throws(() => withRouteSource(prefix + handler + ');', () => {}), /Text download route handler changed/);
        }
    }
});


test('Stock worksheet CSV exclusion requires the exact guarded download controller', () => {
    const prefix = "$app->router()->get('/', $handler);\n$app->router()->get('/services/{id}/store/products/{productId}/variants/stock-count', ";
    withRouteSource(prefix + "[App\\Controllers\\StoreProductsController::class, 'stockCountWorksheet']);", actual => {
        assert.equal(validateCoverage(actual, fixture())[0].status, 'excluded-text-download');
    });
    assert.throws(() => withRouteSource(prefix + "[App\\Controllers\\StoreProductsController::class, 'variants']);", () => {}), /Text download route handler changed/);
});


test('Saved Builder content JSON attachment exclusion requires its exact handler and path', () => {
    const route = '/services/{id}/builder/content-export';
    const prefix = "$app->router()->get('/', $handler);\n$app->router()->get('" + route + "', ";
    const handler = "[App\\Controllers\\BuilderController::class, 'downloadContent']";
    withRouteSource(prefix + handler + ');', actual => {
        const excluded = validateCoverage(actual, fixture());
        assert.equal(excluded.length, 1);
        assert.equal(excluded[0].route, route);
        assert.equal(excluded[0].status, 'excluded-json-download');
        assert.match(excluded[0].reason, /Private saved Builder content JSON attachment/);
        assert.match(excluded[0].reason, /direct-customer authority/);
        assert.match(excluded[0].reason, /failure responses/);
        const substituted = fixture();
        substituted.routes[0] = route;
        assert.throws(() => validateCoverage(actual, substituted), /GET route inventory omission or substitution/);
        const inventedCapture = fixture();
        inventedCapture.entries[0].route = route;
        assert.throws(() => validateCoverage(actual, inventedCapture), /Uncaptured GET route/);
    });
    for (const changed of [
        "[App\\Controllers\\OtherController::class, 'downloadContent']",
        "[App\\Controllers\\BuilderController::class, 'index']",
        "[App\\Controllers\\BuilderController::class, 'supportWidget']",
        '$handler',
    ]) {
        assert.throws(() => withRouteSource(prefix + changed + ');', () => {}), /JSON download route handler changed/);
    }
    for (const unregistered of [route + '.json', route + '/preview', '/services/{id}/builder/other-export']) {
        const source = "$app->router()->get('/', $handler);\n$app->router()->get('" + unregistered + "', " + handler + ');';
        withRouteSource(source, actual => {
            assert.equal(isHtmlRoute(actual.routes[1]), true);
            assert.throws(() => validateCoverage(actual, fixture()), /GET route inventory omission/);
        });
    }
});

test('Builder content export partial cannot be omitted or replaced by another included partial', () => {
    const inv = { ...inventory, partials: ['customer/partials/builder-content-export'] };
    assert.throws(() => validateCoverage(inv, fixture()), /Unrendered shared PHP partial/);
    const substituted = fixture();
    substituted.rendered_partials = ['customer/partials/site-navigation'];
    assert.throws(() => validateCoverage(inv, substituted), /Unrendered shared PHP partial/);
    const complete = fixture();
    complete.rendered_partials = [...inv.partials];
    assert.equal(validateCoverage(inv, complete).length, 1);
});

test('My sections JSON is excluded only for its exact private download handler', () => {
    const route = '/services/{id}/builder/sections/download';
    const prefix = "$app->router()->get('/', $handler);\n$app->router()->get('" + route + "', ";
    const handler = "[App\\Controllers\\BuilderSectionsController::class, 'download']";
    withRouteSource(prefix + handler + ');', actual => {
        const excluded = validateCoverage(actual, fixture());
        assert.equal(excluded.length, 1);
        assert.equal(excluded[0].route, route);
        assert.equal(excluded[0].status, 'excluded-json-download');
        assert.match(excluded[0].reason, /My sections JSON reference/);
    });
    assert.throws(() => withRouteSource(prefix + handler.replace("'download'", "'index'") + ');', () => {}), /JSON download route handler changed/);
});
