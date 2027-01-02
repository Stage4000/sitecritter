<?php

declare(strict_types=1);

use App\Services\BuilderImportTarget;
use App\Services\BuilderReplacementReview;

if (BuilderImportTarget::published($website)): ?>
    <div class="import-review mb-3">
        <div>
            <strong>Keep published pages in place</strong>
            <p>Site imports can replace a whole set of pages. Import your files on an empty, unpublished Builder site.</p>
        </div>
        <a class="d-inline-flex align-items-center" href="#builder-pages">Review saved pages</a>
    </div>
<?php else:
    $draftCount = count($website['pages']);
?>
<form data-site-source-import method="post" action="/services/<?= e((string) $service['id']) ?>/builder/imports" enctype="multipart/form-data" autocomplete="off">
    <?= csrf_input() ?>
    <div class="mb-3">
        <label class="form-label" for="builder-import-file">Upload site export</label>
        <input class="form-control" id="builder-import-file" type="file" name="import_file" accept=".json,.html,.htm,.zip" required aria-describedby="builder-import-file-help">
        <div class="form-text" id="builder-import-file-help">
            <p class="mb-2">Compatible Builder JSON (text-based, alone or in a ZIP) and single HTML files import as drafts.</p>
            <p class="mb-2"><strong>HTML ZIP:</strong> Use an empty, unpublished Builder site. Include index.html or index.htm at the top level or in one export folder.</p>
            <p class="mb-0">Site.pro Backup/Restore archives are not HTML exports. Editable .sitecritter project files need a separate importer.</p>
            <?php if ($draftCount === 0 && !empty($builder_content_export_allowed)): ?>
                <a class="d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>/builder/project-preview">Check a .sitecritter project</a>
            <?php endif; ?>
        </div>
        <div class="import-check mt-3">
            <button type="submit" name="check_file" value="1" formnovalidate class="btn btn-outline-secondary" data-check-source
                    formaction="/services/<?= (int) $service['id'] ?>/builder/imports/check"
                    aria-describedby="import-check-hint">Check file</button>
            <p class="form-text mb-0" id="import-check-hint">Check a file without saving or queuing it. ZIP checks cover the directory only.</p>
            <div role="status" aria-atomic="true" data-check-result></div>
        </div>
        <details class="import-limits small">
            <summary>File limits and what transfers</summary>
            <p>Up to 1 MB for HTML, 4 MB for JSON, or 32 MB for ZIP. A ZIP can contain up to 100 HTML or JSON files, each up to 1 MB and 8 MB combined when unpacked. Smaller server upload limits may apply.</p>
            <p class="mb-0">Review imported text, nested URLs and links before publishing. Add images and rebuild unsupported features. For an editable project, choose Preview a SiteCritter project on a fresh, empty Builder site. Ask support if you only have a backup.</p>
        </details>
    </div>
    <?php if ($draftCount > 0): ?>
        <div class="import-review mb-3">
            <div>
                <strong id="builder-import-count"><?= $draftCount === 1 ? 'One draft will be replaced' : $draftCount . ' drafts will be replaced' ?></strong>
                <p id="builder-import-impact">A successful import removes these drafts and their revision history. Keep a copy first. A saved content download cannot restore your drafts.</p>
            </div>
            <div class="d-flex flex-wrap column-gap-3">
                <?php $filteredDrafts = ($builderPageSearch ?? '') !== '' || ($builderPageQuality ?? '') !== '' || !empty($builderChangesOnly); ?>
                <a class="d-inline-flex flex-wrap gap-1 align-items-center" data-review-drafts
                   <?php if ($filteredDrafts): ?>
                       href="/services/<?= (int) $service['id'] ?>/builder#builder-pages" target="_blank" rel="noopener noreferrer"
                   <?php else: ?>
                       href="#builder-pages"
                   <?php endif; ?>
                >Review pages<?php if ($filteredDrafts): ?> <span data-review-window>in a new tab</span><?php endif; ?></a>
                <a class="d-inline-flex align-items-center" href="#builder-content-download">Download options</a>
            </div>
            <label class="d-flex align-items-start gap-2" style="min-height:44px">
                <input type="checkbox" class="form-check-input flex-shrink-0" required
                       name="replace_drafts" value="<?= e(BuilderReplacementReview::version($website)) ?>"
                       aria-describedby="builder-import-count builder-import-impact">
                <span>Replace my saved drafts with this import</span>
            </label>
        </div>
    <?php endif; ?>
    <p class="small">Changes you save while the upload waits will stop the import. Check import history before editing.</p>
    <button class="btn btn-primary" style="min-height:44px" type="submit" data-queue-source>Queue import</button>
</form>
<script src="/assets/builder-import-check.js?v=1" defer></script>
<?php endif; ?>
