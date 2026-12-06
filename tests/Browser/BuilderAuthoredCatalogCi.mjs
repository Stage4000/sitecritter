import assert from 'node:assert/strict';
import {execFileSync, spawn} from 'node:child_process';
import {fileURLToPath} from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const suite = fileURLToPath(new URL('BuilderAuthoredCatalogTest.mjs', import.meta.url));
const php = String.raw`
 require 'tests/bootstrap.php';
 echo json_encode([
  'designs'=>array_map(static fn(array $design): array =>
   ['id'=>$design['id'],'type'=>$design['content']['type']], App\Services\BuilderAuthoredCatalog::snapshot()),
  'galleryAdmitted'=>App\Services\BuilderLibraryMedia::admitted(),
 ], JSON_THROW_ON_ERROR);
`;
const {designs, galleryAdmitted} = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', php], {
    cwd:root, encoding:'utf8', maxBuffer:1024*1024,
}));
const allIds = designs.map(({id}) => id);
assert.equal(new Set(allIds).size, allIds.length, 'all canonical layout identities are unique');
const nonHeroes = designs.filter(({type}) => type !== 'hero');
const types = new Set(nonHeroes.map(({type}) => type));
for (const type of ['cards','process','pricing','content','cta','facts','faq','features','form','testimonials']) {
    assert.ok(types.has(type), 'actual catalog covers ' + type);
}
assert.equal(types.has('gallery'), galleryAdmitted, 'gallery availability follows the real media-admission gate');

// Sort by stable ID then deal round-robin. This spreads type-specific variants
// across the batches rather than putting all expensive media/form cases together.
const ids = nonHeroes.map(({id}) => id).sort();
const shards = Array.from({length:Math.min(10, ids.length)}, () => []);
ids.forEach((id, index) => shards[index % shards.length].push(id));
assert.deepEqual(shards.flat().sort(), ids, 'every non-hero is in exactly one shard');
console.log(JSON.stringify({designs:ids.length, heroesCoveredSeparately:allIds.length-ids.length, shardSizes:shards.map(list=>list.length), galleryAdmitted}));

if (process.argv.length > 2) {
    assert.deepEqual(process.argv.slice(2), ['--plan'], 'unknown render runner arguments');
} else {
    // The existing focused test verifies that every requested ID was actually
    // parsed and rendered; it still owns the same 240s per-case timeout and assertions.
    let index = 0;
    let failed = false;
    async function worker() {
        while (!failed && index < shards.length) {
            const shard = index++;
            console.log('Starting authored render shard ' + (shard+1) + '/' + shards.length);
            const child = spawn(process.execPath, ['--test', suite], {
                cwd:root,
                env:{...process.env, BUILDER_AUTHORED_IDS:shards[shard].join(',')},
                stdio:'inherit',
            });
            const passed = await new Promise(resolve => {
                child.once('error', error => {
                    console.error(error.message);
                    resolve(false);
                });
                child.once('exit', (code, signal) => resolve(code === 0 && signal === null));
            });
            if (!passed) {
                console.error('Authored render shard ' + (shard+1) + ' failed.');
                failed = true;
            }
        }
    }
    await Promise.all([worker(), worker()]);
    assert.equal(failed, false, 'all authored block render shards must pass');
    assert.equal(index, shards.length, 'all authored render shards ran');
}
