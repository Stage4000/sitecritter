<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** One existing image collection, shared by page design and article editing. */
final class WebsiteMedia
{
    public const MAX_BYTES = 2097152;
    private const PAGE_SIZE = 24;
    private const MIME_EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function __construct(private readonly Application $app) {}

    /**
     * @return array{website:array{id:int,name:mixed},photoPagesAvailable:bool,assets:list<array{id:int,alt_text:string,available:bool,...<string,mixed>}>,
     *     nextBefore:?int,...<string,mixed>}
     */
    public function workspace(
        int $customer,
        int $service,
        int $actor,
        string $search = '',
        ?int $before = null,
        string $defaultDescription = '',
        ?int $after = null,
        ?int $imageId = null,
        bool $includeStorage = false,
    ): array {
        $pdo = $this->app->db()->pdo();
        $readStorage = $includeStorage && PlatformSuperAdmin::isDirectSession();
        $storage = null;
        if ($readStorage && ($pdo->inTransaction() || !$pdo->beginTransaction())) {
            throw new RuntimeException('Media needs its own storage snapshot.');
        }
        try {
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, '');
            $site = $this->owned($customer, $service);
            if ($readStorage) {
                try {
                    $storage = WebsiteImageStorageAllowance::snapshot($pdo, (int) $site['id'], $site['storage_gb']);
                } catch (RuntimeException) {
                    // Missing quota evidence must never imply free space or block access to saved images.
                }
            }
        } finally {
            if ($readStorage && $pdo->inTransaction()) { $pdo->rollBack(); }
        }
        if (strlen($search) > 120 || preg_match('//u', $search) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $search)) {
            throw new DomainException('Use a shorter image name or description to search.');
        }
        $search = trim($search);
        if (($before !== null && $before < 1) || ($after !== null && ($after < 1 || $before !== null))) {
            throw new DomainException('Choose one valid image page.');
        }
        if ($imageId !== null && ($imageId < 1 || $before !== null || $after !== null || $search !== '' || $defaultDescription !== '')) {
            throw new DomainException('Choose an image from this website.');
        }
        $parameters = ['website' => (int) $site['id']];
        $where = match ($defaultDescription) {
            '' => '',
            'blank' => " AND LENGTH(COALESCE(alt_text, '')) = 0",
            'written' => " AND LENGTH(COALESCE(alt_text, '')) > 0",
            default => throw new DomainException('Choose a valid default description filter.'),
        };
        if ($search !== '') {
            $match = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $where .= " AND (original_name LIKE :name ESCAPE '!' OR alt_text LIKE :description ESCAPE '!')";
            $parameters += ['name' => $match, 'description' => $match];
        }
        if ($imageId !== null) { $where .= ' AND id = :image'; $parameters['image'] = $imageId; }
        if ($before !== null) { $where .= ' AND id < :before'; $parameters['before'] = $before; }
        if ($after !== null) { $where .= ' AND id > :after'; $parameters['after'] = $after; }
        // For Newer, take the nearest matches above the page before restoring display order.
        $order = $after === null ? 'DESC' : 'ASC';
        $query = $pdo->prepare('SELECT id, original_name, public_path, alt_text, size_bytes, created_at FROM website_assets'
            . ' WHERE website_id = :website' . $where . ' ORDER BY id ' . $order . ' LIMIT ' . (self::PAGE_SIZE + 1));
        $query->execute($parameters);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($imageId !== null && $rows === []) {
            throw new DomainException('Image unavailable.');
        }
        $more = count($rows) > self::PAGE_SIZE;
        $rows = array_slice($rows, 0, self::PAGE_SIZE);
        if ($after !== null) { $rows = array_reverse($rows); }
        $assets = [];
        foreach ($rows as $row) {
            $path = (string) $row['public_path'];
            $disk = $this->diskPath($path, $service);
            $preview = $disk === null ? false : @getimagesize($disk);
            $available = is_array($preview) && isset(self::MIME_EXTENSIONS[$preview['mime']]) && $preview[0] > 0 && $preview[1] > 0;
            $assets[] = [
                'id' => (int) $row['id'], 'original_name' => (string) $row['original_name'],
                'alt_text' => (string) ($row['alt_text'] ?? ''), 'size_bytes' => (int) $row['size_bytes'],
                'created_at' => (string) $row['created_at'],
                'public_path' => self::validPath($path, $service) ? $path : null,
                'available' => $available,
                'width' => $available ? $preview[0] : null,
                'height' => $available ? $preview[1] : null,
                'format' => $available ? strtoupper(self::MIME_EXTENSIONS[$preview['mime']]) : null,
            ];
        }
        return ['service' => ['id' => $service, 'name' => $site['service_name'], 'service_type' => 'website_hosting'],
            'website' => ['id' => (int) $site['id'], 'name' => $site['name']], 'canEdit' => true,
            'showImageStorage' => $readStorage, 'imageStorage' => $storage,
            'assets' => $assets, 'search' => $search, 'photoPagesAvailable' => BuilderPhotoPage::activeService($site),
            'defaultDescription' => $defaultDescription, 'imageId' => $imageId,
            'nextBefore' => $rows !== [] && ($after !== null || $more) ? (int) $rows[count($rows) - 1]['id'] : null,
            'previousAfter' => $rows !== [] && ($after !== null ? $more : $before !== null) ? (int) $rows[0]['id'] : null,
            'workspaceSection' => 'media', 'message' => null];
    }

    /**
     * Resolve one current native upload for a future first-party project source.
     * A managed upload proves storage scope, not copyright or redistribution rights.
     *
     * @psalm-api Internal native project source boundary, not a download route.
     * @return array{status:'available',bytes:string,mime:string}|array{status:'unsupported'|'unavailable'}
     */
    public function originalProjectImage(int $customer, int $service, int $actor, string $publicPath): array
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->inTransaction()
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$pdo->beginTransaction()) {
            throw new RuntimeException('Project image inspection needs its own transactional read.');
        }
        try {
            $this->verifyTables($pdo, $driver);
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $driver === 'mysql' ? ' FOR UPDATE' : '');
            $site = $this->owned($customer, $service, true);
            $website = filter_var($site['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($website === false) { throw new RuntimeException('Project image website could not be verified.'); }
            $result = $this->projectImageAt($pdo, $website, $service, $publicPath, $driver === 'mysql');
            if ($result['status'] === 'available') { unset($result['alt']); }
            if (!$pdo->commit()) { throw new RuntimeException('Project image inspection could not be confirmed.'); }
            return $result;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $exception;
        }
    }

    /**
     * Capture a managed image and its alt fallback inside the project's owner
     * snapshot transaction. Recheck the exact same scoped owner's authority
     * and site; a caller-supplied PDO or website ID grants no access.
     *
     * @return array{status:'available',bytes:string,mime:string,alt:string}|array{status:'unsupported'|'unavailable'}
     */
    public function captureProjectImage(int $customer, int $service, int $actor, int $website, string $publicPath): array
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || !$pdo->inTransaction()
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('A Builder project image requires its owner snapshot transaction.');
        }
        $this->verifyTables($pdo, $driver);
        PaidAccessActor::requireCurrent($pdo, $actor, $customer, $driver === 'mysql' ? ' FOR UPDATE' : '');
        $site = $this->owned($customer, $service, true);
        if (filter_var($site['id'] ?? null, FILTER_VALIDATE_INT) !== $website || $website < 1) {
            throw new DomainException('The Builder project website changed. Capture its saved draft again.');
        }
        return $this->projectImageAt($pdo, $website, $service, $publicPath, $driver === 'mysql');
    }

    /** @return array{status:'available',bytes:string,mime:string,alt:string}|array{status:'unsupported'|'unavailable'} */
    private function projectImageAt(PDO $pdo, int $website, int $service, string $publicPath, bool $mysql): array
    {
        if (preg_match('~\A/uploads/service-' . $service . '/([a-f0-9]{40}\.(?:png|jpg|gif|webp))\z~D', $publicPath, $matches) !== 1) {
            return ['status'=>'unsupported'];
        }
        $query = $pdo->prepare('SELECT public_path, stored_name, size_bytes, mime_type, alt_text FROM website_assets'
            . ' WHERE website_id = :website AND public_path = :path ORDER BY id LIMIT 2'
            . ($mysql ? ' LOCK IN SHARE MODE' : ''));
        $query->execute(['website'=>$website,'path'=>$publicPath]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $row = count($rows) === 1 ? $rows[0] : null;
        $unavailable = ['status'=>'unavailable'];
        if (!is_array($row) || ($row['public_path'] ?? null) !== $publicPath || ($row['stored_name'] ?? null) !== $matches[1]) {
            return $unavailable;
        }
        $size = filter_var($row['size_bytes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1,'max_range'=>self::MAX_BYTES]]);
        $disk = $this->diskPath($publicPath, $service);
        if ($size === false || $disk === null) { return $unavailable; }
        $bytes = @file_get_contents($disk, false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($bytes) || strlen($bytes) !== $size) { return $unavailable; }
        try { $mime = self::imageMime($bytes); }
        catch (DomainException) { return $unavailable; }
        if (($row['mime_type'] ?? null) !== $mime || !str_ends_with($matches[1], '.' . self::MIME_EXTENSIONS[$mime])) {
            return $unavailable;
        }
        return ['status'=>'available','bytes'=>$bytes,'mime'=>$mime,'alt'=>is_string($row['alt_text'] ?? null) ? $row['alt_text'] : ''];
    }

    /** @return array{bytes:string,mime:string,extension:'jpg'|'png'|'gif'|'webp',downloadName:string} */
    public function image(int $customer, int $service, int $actor, int $asset): array
    {
        $pdo = $this->app->db()->pdo();
        PaidAccessActor::requireCurrent($pdo, $actor, $customer, '');
        $site = $this->owned($customer, $service);
        $query = $pdo->prepare('SELECT public_path, original_name FROM website_assets WHERE id = :id AND website_id = :website');
        $query->execute(['id' => $asset, 'website' => (int) $site['id']]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        $path = is_array($row) ? ($row['public_path'] ?? null) : null;
        $disk = is_string($path) ? $this->diskPath($path, $service) : null;
        if ($disk === null) { throw new DomainException('Image preview unavailable.'); }
        $bytes = @file_get_contents($disk, false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($bytes)) { throw new DomainException('Image preview unavailable.'); }
        $mime = self::imageMime($bytes);
        $name = is_array($row) ? ($row['original_name'] ?? null) : null;
        $stem = is_string($name) ? pathinfo($name, PATHINFO_FILENAME) : '';
        $safe = preg_replace('/[^\p{L}\p{M}\p{N} _-]+/u', '-', $stem);
        $label = is_string($safe) ? trim(mb_strcut($safe, 0, 100, 'UTF-8'), ' -_') : '';
        // Always append an extension determined by the decoded MIME, not the upload label.
        $extension = self::MIME_EXTENSIONS[$mime];
        $downloadName = ($label !== '' ? 'Site image - ' . $label : 'Site image') . '.' . $extension;
        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => $extension, 'downloadName' => $downloadName];
    }

    /** A current same-website reference, with truthful missing-file state.
     * @return array{id:int,original_name:string,public_path:string,alt_text:string,available:bool}
     */
    public function reference(int $customer, int $service, int $actor, int $asset, bool $lock = false): array
    {
        $pdo = $this->app->db()->pdo();
        $locking = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($lock && !$pdo->inTransaction()) { throw new RuntimeException('Image references need an owned transaction.'); }
        PaidAccessActor::requireCurrent($pdo, $actor, $customer, $locking ? ' FOR UPDATE' : '');
        $site = $this->owned($customer, $service, $lock);
        $query = $pdo->prepare('SELECT id,original_name,public_path,alt_text FROM website_assets WHERE id=:id AND website_id=:website'
            . ($locking ? ' FOR UPDATE' : ''));
        $query->execute(['id' => $asset, 'website' => (int) $site['id']]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !self::validPath((string) $row['public_path'], $service)) {
            throw new DomainException('Choose a photo from this website’s Media library.');
        }
        $disk = $this->diskPath((string) $row['public_path'], $service);
        $available = false;
        if ($disk !== null) {
            $bytes = @file_get_contents($disk, false, null, 0, self::MAX_BYTES + 1);
            if (is_string($bytes)) {
                try { self::imageMime($bytes); $available = true; } catch (DomainException) { /* Keep a missing reference visible. */ }
            }
        }
        return ['id' => (int) $row['id'], 'original_name' => (string) $row['original_name'],
            'public_path' => (string) $row['public_path'], 'alt_text' => (string) ($row['alt_text'] ?? ''), 'available' => $available];
    }

    /** @param array<mixed> $file
     * @return array{id:int,original_name:string,public_path:string,alt_text:string,reused:bool}
     */
    public function upload(int $customer, int $service, int $actor, array $file, string $description): array
    {
        if (strlen($description) > 255 || preg_match('//u', $description) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $description)) {
            throw new DomainException('Use a shorter image description.');
        }
        $description = trim($description);
        $temporary = $file['tmp_name'] ?? null;
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($temporary)
            || !is_uploaded_file($temporary) || !is_string($file['name'] ?? null)) {
            throw new DomainException('Choose a JPG, PNG, GIF or WebP image up to 2 MB and try again.');
        }
        $bytes = @file_get_contents($temporary, false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($bytes)) { throw new DomainException('The uploaded image could not be read. Choose it again.'); }
        $mime = self::imageMime($bytes);
        $name = basename(str_replace('\\', '/', $file['name']));
        if (preg_match('//u', $name) !== 1) { $name = 'Uploaded image.' . self::MIME_EXTENSIONS[$mime]; }
        $name = mb_strcut((string) preg_replace('/[\x00-\x1F\x7F]/', '_', $name), 0, 255, 'UTF-8');
        if ($name === '' || $name === '.' || $name === '..') { $name = 'Uploaded image.' . self::MIME_EXTENSIONS[$mime]; }

        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) { throw new RuntimeException('Image upload cannot join another operation.'); }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Image upload needs transactional storage.');
        }
        $destination = null;
        $commitAttempted = false;
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Image storage could not begin.'); }
            $this->verifyTables($pdo, $driver);
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $driver === 'mysql' ? ' FOR UPDATE' : '');
            $site = $this->owned($customer, $service, true);
            $existing = $this->reusableUpload($pdo, (int) $site['id'], $service, $name, $mime, $description, $bytes, $driver);
            if ($existing !== null) {
                // The no-write path has no file or database mutation to recover.
                if (!$pdo->commit()) { throw new RuntimeException('Image storage could not be confirmed.'); }
                return $existing;
            }
            WebsiteImageStorageAllowance::assertRoom($pdo, (int) $site['id'], $site['storage_gb'], strlen($bytes));
            $directory = $this->uploadDirectory($service);
            $stored = bin2hex(random_bytes(20)) . '.' . self::MIME_EXTENSIONS[$mime];
            $destination = $directory . '/' . $stored;
            $handle = @fopen($destination, 'xb');
            if ($handle === false) { $destination = null; throw new RuntimeException('Image storage is unavailable.'); }
            try {
                if (!@chmod($destination, 0600)) { throw new RuntimeException('Image storage is unavailable.'); }
                $written = 0;
                while ($written < strlen($bytes)) {
                    $length = @fwrite($handle, substr($bytes, $written));
                    if ($length === false || $length === 0) { throw new RuntimeException('The image could not be stored.'); }
                    $written += $length;
                }
                if (!@fflush($handle) || !@fsync($handle)) { throw new RuntimeException('The image could not be stored.'); }
            } finally { fclose($handle); }
            $path = '/uploads/service-' . $service . '/' . $stored;
            $insert = $pdo->prepare('INSERT INTO website_assets'
                . ' (website_id, original_name, stored_name, mime_type, size_bytes, public_path, alt_text, created_at, updated_at)'
                . ' VALUES (:website, :name, :stored, :mime, :size, :path, :description, NOW(), NOW())');
            $insert->execute(['website' => (int) $site['id'], 'name' => $name, 'stored' => $stored, 'mime' => $mime,
                'size' => strlen($bytes), 'path' => $path, 'description' => $description !== '' ? $description : null]);
            $id = (int) $pdo->lastInsertId();
            $event = $pdo->prepare('INSERT INTO service_events (service_id, event_type, message, created_at)'
                . " VALUES (:service, 'asset_uploaded', 'Image added to the media library.', NOW())");
            $event->execute(['service' => $service]);
            $this->app->audit()->log($actor, 'builder.asset_uploaded', 'website_asset', $id,
                ['service_id' => $service, 'website_id' => (int) $site['id']]);
            if (!@chmod($destination, 0644)) { throw new RuntimeException('The image could not be made available.'); }
            $commitAttempted = true;
            if (!$pdo->commit()) { throw new RuntimeException('Image storage could not be confirmed.'); }
            return ['id' => $id, 'original_name' => $name, 'public_path' => $path, 'alt_text' => $description, 'reused' => false];
        } catch (Throwable $error) {
            $aborted = !$commitAttempted;
            if ($pdo->inTransaction()) {
                try { $aborted = $pdo->rollBack(); }
                catch (Throwable) { $aborted = false; }
            }
            // An uncertain commit may already contain the asset. Preserve its bytes;
            // the caller must check the library before retrying rather than lose it.
            if ($aborted && $destination !== null && is_file($destination) && !@unlink($destination)) {
                throw new RuntimeException('Image cleanup could not be confirmed. Check the media library before retrying.', 0, $error);
            }
            if ($error instanceof DomainException) { throw $error; }
            throw new RuntimeException('The upload could not be confirmed. Check the media library before trying again.', 0, $error);
        }
    }

    /** @return array{id:int,original_name:string,public_path:string,alt_text:string,reused:bool}|null */
    private function reusableUpload(PDO $pdo, int $website, int $service, string $name, string $mime, string $description, string $bytes, string $driver): ?array
    {
        // The owning website is already locked for uploads. Check only a bounded set
        // of its own matching metadata, and never rely on a cross-site digest.
        $query = $pdo->prepare("SELECT id, original_name, stored_name, public_path, COALESCE(alt_text, '') AS alt_text"
            . " FROM website_assets WHERE website_id = :website AND original_name = :name AND mime_type = :mime"
            . " AND size_bytes = :size AND COALESCE(alt_text, '') = :description ORDER BY id DESC LIMIT 8"
            . ($driver === 'mysql' ? ' LOCK IN SHARE MODE' : ''));
        $query->execute(['website' => $website, 'name' => $name, 'mime' => $mime, 'size' => strlen($bytes), 'description' => $description]);
        while (is_array($candidate = $query->fetch(PDO::FETCH_ASSOC))) {
            $path = $candidate['public_path'];
            $stored = $candidate['stored_name'];
            $id = (int) $candidate['id'];
            // SQL collations can equate different strings. Retain exact filenames and
            // accessibility descriptions, and only reuse available native upload paths.
            if ($id < 1 || $candidate['original_name'] !== $name || $candidate['alt_text'] !== $description
                || !is_string($stored) || preg_match('/\A[a-f0-9]{40}\.' . self::MIME_EXTENSIONS[$mime] . '\z/D', $stored) !== 1
                || !is_string($path) || $path !== '/uploads/service-' . $service . '/' . $stored) {
                continue;
            }
            $disk = $this->diskPath($path, $service);
            if ($disk === null || @file_get_contents($disk, false, null, 0, self::MAX_BYTES + 1) !== $bytes) { continue; }
            return ['id' => $id, 'original_name' => $name, 'public_path' => $path, 'alt_text' => $description, 'reused' => true];
        }
        return null;
    }

    /** Verify native image bytes with both MIME detection and parsed dimensions. */
    public static function imageMime(string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new DomainException('Choose an image up to 2 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $size = @getimagesizefromstring($bytes);
        if (!is_string($mime) || !isset(self::MIME_EXTENSIONS[$mime]) || !is_array($size)
            || $size['mime'] !== $mime || $size[0] < 1 || $size[1] < 1) {
            throw new DomainException('Choose a readable JPG, PNG, GIF or WebP image.');
        }
        return $mime;
    }

    /** @return array<mixed> */
    private function owned(int $customer, int $service, bool $lock = false): array
    {
        $pdo = $this->app->db()->pdo();
        $query = $pdo->prepare('SELECT w.id, w.name, w.builder_enrolled, s.name AS service_name, s.service_type,'
            . ' s.status, s.parent_hold_service_id, p.builder_enabled, p.storage_gb'
            . ' FROM services s INNER JOIN websites w ON w.service_id = s.id INNER JOIN plans p ON p.id = s.plan_id'
            . ' WHERE s.id = :service AND s.customer_id = :customer'
            . ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $query->execute(['service' => $service, 'customer' => $customer]);
        $site = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($site) || !BuilderEnrollmentPolicy::allows(['service_type' => $site['service_type'],
            'builder_enabled' => $site['builder_enabled'], 'website' => ['builder_enrolled' => $site['builder_enrolled']]])) {
            throw new DomainException('Website media unavailable.');
        }
        return $site;
    }

    private function verifyTables(PDO $pdo, string $driver): void
    {
        $tables = ['users', 'roles', 'user_roles', 'services', 'plans', 'websites', 'website_assets', 'service_events', 'audit_logs'];
        foreach ($tables as $table) {
            $probe = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
            if (!$probe instanceof PDOStatement) { throw new RuntimeException('Image storage could not be verified.'); }
            $probe->closeCursor();
        }
        if ($driver === 'mysql') {
            $query = $pdo->prepare('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME IN (' . implode(',', array_fill(0, count($tables), '?')) . ')');
            $query->execute($tables);
            $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($tables as $table) {
                if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                    throw new RuntimeException('Image storage needs transactional tables.');
                }
            }
        }
    }

    private function uploadDirectory(int $service): string
    {
        $configured = (string) $this->app->config('paths.uploads');
        if (!is_dir($configured) && !@mkdir($configured, 0755, true) && !is_dir($configured)) {
            throw new RuntimeException('Image storage is unavailable.');
        }
        $base = realpath($configured);
        if ($base === false) { throw new RuntimeException('Image storage is unavailable.'); }
        $directory = $base . '/service-' . $service;
        if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0755) && !is_dir($directory))
            || realpath($directory) !== $directory) {
            throw new RuntimeException('Image storage is unavailable.');
        }
        return $directory;
    }

    private static function validPath(string $path, int $service): bool
    {
        return preg_match('~\A/uploads/service-' . $service . '/[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)\z~Di', $path) === 1;
    }

    /**
     * Accept only an existing local file at its canonical service-owned path.
     * A stored URL/path never reaches a filesystem reader unchanged.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private function diskPath(string $path, int $service): ?string
    {
        if (!self::validPath($path, $service)) { return null; }
        $base = realpath((string) $this->app->config('paths.uploads'));
        if ($base === false) { return null; }
        $directory = $base . '/service-' . $service;
        $disk = $directory . '/' . basename($path);
        if (is_link($directory) || realpath($directory) !== $directory || is_link($disk) || !is_file($disk)
            || realpath($disk) !== $disk || ($size = @filesize($disk)) === false || $size < 1 || $size > self::MAX_BYTES) { return null; }
        return $disk;
    }
}
