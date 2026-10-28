import { test } from 'node:test';
import assert from 'node:assert/strict';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { sourceInventory, validateCoverage } from './screenshot-inventory.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const fixture = () => ({ version: 1, routes: ['/'], templates: [{ id: 1, name: 'Seed', page_count: 1 }], entries: [
    { id: 'home', file: 'home.html', sha256: 'a'.repeat(64), status: 'synthetic-rendered-fixture', kind: 'route', route: '/', view: 'home', role: 'public' },
    { id: 'template-1', file: 'template-1.html', sha256: 'b'.repeat(64), status: 'synthetic-rendered-fixture', kind: 'template', template_id: 1, template_name: 'Seed', slug: '/', role: 'customer' },
] });
const inventory = { routes: [{ method: 'GET', route: '/' }, { method: 'POST', route: '/orders' }], views: ['home'], templateNames: ['Seed'] };

test('Current actual route/view/template registry is readable and nonempty', () => {
    const actual = sourceInventory(root);
    assert.equal(actual.routes.filter(r => r.method === 'GET').length, 21);
    assert.ok(actual.views.includes('customer/service-detail') && actual.views.includes('errors/404'));
    assert.equal(actual.templateNames.length, 8);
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
