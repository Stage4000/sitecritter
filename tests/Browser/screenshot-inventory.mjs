import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';

const binaryDownloadHandlers = new Map([
    ['/my-access/{portalKey}/downloads/{assetId}', 'download'],
    ['/my-access/{portalKey}/pages/{pageId}/attachments/{generation}', 'pageAttachment'],
]);
const textDownloadHandlers = new Map([
    ['/services/{id}/forms/{submissionId}/download', ['SiteWorkspaceController', 'downloadMessage']],
    ['/billing/invoices/{id}/summary', ['CustomerController', 'downloadInvoiceSummary']],
    ['/services/{id}/connection/challenge/{challengeId}', ['SiteConnectionController', 'download']],
    ['/services/{id}/store/products/{productId}/variants/stock-count', ['StoreProductsController', 'stockCountWorksheet']],
    ['/services/{id}/store/products/catalog.csv', ['StoreProductsController', 'catalogWorksheet']],
    ['/services/{id}/articles/{articleId}/download', ['BlogController', 'download']],
    ['/services/{id}/articles/{articleId}/versions/{version}/download', ['BlogController', 'download']],
]);
const jsonHandlers = new Map([
    ['/services/{id}/builder/releases/preview', {
        handler: ['BuilderSectionsController', 'releasePreview'],
        reason: 'BuilderAuthoringReleaseTest covers the private release preview JSON and the screens that consume it.',
    }],
    ['/services/{id}/builder/support', {
        handler: ['BuilderController', 'supportWidget'],
        reason: 'SupportBuilderTest covers access to the Builder support widget JSON configuration.',
    }],
    ['/services/{id}/media/picker', {
        handler: ['MediaController', 'picker'],
        reason: 'MediaPickerTest covers private image search, ownership and pagination in this JSON response.',
    }],
]);
const jsonDownloadHandlers = new Map([
    ['/services/{id}/builder/content-export', ['BuilderController', 'downloadContent']],
    ['/services/{id}/builder/sections/download', ['BuilderSectionsController', 'download']],
]);
const imageHandlers = new Map([
    ['/services/{id}/media/{assetId}/image', ['MediaController', 'image']],
    ['/services/{id}/builder/project-media/{assetId}', ['BuilderProjectPreviewController', 'image']],
    ['/services/{id}/store/publication/preview/media/{mediaFilename}', ['StoreCatalogPublicationController', 'previewMedia']],
    ['/store/{publicationKey}/media/{mediaFilename}', ['PublicStoreCatalogController', 'media']],
]);

export function isHtmlRoute({ method, route }) {
    return method === 'GET' && !binaryDownloadHandlers.has(route) && !textDownloadHandlers.has(route) && !jsonHandlers.has(route) && !jsonDownloadHandlers.has(route) && !imageHandlers.has(route);
}

const memberInlineViews = Object.freeze({
    'member/downloads': 'src/View/MemberScreenView.php',
    'member/private-page': 'src/View/MemberScreenView.php',
});

export function sourceInventory(root, { inlineViews = memberInlineViews } = {}) {
    const source = readFileSync(resolve(root, 'bootstrap/app.php'), 'utf8');
    const routes = routeInventory(source);
    const views = [], partials = [];
    function walk(directory) {
        for (const entry of readdirSync(resolve(root, 'views', directory), { withFileTypes: true })) {
            const name = directory ? `${directory}/${entry.name}` : entry.name;
            if (entry.isDirectory()) walk(name);
            else if (name.endsWith('.php') && !name.startsWith('layouts/')) (name.includes('/partials/') ? partials : views).push(name.slice(0, -4));
        }
    }
    walk('');
    for (const [view, path] of Object.entries(inlineViews)) {
        assert.ok(!views.includes(view), 'Duplicate screenshot view source: ' + view);
        assert.ok(readFileSync(resolve(root, path), 'utf8').length > 0, 'Missing screenshot view source: ' + view);
        views.push(view);
    }
    const templateNames = [...readFileSync(resolve(root, 'src/Services/TemplateService.php'), 'utf8')
        .matchAll(/\$this->createTemplate\(\[\s*'name' => '([^']+)'/g)].map(([, name]) => name);
    assert.ok(templateNames.length > 0, 'Seeded template registry not recognized');
    return { routes, views: views.sort(), inlineViews, partials: partials.sort(), templateNames: templateNames.sort() };
}

export function viewSourcePaths(inventory) {
    return [...new Set([...inventory.views, ...(inventory.partials || [])]
        .map(view => inventory.inlineViews?.[view] ?? `views/${view}.php`))];
}

export function routeInventory(source) {
    // This is a deliberately bounded source registry, not a PHP interpreter.
    // Every router call must be understood: formatting changes must not turn a
    // registered page into a silently omitted screenshot requirement.
    const trivia = String.raw`(?:\s|/\*[\s\S]*?\*/|//[^\r\n]*(?:\r?\n|$)|\#[^\r\n]*(?:\r?\n|$))*`;
    const calls = [...source.matchAll(new RegExp(String.raw`\brouter${trivia}\(${trivia}\)${trivia}->`, 'gi'))];
    assert.ok(calls.length > 0, 'Route registry not recognized');
    const routes = calls.map(call => {
        const remainder = source.slice(call.index + call[0].length);
        const added = remainder.match(/^\s*add\s*\(\s*(['"])(HEAD)\1\s*,\s*(['"])(\/[^\\\r\n'"]*)\3\s*,/i);
        const declaration = remainder.match(/^\s*([a-zA-Z_]\w*)\s*\(\s*(['"])(\/[^\\\r\n'"]*)\2\s*,/);
        assert.ok(added || declaration, 'Unrecognized route declaration; update inventory explicitly');
        const method = added ? added[2] : declaration[1];
        const quote = added ? added[3] : declaration[2];
        const route = added ? added[4] : declaration[3];
        assert.ok(['get', 'post', 'head'].includes(method.toLowerCase()), 'Unsupported route method; update inventory explicitly');
        assert.ok(quote !== '"' || !route.includes('$'), 'Interpolated route is not a static inventory path');
        const binaryHandler = binaryDownloadHandlers.get(route);
        if (binaryHandler && /^(GET|HEAD)$/i.test(method)) {
            const handler = remainder.slice((added ?? declaration)[0].length).match(
                /^\s*\[\s*App\\Controllers\\MemberDownloadController\s*::\s*class\s*,\s*(['"])(\w+)\1\s*,?\s*\]\s*,?\s*\)/,
            );
            assert.equal(handler?.[2], binaryHandler, 'Binary download route handler changed; review exclusion');
        }
        const textHandler = textDownloadHandlers.get(route);
        if (textHandler && /^(GET|HEAD)$/i.test(method)) {
            const handler = remainder.slice((added ?? declaration)[0].length).match(
                /^\s*\[\s*App\\Controllers\\(\w+)\s*::\s*class\s*,\s*(['"])(\w+)\2\s*,?\s*\]\s*,?\s*\)/,
            );
            assert.deepEqual(handler && [handler[1], handler[3]], textHandler, 'Text download route handler changed; review exclusion');
        }
        const jsonHandler = jsonHandlers.get(route);
        if (jsonHandler && /^GET$/i.test(method)) {
            const handler = remainder.slice((added ?? declaration)[0].length).match(
                /^\s*\[\s*App\\Controllers\\(\w+)\s*::\s*class\s*,\s*(['"])(\w+)\2\s*,?\s*\]\s*,?\s*\)/,
            );
            assert.deepEqual(handler && [handler[1], handler[3]], jsonHandler.handler, 'JSON route handler changed; review exclusion');
        }
        const jsonDownloadHandler = jsonDownloadHandlers.get(route);
        if (jsonDownloadHandler && /^(GET|HEAD)$/i.test(method)) {
            const handler = remainder.slice((added ?? declaration)[0].length).match(
                /^\s*\[\s*App\\Controllers\\(\w+)\s*::\s*class\s*,\s*(['"])(\w+)\2\s*,?\s*\]\s*,?\s*\)/,
            );
            assert.deepEqual(handler && [handler[1], handler[3]], jsonDownloadHandler, 'JSON download route handler changed; review exclusion');
        }
        const imageHandler = imageHandlers.get(route);
        if (imageHandler && /^(GET|HEAD)$/i.test(method)) {
            const handler = remainder.slice((added ?? declaration)[0].length).match(
                /^\s*\[\s*App\\Controllers\\(\w+)\s*::\s*class\s*,\s*(['"])(\w+)\2\s*,?\s*\]\s*,?\s*\)/,
            );
            assert.deepEqual(handler && [handler[1], handler[3]], imageHandler, 'Image route handler changed; review exclusion');
        }
        return { method: method.toUpperCase(), route };
    });
    assert.equal(new Set(routes.map(r => `${r.method} ${r.route}`)).size, routes.length, 'Duplicate route declaration');
    return routes;
}

export function validateCoverage(inventory, manifest) {
    assert.equal(manifest.version, 1);
    assert.ok(Array.isArray(manifest.entries) && manifest.entries.length > 0);
    const routes = inventory.routes.filter(isHtmlRoute).map(r => r.route).sort();
    assert.deepEqual([...manifest.routes].sort(), routes, 'GET route inventory omission or substitution');
    assert.ok(Array.isArray(manifest.routes) && Array.isArray(manifest.templates));
    assert.equal(new Set(manifest.templates.map(t => t.id)).size, manifest.templates.length, 'Duplicate template identity');
    assert.equal(new Set(manifest.templates.map(t => t.name)).size, manifest.templates.length, 'Duplicate template name');
    const ids = new Set(), files = new Set();
    for (const entry of manifest.entries) {
        assert.ok(['route', 'error', 'state', 'template'].includes(entry.kind), 'Unknown screen kind');
        assert.equal(typeof entry.id, 'string');
        assert.match(entry.id, /^[a-z0-9-]+$/);
        assert.equal(entry.file, `${entry.id}.html`);
        assert.match(entry.sha256, /^[a-f0-9]{64}$/);
        assert.equal(entry.status, 'synthetic-rendered-fixture');
        assert.ok(['public', 'customer', 'admin'].includes(entry.role));
        assert.ok(!ids.has(entry.id) && !files.has(entry.file), 'Duplicate screen');ids.add(entry.id);files.add(entry.file);
    }
    assert.deepEqual(manifest.entries.filter(e => e.kind === 'route').map(e => e.route).sort(), routes, 'Uncaptured GET route');
    assert.deepEqual([...new Set(manifest.entries.filter(e => e.view && e.view !== 'builder-preview').map(e => e.view))].sort(), inventory.views, 'Uncaptured PHP view');
    assert.deepEqual([...(manifest.rendered_partials || [])].sort(), inventory.partials || [], 'Unrendered shared PHP partial');
    assert.deepEqual(manifest.templates.map(t => t.name).sort(), inventory.templateNames, 'Uncaptured seeded template');
    for (const template of manifest.templates) {
        assert.ok(Number.isInteger(template.id) && template.id > 0 && Number.isInteger(template.page_count) && template.page_count > 0);
        const pages = manifest.entries.filter(e => e.kind === 'template' && e.template_id === template.id);
        assert.equal(pages.length, template.page_count, 'Uncaptured template page');
        assert.equal(new Set(pages.map(p => p.slug)).size, pages.length, 'Duplicate template page');
        for (const page of pages) {
            assert.equal(page.template_name, template.name, 'Template name/identity mismatch');
            assert.equal(typeof page.slug, 'string');assert.ok(page.slug.length > 0, 'Missing template page slug');
        }
    }
    assert.ok(manifest.entries.every(e => e.kind !== 'template' || manifest.templates.some(t => t.id === e.template_id)), 'Unknown template');
    return inventory.routes.filter(r => !isHtmlRoute(r)).map(r => ({ ...r,
        status: r.method === 'GET' ? (textDownloadHandlers.has(r.route) ? 'excluded-text-download' : jsonDownloadHandlers.has(r.route) ? 'excluded-json-download' : jsonHandlers.has(r.route) ? 'excluded-json-api' : imageHandlers.has(r.route) ? 'excluded-image-preview' : 'excluded-binary-download') : r.method === 'HEAD' ? 'excluded-head-no-body' : 'excluded-action-not-page',
        reason: r.method === 'GET' ? (jsonDownloadHandlers.has(r.route) ? (r.route.endsWith('/sections/download') ? 'Private My sections JSON reference; exact bytes, owner authority and the no-partial-download limit are covered by BuilderSectionLibrary tests.' : 'Private saved Builder content JSON attachment, not an HTML page; exact bytes, direct-customer authority, privacy and failure responses are tested separately by BuilderContentExportTest and BuilderProductAuthoringTest.') : textDownloadHandlers.has(r.route) ? (r.route.startsWith('/services/{id}/connection/') ? 'Private expiring verification-file attachment; actual bytes, authority, expiry and bodyless HEAD are tested separately by SiteConnection owner tests.' : r.route === '/services/{id}/store/products/catalog.csv' ? 'Private product draft CSV attachment; scoped filters, bytes, and formula handling are tested by StoreCatalogWorksheetTest.' : 'Private saved article text; actual response bytes and authorization are tested by BlogTextDownloadTest and ArticleTextDownloadTest.') : jsonHandlers.has(r.route) ? jsonHandlers.get(r.route).reason : imageHandlers.has(r.route) ? (r.route.includes('/project-media/') ? 'Authenticated Builder project image bytes are not HTML; private Save browser tests verify their exact scope and bytes.' : 'Image bytes are not HTML; media and Store catalog tests verify route admission, exact bytes, MIME and bodyless HEAD.') : 'Private PDF byte response, not an HTML page; admission and bytes require separate download tests.') : r.method === 'HEAD' ? 'HEAD has no response body to screenshot; authorization and headers require separate tests.' : 'No form submission, provider call or state mutation in screenshot capture.' }));
}

export function sha256(bytes) { return createHash('sha256').update(bytes).digest('hex'); }

