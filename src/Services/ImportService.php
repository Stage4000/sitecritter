<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class ImportService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $file
     * @return array{string,string,string}
     */
    private static function uploadSource(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Import upload failed. Select a file and try again.');
        }

        $originalName = (string) ($file['name'] ?? 'import.dat');
        $tmpName = (string) ($file['tmp_name'] ?? '');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['json', 'html', 'htm', 'zip'];

        if ($extension === 'sitecritter') {
            throw new RuntimeException(BuilderImportFailureMessage::PROJECT);
        }

        if (!in_array($extension, $allowed, true)) {
            throw new RuntimeException('This uploader accepts compatible Builder JSON, single HTML files, and ZIP exports.');
        }

        if ($tmpName === '' || !is_file($tmpName)) {
            throw new RuntimeException('Uploaded import file is not available.');
        }

        BuilderImportInputLimit::assertLocalSize($tmpName, $extension);

        return [$tmpName, $originalName, $extension];
    }

    /**
     * Inspect the PHP upload in place. No storage, queue, HTML rendering or ZIP expansion.
     * A report is informational only. The worker validates the actual uploaded source again.
     *
     * @param array<mixed> $file
     * @return array{heading:string,note:string,paths:list<string>}
     */
    public function inspectUpload(array $file, bool $empty): array
    {
        [$path, $name, $extension] = self::uploadSource($file);
        if (!is_uploaded_file($path)) {
            throw new RuntimeException('Uploaded import file is not available.');
        }
        if ($extension === 'zip') {
            if (!class_exists(\ZipArchive::class)) {
                throw new RuntimeException('ZIP import requires the PHP ZipArchive extension.');
            }
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('Unable to open ZIP import source.');
            }
            try {
                ['entries'=>$entries, 'routes'=>$routes] = HtmlImportArchive::inspect($zip);
            } finally {
                $zip->close();
            }
            if (!$entries) {
                throw new RuntimeException(BuilderImportFailureMessage::NO_PAGES);
            }
            if (!$routes) {
                return ['heading'=>'ZIP contents unverified', 'paths'=>[],
                    'note'=>'Found JSON files. Only file names and sizes were checked. Use a site export. Site.pro backups cannot be imported.'];
            }
            if (!$empty) {
                throw new RuntimeException('Import an HTML ZIP into an empty Builder website. No existing pages were replaced.');
            }
            return self::pageList(array_values($routes), 'These addresses come from the ZIP directory. The worker checks the files during import. Images and scripts are excluded.');
        }

        $parsed = $extension === 'json' ? $this->parseJsonImport($path) : $this->parseHtmlImport($path, $name);
        $paths = [];
        foreach ($parsed['pages'] as $page) {
            $paths[] = mb_strimwidth($page['title'], 0, 100, '…') . ' · ' . mb_strimwidth($page['slug'], 0, 190, '…');
        }
        return self::pageList($paths, 'Pages become editable text. Rebuild images, forms and styling separately. Final checks run during import.');
    }

    /**
     * @param list<string> $paths
     * @return array{heading:string,note:string,paths:list<string>}
     */
    private static function pageList(array $paths, string $note): array
    {
        $count = count($paths);
        return [
            'heading'=>$count === 1 ? '1 page found' : $count . ' pages found',
            'note'=>($count > 5 ? 'Showing the first five. ' : '') . $note,
            'paths'=>array_slice($paths, 0, 5),
        ];
    }

    /**
     * @param array<mixed> $file
     * @psalm-api Entry point for the authenticated Builder upload route.
     */
    public function queueSiteImport(
        int $customerId,
        int $serviceId,
        array $file,
        ?int $actorUserId,
        string $approval = ''
    ): int {
        $context = $this->websiteContext($customerId, $serviceId);
        BuilderService::assertLegacyOutputAllowed($this->app, $serviceId);

        [$tmpName, $originalName, $extension] = self::uploadSource($file);
        $mimeType = (string) ($file['type'] ?? 'application/octet-stream');

        $importDir = rtrim((string) $this->app->config('paths.imports'), '/\\') . '/service-' . $serviceId;

        if (!is_dir($importDir) && !mkdir($importDir, 0775, true) && !is_dir($importDir)) {
            throw new RuntimeException('Failed to create import storage directory.');
        }

        $storedName = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $destination = $importDir . '/' . $storedName;
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Import upload requires its own supported database transaction.');
        }
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('The import queue could not begin.');
        }

        $sourceIdentity = null;
        $commitAttempted = false;
        try {
            if ($driver === 'mysql') {
                self::requireTransactionalUploadStore($pdo);
            }
            $review = BuilderImportTarget::review(
                $this->app, $customerId, $serviceId, (int) $context['website']['id'], $approval
            );
            $moved = is_uploaded_file($tmpName)
                ? move_uploaded_file($tmpName, $destination)
                : rename($tmpName, $destination);
            if (!$moved) {
                throw new RuntimeException('Failed to store import source file.');
            }
            $sourceIdentity = self::stagedUploadIdentity($destination);
            if ($sourceIdentity === null) {
                throw new RuntimeException('The staged import file could not be identified.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO import_jobs
                    (service_id, website_id, source_type, original_filename, storage_path, mime_type, status, stage, parsed_summary_json,
                     created_at, updated_at)
                 VALUES
                    (:service_id, :website_id, :source_type, :original_filename, :storage_path, :mime_type, :status, :stage, :target,
                     NOW(), NOW())'
            );
            $insert->execute([
                'service_id' => $serviceId,
                'website_id' => $context['website']['id'],
                'source_type' => $extension === 'json' ? 'site.pro' : 'file-upload',
                'original_filename' => $originalName,
                'storage_path' => $destination,
                'mime_type' => $mimeType,
                'status' => 'queued',
                'stage' => 'uploaded',
                'target' => $review,
            ]);

            $importJobId = (int) $pdo->lastInsertId();

            $jobId = $this->app->queue()->dispatch('site_import.process', [
                'import_job_id' => $importJobId,
            ], $actorUserId);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'site_import_queued',
                'message' => 'Site import queued from ' . $originalName,
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'site_import.queued',
                'Site import queued',
                'Your site import was uploaded and queued for processing.',
                [
                    'import_job_id' => $importJobId,
                    'worker_job_id' => $jobId,
                    'filename' => $originalName,
                ]
            );

            $this->app->audit()->log($actorUserId, 'site_import.queued', 'import_job', $importJobId, [
                'service_id' => $serviceId,
                'filename' => $originalName,
            ]);

            $commitAttempted = true;
            if (!$pdo->commit()) {
                throw new RuntimeException('The import queue result could not be confirmed.');
            }
        } catch (\Throwable $throwable) {
            // If commit was tried, the receipt may exist even when its acknowledgement
            // failed. Keep the only source copy in that case.
            try {
                $rolledBack = $pdo->inTransaction() && $pdo->rollBack();
            } catch (\Throwable) {
                $rolledBack = false;
            }
            if (!$commitAttempted && $rolledBack && $sourceIdentity !== null
                && self::stagedUploadIdentity($destination) === $sourceIdentity) {
                @unlink($destination);
            }
            throw $throwable;
        }

        return $importJobId;
    }

    /** @return array{dev:int,ino:int}|null */
    private static function stagedUploadIdentity(string $path): ?array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000) {
            return null;
        }
        return ['dev'=>$stat['dev'],'ino'=>$stat['ino']];
    }

    private static function requireTransactionalUploadStore(PDO $pdo): void
    {
        $tables = ['services','websites','import_jobs','jobs','service_events','notifications','audit_logs'];
        foreach ($tables as $table) {
            $probe = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            if ($probe === false) { throw new RuntimeException('The import queue tables are unavailable.'); }
            $probe->closeCursor();
        }
        $statement = $pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('services','websites','import_jobs','jobs','service_events','notifications','audit_logs')");
        if ($statement === false) { throw new RuntimeException('The import queue table engines could not be confirmed.'); }
        $engines = $statement->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($tables as $table) {
            $engine = $engines[$table] ?? null;
            if (!is_string($engine) || strtoupper($engine) !== 'INNODB') {
                throw new RuntimeException('The import queue requires transactional InnoDB tables.');
            }
        }
    }

    /**
     * @param array<mixed> $job
     * @psalm-api Invoked by the site_import.process worker registration.
     */
    public function handle(array $job): void
    {
        $importJobId = (int) (($job['payload']['import_job_id'] ?? 0));

        if ($importJobId < 1) {
            throw new RuntimeException('Import job payload is missing import_job_id.');
        }

        $import = $this->findJob($importJobId);

        if (!$import) {
            throw new RuntimeException('Import job not found.');
        }

        // A queue acknowledgement can be lost after the draft and its receipt committed.
        // Do not let a retry reapply a finished import or revive a cancellation.
        if (self::isFinalImportStatus($import['status'] ?? null)) { return; }

        try {
            $service = $this->app->services()->forAdmin((int) $import['service_id']);
            if (!$service || !BuilderEnrollmentPolicy::allows($service)) {
                throw new RuntimeException('This plan does not include the website builder, or this website has not explicitly enrolled.');
            }
            if (empty($service['website']) || (int) $service['website']['id'] !== (int) $import['website_id']) {
                throw new RuntimeException('Import website does not belong to this service.');
            }
            BuilderService::assertLegacyOutputAllowed($this->app, (int) $import['service_id']);
            $storagePath = $this->storedSourcePath($import);
            $this->markRunning($importJobId, 'parsing');
            $htmlDescriptions = new HtmlImportSeoDescriptions();
            $parsed = $this->parseImport($storagePath, (string) $import['original_filename'], $htmlDescriptions);
            $this->applyImport((int) $import['website_id'], $parsed, $htmlDescriptions, $import);
        } catch (\Throwable $throwable) {
            $publicError = BuilderImportFailureMessage::fromFailure($throwable);
            $failed = $this->app->db()->pdo()->prepare(
                'UPDATE import_jobs
                 SET status = :status,
                     stage = :stage,
                     last_error = :last_error,
                     updated_at = NOW()
                 WHERE id = :id AND status NOT IN (\'completed\', \'partial\', \'cancelled\')'
            );
            $failed->execute([
                'status' => 'failed',
                'stage' => 'failed',
                'last_error' => $publicError,
                'id' => $importJobId,
            ]);

            if ($failed->rowCount() !== 1 && self::isFinalImportStatus($this->findJob($importJobId)['status'] ?? null)) {
                // A different worker already finalized the import while this attempt failed.
                return;
            }

            $this->app->notifications()->notifyService(
                (int) $import['service_id'],
                'site_import.failed',
                'Site import failed',
                'We could not complete the site import.',
                [
                    'import_job_id' => $importJobId,
                    'error' => $publicError,
                ]
            );

            throw $throwable;
        }
    }

    /**
     * @param array<mixed> $import
     * @param array<mixed> $parsed
     * @param array{status:string,imported_pages:int,imported_assets:int,...} $report
     */
    private function recordCompletion(array $import, array $parsed, array $report): void
    {
        $update = $this->app->db()->pdo()->prepare(
            'UPDATE import_jobs
             SET status = :status,
                 stage = :stage,
                 imported_pages = :imported_pages,
                 imported_assets = :imported_assets,
                 parsed_summary_json = :parsed_summary_json,
                 report_json = :report_json,
                 completed_at = NOW(),
                 last_error = NULL,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $update->execute([
            'status' => $report['status'],
            'stage' => 'completed',
            'imported_pages' => $report['imported_pages'],
            'imported_assets' => $report['imported_assets'],
            'parsed_summary_json' => json_encode($parsed['summary'], JSON_THROW_ON_ERROR),
            'report_json' => json_encode($report, JSON_THROW_ON_ERROR),
            'id' => (int) $import['id'],
        ]);

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $import['service_id'],
            'event_type' => 'site_import_completed',
            'message' => 'Site import finished with status ' . $report['status'] . '.',
        ]);

        $this->app->notifications()->notifyService(
            (int) $import['service_id'],
            'site_import.completed',
            'Site import completed',
            'Your site import finished with status ' . $report['status'] . '.',
            [
                'import_job_id' => (int) $import['id'],
                'status' => $report['status'],
                'imported_pages' => $report['imported_pages'],
            ]
        );
        $this->app->audit()->log(null, 'site_import.completed', 'import_job', (int) $import['id'], [
            'service_id' => $import['service_id'],
            'status' => $report['status'],
        ]);
    }

    private static function isFinalImportStatus(mixed $status): bool
    {
        return in_array($status, ['completed', 'partial', 'cancelled'], true);
    }

    /** @return array<mixed>|null */
    private function lockUnfinishedImport(PDO $pdo, int $importId, int $websiteId): ?array
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if (!$mysql) {
            $write = $pdo->prepare('UPDATE import_jobs SET id = id WHERE id = ?');
            $write->execute([$importId]);
        }
        $select = $pdo->prepare('SELECT status, service_id, parsed_summary_json FROM import_jobs WHERE id = ? AND website_id = ?'
            . ($mysql ? ' FOR UPDATE' : ''));
        $select->execute([$importId, $websiteId]);
        $target = $select->fetch(PDO::FETCH_ASSOC);
        $select->closeCursor();
        if (!is_array($target) || !is_string($target['status'])) {
            throw new RuntimeException('The saved import target could not be confirmed.');
        }

        return self::isFinalImportStatus($target['status']) ? null : $target;
    }

    /**
     * @return array<mixed>
     */
    public function recentForWebsite(int $websiteId, int $limit = 10): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT *
             FROM import_jobs
             WHERE website_id = :website_id
             ORDER BY id DESC
             LIMIT :limit'
        );
        $statement->bindValue('website_id', $websiteId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();
        $jobs = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($jobs as &$job) {
            if (($job['last_error'] ?? null) !== null) {
                $job['last_error'] = BuilderImportFailureMessage::fromRecorded($job['last_error']);
            }
            $job['report'] = $job['report_json']
                ? json_decode((string) $job['report_json'], true) ?: []
                : [];
        }
        unset($job);

        return $jobs;
    }

    /**
     * @return array{service:array<mixed>,website:array<mixed>}
     */
    private function websiteContext(int $customerId, int $serviceId): array
    {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if ($service === null || !is_array($service['website'] ?? null) || $service['website'] === []) {
            throw new RuntimeException('This service does not have a website available for import.');
        }

        if (!BuilderEnrollmentPolicy::allows($service)) {
            throw new RuntimeException('This plan does not include the website builder, or this website has not explicitly enrolled.');
        }

        return [
            'service' => $service,
            'website' => $service['website'],
        ];
    }

    /**
     * @return array<mixed>
     */
    private function findJob(int $importJobId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT *
             FROM import_jobs
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $importJobId]);
        $job = $statement->fetch(PDO::FETCH_ASSOC);

        return $job ?: null;
    }

    private function markRunning(int $importJobId, string $stage): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE import_jobs
             SET status = :status, stage = :stage, started_at = NOW(), updated_at = NOW()
             WHERE id = :id AND status NOT IN (\'completed\', \'partial\', \'cancelled\')'
        );
        $statement->execute([
            'status' => 'processing',
            'stage' => $stage,
            'id' => $importJobId,
        ]);
    }

    /**
     * Resolve only the generated filename in this service's operator-configured private root.
     * @param array<mixed> $import
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private function storedSourcePath(array $import): string
    {
        /** @var mixed $saved */
        $saved = $import['storage_path'] ?? null;
        $serviceId = CustomerSupportGrants::id($import['service_id'] ?? null);
        $base = rtrim((string) $this->app->config('paths.imports'), '/');
        $root = $base !== '' && str_starts_with($base, '/') ? realpath($base) : false;
        if (!is_string($saved) || $serviceId === null || $root === false || $root === '/' || !is_dir($root)) {
            throw new RuntimeException('Stored import source file is missing.');
        }
        $leaf = basename($saved);
        if (preg_match('/\A[0-9]{14}-[a-f0-9]{8}\.(?:html|htm|json|zip)\z/D', $leaf) !== 1
            || pathinfo($leaf, PATHINFO_EXTENSION) !== strtolower(pathinfo((string) $import['original_filename'], PATHINFO_EXTENSION))) {
            throw new RuntimeException('Stored import source file is missing.');
        }
        $suffix = '/service-' . $serviceId . '/' . $leaf;
        $expected = $root . $suffix;
        if (($saved !== $expected && $saved !== $base . $suffix)
            || is_link(dirname($expected)) || is_link($expected) || !is_file($expected) || realpath($expected) !== $expected) {
            throw new RuntimeException('Stored import source file is missing.');
        }

        return $expected;
    }

    /**
     * @return array{pages:list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}>,summary:array{detected_format:string,page_count:int},unsupported:list<string>,requires_empty_draft?:bool}
     */
    private function parseImport(string $storagePath, string $originalFilename, HtmlImportSeoDescriptions $htmlDescriptions): array
    {
        $extension = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));

        BuilderImportInputLimit::assertLocalSize($storagePath, $extension);

        return match ($extension) {
            'json' => $this->parseJsonImport($storagePath),
            'html', 'htm' => $this->parseHtmlImport($storagePath, $originalFilename),
            'zip' => $this->parseZipImport($storagePath, $htmlDescriptions),
            default => throw new RuntimeException('Unsupported import source format.'),
        };
    }

    /**
     * @return array{pages:list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}>,summary:array{detected_format:string,page_count:int},unsupported:list<string>,requires_empty_draft?:bool}
     */
    private function parseJsonImport(string $storagePath): array
    {
        $raw = BuilderImportInputLimit::readText($storagePath, 'json');

        try {
            /** @var mixed $data */
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuntimeException('Import JSON is invalid.');
        }

        $pages = $this->extractPagesFromData($data);

        if (!$pages) {
            throw new RuntimeException('No importable pages were found in the JSON export.');
        }

        return [
            'pages' => $pages,
            'summary' => [
                'detected_format' => 'json',
                'page_count' => count($pages),
            ],
            'unsupported' => [],
        ];
    }

    /**
     * @return array{pages:list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}>,summary:array{detected_format:string,page_count:int},unsupported:list<string>,requires_empty_draft?:bool}
     */
    private function parseHtmlImport(string $storagePath, string $originalFilename): array
    {
        $raw = BuilderImportInputLimit::readText($storagePath, 'html');

        $title = $this->matchPattern('/<title>(.*?)<\/title>/is', $raw) ?: pathinfo($originalFilename, PATHINFO_FILENAME);
        $bodyHtml = $this->matchPattern('/<body[^>]*>(.*)<\/body>/is', $raw) ?: $raw;
        $text = trim(strip_tags(html_entity_decode($bodyHtml, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return [
            'pages' => [[
                'title' => $this->cleanText($title) ?: 'Imported page',
                'slug' => '/',
                'text' => $text,
            ]],
            'summary' => [
                'detected_format' => 'html',
                'page_count' => 1,
            ],
            'unsupported' => ['Exact visual reconstruction was not available from raw HTML input.'],
        ];
    }

    /**
     * @return array{pages:list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}>,summary:array{detected_format:string,page_count:int},unsupported:list<string>,requires_empty_draft?:bool}
     */
    private function parseZipImport(string $storagePath, HtmlImportSeoDescriptions $htmlDescriptions): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('ZIP import requires the PHP ZipArchive extension.');
        }

        $zip = new \ZipArchive();

        if ($zip->open($storagePath) !== true) {
            throw new RuntimeException('Unable to open ZIP import source.');
        }

        $pages = [];
        $unsupported = [];
        $remainingLinkSamples = 12;

        try {
            ['entries' => $entries, 'routes' => $routes] = HtmlImportArchive::inspect($zip);
            $fileNames = array_column($entries, 'name', 'index');
            $linkRoutes = new HtmlImportLinkRoutes($fileNames, $routes);
            if ($routes !== []) {
                $unsupported[] = 'HTML pages became editable text-first sections. The first labeled link to another imported page can become the page button. Review other navigation, links and anchors manually. Images, styles, scripts, forms, blog and store functionality were not imported. Original file URLs (such as /about.html) are not redirects.';
            }

            foreach ($entries as $entry) {
                if ($entry['extension'] === 'json' && $routes !== []) {
                    // HTML exports may ship configuration or application data. It is not a Builder page.
                    continue;
                }

                $content = $zip->getFromIndex($entry['index'], $entry['size'] + 1);
                if (!is_string($content) || strlen($content) !== $entry['size'] || $content === '') {
                    throw new RuntimeException('A ZIP page file was empty or could not be read completely.');
                }

                if ($entry['extension'] === 'json') {
                    try {
                        $pages = array_merge($pages, $this->extractPagesFromData(json_decode($content, true, 64, JSON_THROW_ON_ERROR)));
                        if (count($pages) > 100) {
                            throw new RuntimeException('A ZIP can import up to 100 Builder pages.');
                        }
                    } catch (\JsonException) {
                        $unsupported[] = 'Skipped an invalid JSON file inside the ZIP.';
                    }
                    continue;
                }

                $slug = $routes[$entry['index']];
                if (!$htmlDescriptions->take($slug, $content)) {
                    $unsupported[] = 'The original SEO description on ' . $slug . ' could not be verified. Add one in the draft if needed.';
                }
                $title = $this->matchPattern('/<title>(.*?)<\/title>/is', $content);
                if ($title === null || $title === '') {
                    $title = pathinfo($entry['name'], PATHINFO_FILENAME);
                }
                // Inspect the full document so a base href in its head cannot be missed.
                ['text' => $text, 'button' => $button, 'review' => $links] =
                    HtmlImportArchive::editablePage($content, $linkRoutes, $entry['name'], $slug, $remainingLinkSamples);
                $pages[] = [
                    'title' => $this->cleanText($title) ?: 'Imported page',
                    'slug' => $slug,
                    'text' => $text,
                    'button' => $button,
                ];
                if ($links !== []) {
                    $unsupported[] = 'Original local links to review on ' . $slug . ': ' . implode(', ', $links);
                    $remainingLinkSamples -= count($links);
                }
            }
        } finally {
            $zip->close();
        }

        if (!$pages) {
            throw new RuntimeException(BuilderImportFailureMessage::NO_PAGES);
        }

        $pages = $routes === [] ? $this->deduplicatePages($pages) : $pages;

        return [
            'pages' => $pages,
            'summary' => [
                'detected_format' => 'zip',
                'page_count' => count($pages),
            ],
            'requires_empty_draft' => $routes !== [],
            'unsupported' => $unsupported,
        ];
    }

    /**
     * @return list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}>
     */
    private function extractPagesFromData(mixed $data, ?int &$remaining = null): array
    {
        if (is_array($data)) {
            self::rejectReferenceCopy($data);
        }
        $remaining ??= 100;
        $pages = [];

        if (is_array($data) && isset($data['pages']) && is_array($data['pages'])) {
            foreach ($data['pages'] as $page) {
                $mapped = $this->mapPageNode($page);

                if ($mapped) {
                    if ($remaining < 1) {
                        throw new RuntimeException(BuilderImportInputLimit::TOO_MANY_PAGES);
                    }
                    --$remaining;
                    $pages[] = $mapped;
                }
            }
        }

        if ($pages) {
            return $this->deduplicatePages($pages);
        }

        if (is_array($data)) {
            foreach ($data as $value) {
                if (!is_array($value)) {
                    continue;
                }

                $mapped = $this->mapPageNode($value);

                if ($mapped) {
                    if ($remaining < 1) {
                        throw new RuntimeException(BuilderImportInputLimit::TOO_MANY_PAGES);
                    }
                    --$remaining;
                    $pages[] = $mapped;
                    continue;
                }

                $pages = array_merge($pages, $this->extractPagesFromData($value, $remaining));
            }
        }

        return $this->deduplicatePages($pages);
    }

    /** @param array<mixed> $data */
    private static function rejectReferenceCopy(array $data): void
    {
        if (($data['format'] ?? null) === BuilderContentExport::FORMAT) {
            throw new RuntimeException(BuilderImportFailureMessage::CONTENT_COPY);
        }
        if (($data['format'] ?? null) === BuilderProjectManifest::FORMAT) {
            throw new RuntimeException(BuilderImportFailureMessage::PROJECT);
        }
    }

    private static function textField(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new RuntimeException(BuilderImportFailureMessage::NESTED);
        }
        return (string) $value;
    }

    /**
     * @return array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}|null
     */
    private function mapPageNode(mixed $node): ?array
    {
        if (!is_array($node)) {
            return null;
        }

        self::rejectReferenceCopy($node);
        $title = $this->cleanText(self::textField($node['title'] ?? $node['name'] ?? $node['pageTitle'] ?? ''));
        $text = $this->cleanText(self::textField($node['text'] ?? $node['body'] ?? $node['content'] ?? $node['html'] ?? ''));
        $slug = trim(self::textField($node['slug'] ?? $node['url'] ?? $node['path'] ?? ''), " \t\n\r\0\x0B/");

        if ($title === '' && $text === '') {
            return null;
        }

        return [
            'title' => $title !== '' ? $title : 'Imported page',
            'slug' => $slug === '' ? '/' : '/' . $slug,
            'text' => $text,
        ];
    }

    /**
     * @param list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}> $pages
     * @return list<array{title:string,slug:string,text:string,button?:array{label:string,url:string}|null}>
     */
    private function deduplicatePages(array $pages): array
    {
        $deduped = [];
        $seen = [];

        foreach ($pages as $page) {
            $slug = trim($page['slug']);
            $slug = $slug === '' ? '/' : $slug;

            if (isset($seen[$slug])) {
                continue;
            }

            $page['slug'] = $slug === '/' ? '/' : '/' . trim($slug, '/');
            $deduped[] = $page;
            $seen[$page['slug']] = true;
        }

        if ($deduped && !array_filter($deduped, static fn (array $page): bool => $page['slug'] === '/')) {
            $deduped[0]['slug'] = '/';
        }

        return $deduped;
    }

    /**
     * @param array{pages?:list<array{title?:string,slug?:string,text?:string,button?:array{label:string,url:string}|null}>,summary?:array{detected_format:string,page_count:int},unsupported?:list<string>,requires_empty_draft?:bool} $parsed
     * @param array<mixed>|null $import
     * @return array<mixed>
     */
    private function applyImport(int $websiteId, array $parsed, ?HtmlImportSeoDescriptions $htmlDescriptions = null, ?array $import = null): array
    {
        $pages = $parsed['pages'] ?? [];
        $unsupported = $parsed['unsupported'] ?? [];
        $requiresEmptyDraft = $parsed['requires_empty_draft'] ?? false;

        if (!$pages) {
            throw new RuntimeException('Import parser did not produce any pages.');
        }
        $report = [
            'status' => $unsupported ? 'partial' : 'completed',
            'imported_pages' => count($pages),
            'imported_assets' => 0,
            'draft_revisions' => [],
            'imported_successfully' => array_map(
                static fn (array $page): string => $page['title'] ?? 'Imported page',
                $pages
            ),
            'partially_imported' => $unsupported ? ['Visual layout was simplified into text-first builder sections.'] : [],
            'unsupported_or_missing' => $unsupported,
            'next_steps' => [
                'Open the builder and review each imported page.',
                'Re-apply images and advanced layouts that could not be reconstructed automatically.',
                'Publish the imported draft when cleanup is complete.',
            ],
        ];
        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $target = $import !== null ? $this->lockUnfinishedImport($pdo, (int) $import['id'], $websiteId) : null;
            if ($import !== null && $target === null) {
                $pdo->commit();

                return $report;
            }
            if ($requiresEmptyDraft) {
                // Serialize against another import or a draft editor creating the first page.
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $lock = $pdo->prepare('UPDATE websites SET id = id WHERE id = ?');
                    $lock->execute([$websiteId]);
                }
                $suffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $website = $pdo->prepare('SELECT publish_status FROM websites WHERE id = ?' . $suffix);
                $website->execute([$websiteId]);

                if ($website->fetchColumn() !== 'draft') {
                    throw new RuntimeException('Import an HTML ZIP into an unpublished Builder website.');
                }
                $page = $pdo->prepare('SELECT id FROM website_pages WHERE website_id = ? LIMIT 1');
                $page->execute([$websiteId]);
                if ($page->fetchColumn() !== false) {
                    throw new RuntimeException('Import an HTML ZIP into an empty Builder website. No existing pages were replaced.');
                }
            }
            if ($target !== null && $import !== null) {
                if ((int) $target['service_id'] !== (int) $import['service_id']) {
                    throw new RuntimeException(BuilderImportTarget::CHANGED);
                }
                BuilderImportTarget::verify($this->app, (int) $target['service_id'], $websiteId, $target['parsed_summary_json']);
            }
            $this->app->managedContentPaths()->assertWebsiteReplacement($websiteId, $pages);
            if (!$requiresEmptyDraft) {
                $deletePages = $pdo->prepare('DELETE FROM website_pages WHERE website_id = :website_id');
                $deletePages->execute(['website_id' => $websiteId]);
            }

            $insertPage = $pdo->prepare(
                'INSERT INTO website_pages
                    (website_id, title, slug, seo_title, seo_description, is_homepage, is_published, created_at, updated_at)
                 VALUES
                    (:website_id, :title, :slug, :seo_title, :seo_description, :is_homepage, 0, NOW(), NOW())'
            );
            $insertRevision = $pdo->prepare(
                'INSERT INTO website_page_revisions (page_id, revision_number, content_json, created_at)
                 VALUES (:page_id, :revision_number, :content_json, NOW())'
            );
            $updatePage = $pdo->prepare(
                'UPDATE website_pages
                 SET current_revision_id = :current_revision_id, updated_at = NOW()
                 WHERE id = :id'
            );

            foreach ($pages as $page) {
                $title = $this->cleanText($page['title'] ?? 'Imported page') ?: 'Imported page';
                $slug = trim($page['slug'] ?? '/');
                $slug = $slug === '' ? '/' : '/' . trim($slug, '/');

                $insertPage->execute([
                    'website_id' => $websiteId,
                    'title' => $title,
                    'slug' => $slug === '//' ? '/' : $slug,
                    'seo_title' => $title,
                    'seo_description' => $requiresEmptyDraft ? $htmlDescriptions?->forRoute($slug === '//' ? '/' : $slug) : 'Imported from a previous site export.',
                    'is_homepage' => $slug === '/' ? 1 : 0,
                ]);

                $pageId = (int) $pdo->lastInsertId();
                $schema = $this->buildImportedSchema($title, $page['text'] ?? '', $requiresEmptyDraft, $page['button'] ?? null);

                $insertRevision->execute([
                    'page_id' => $pageId,
                    'revision_number' => 1,
                    'content_json' => json_encode($schema, JSON_THROW_ON_ERROR),
                ]);

                $revisionId = (int) $pdo->lastInsertId();
                $report['draft_revisions'][$pageId] = $revisionId;
                $updatePage->execute([
                    'current_revision_id' => $revisionId,
                    'id' => $pageId,
                ]);
            }

            if ($import !== null) {
                $this->recordCompletion($import, $parsed, $report);
            }
            $pdo->commit();
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $throwable;
        }

        return $report;
    }


    /**
     * @param array{label:string,url:string}|null $button
     * @return array<mixed>
     */
    private function buildImportedSchema(string $title, string $text, bool $htmlArchive, ?array $button): array
    {
        $paragraphs = preg_split('/\r\n|\r|\n{2,}/', $text) ?: [];
        // ZIP copy already consists of decoded DOM text. Stripping or decoding it again
        // would remove literal angle brackets or alter text that intentionally names an entity.
        $paragraphs = array_values(array_filter(array_map(
            fn (string $paragraph): string => $htmlArchive ? trim($paragraph) : $this->cleanText($paragraph),
            $paragraphs
        ), static fn (string $paragraph): bool => $paragraph !== ''));

        $summary = $paragraphs[0] ?? 'Imported content from a previous site export.';
        $body = implode(PHP_EOL . PHP_EOL, array_slice($paragraphs, 1));
        if ($htmlArchive && strlen($summary) > 220) {
            // Keep long opening copy, but do not turn it into an invalid hero subheading.
            $summary = 'Imported content from a previous site export.';
            $body = implode(PHP_EOL . PHP_EOL, $paragraphs);
        }

        return [
            'version' => 1,
            'theme' => ['accent' => '#0d6efd'],
            'sections' => [
                [
                    'type' => 'hero',
                    'heading' => $title,
                    'subheading' => $summary,
                    'body' => 'Imported from a previous site export. Review and refine this page before publishing.',
                    'image_url' => '',
                    'button' => $htmlArchive ? ($button ?? ['label' => '', 'url' => '']) : [
                        'label' => 'Contact us',
                        'url' => '#contact',
                    ],
                ],
                [
                    'type' => 'content',
                    'heading' => 'Imported content',
                    'body' => $body !== '' ? $body : $summary,
                ],
                [
                    'type' => 'features',
                    'heading' => 'Imported notes',
                    'items' => ['Imported into the builder', 'Layout simplified for review', 'Publish after cleanup'],
                ],
                [
                    'type' => 'gallery',
                    'heading' => 'Imported media',
                    'items' => [],
                ],
                [
                    'type' => 'form',
                    'enabled' => false,
                    'heading' => 'Request a quote',
                    'intro' => 'Enable the form block after you finish reviewing the imported page.',
                    'submit_label' => 'Send message',
                    'success_message' => 'Thanks. Your submission was received.',
                ],
            ],
        ];
    }

    private function cleanText(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = strip_tags($value);
        $value = preg_replace('/\s+/', ' ', trim($value)) ?? '';

        return $value;
    }

    private function matchPattern(string $pattern, string $subject): ?string
    {
        if (preg_match($pattern, $subject, $matches) === 1) {
            return (string) ($matches[1] ?? '');
        }

        return null;
    }
}
