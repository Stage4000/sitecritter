<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

/** Keep import advice useful without saving or redisplaying exception, database or provider details. */
final class BuilderImportFailureMessage
{
    public const NO_PAGES = 'No importable pages were found in this ZIP. Use an HTML export containing index.html or index.htm, or compatible Builder JSON. Site.pro Backup/Restore archives are not HTML exports.';
    public const CONTENT_COPY = 'Saved content JSON is a reference copy. It cannot restore drafts. Choose a compatible site export. No pages were replaced.';
    public const PROJECT = 'This form cannot import editable .sitecritter project files. They need a separate importer.';
    public const NESTED = 'The page fields in this JSON contain structured data. Choose a text-based site export. No pages were replaced.';
    public const UNAVAILABLE = 'SiteCritter could not finish the import. Review the source and try again, or contact support.';

    public static function fromFailure(Throwable $failure): string
    {
        return self::fromRecorded($failure->getMessage());
    }

    public static function fromRecorded(mixed $message): string
    {
        return match ($message) {
            BuilderImportTarget::REVIEW,
            BuilderImportTarget::PUBLISHED,
            BuilderImportTarget::CHANGED,
            BuilderImportInputLimit::TOO_LARGE,
            BuilderImportInputLimit::TOO_MANY_PAGES,
            'Choose an import file to continue.',
            'Import upload failed. Select a file and try again.',
            self::CONTENT_COPY,
            self::PROJECT,
            self::NESTED,
            'This uploader accepts compatible Builder JSON, single HTML files, and ZIP exports.',
            'Uploaded import file is not available.',
            'This service does not have a website available for import.',
            'This plan does not include the website builder, or this website has not explicitly enrolled.',
            'Import an HTML ZIP into an unpublished Builder website.',
            'Import an HTML ZIP into an empty Builder website. No existing pages were replaced.',
            'Stored import source file is missing.',
            'Unsupported import source format.',
            'Unable to read import source JSON.',
            'Import JSON is invalid.',
            'No importable pages were found in the JSON export.',
            'Unable to read import source HTML.',
            'Unable to open ZIP import source.',
            'A ZIP page file was empty or could not be read completely.',
            'A ZIP can import up to 100 Builder pages.',
            self::NO_PAGES,
            'The ZIP contains more than 1,000 files and folders.',
            'The ZIP contains an unsafe file path.',
            'Import up to 100 HTML or JSON files, at 1 MB each and 8 MB total.',
            'Unable to read a ZIP file entry.',
            'ZIP page names must use letters, digits, and single hyphens between words.',
            'A ZIP page route exceeds 190 characters.',
            'An HTML ZIP needs index.html or index.htm at its root, or inside one common export folder.',
            'More than one ZIP page maps to the same Builder route.' => $message,
            default => self::UNAVAILABLE,
        };
    }
}
