<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class AcmeDnsCertificateService
{
    private readonly ?\Closure $commandRunner;

    private ?string $candidateWorkspace = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config = [],
        ?callable $commandRunner = null,
        private readonly string $certificateRoot = '/etc/letsencrypt/live'
    ) {
        $this->commandRunner = $commandRunner === null ? null : \Closure::fromCallable($commandRunner);
    }

    public function providerName(): string
    {
        return 'acme-dns01-certbot';
    }

    /**
     * @return array<mixed>
     */
    public function issue(string $domainName, bool $includeWildcard): array
    {
        $commonName = $this->normalizeDomain($domainName);
        $domains = [$commonName];

        if ($includeWildcard) {
            $domains[] = '*.' . $commonName;
        }

        return $this->runCertbot($commonName, $domains, false);
    }

    /**
     * @param list<string> $domains
     * @return array<mixed>
     */
    public function renew(string $commonName, array $domains): array
    {
        $commonName = $this->normalizeDomain($commonName);
        $domains = $this->normalizeDomainList($domains);

        if ($domains === []) {
            $domains[] = $commonName;

            if ($this->wildcardEnabled()) {
                $domains[] = '*.' . $commonName;
            }
        }

        return $this->runCertbot($commonName, $domains, true);
    }

    /**
     * Issue candidate material into an operator-owned, fresh private directory.
     * This never changes the serving lineage or records a successful publication.
     *
     * @param non-empty-string $workspace
     * @return array<mixed>
     * @psalm-api Used by the private native ACME rehearsal.
     */
    public function issueDetachedCandidate(string $domainName, bool $includeWildcard, string $workspace): array
    {
        // Validate the exact input before reserving filesystem state.
        $commonName = $this->normalizeDomain($domainName);
        if (!$this->validLineageName($commonName)) {
            throw new RuntimeException('The certificate name is not a valid DNS hostname.');
        }
        if (!is_string($this->config['acme_server'] ?? null) || trim($this->config['acme_server']) === '') {
            throw new RuntimeException('Detached certificate issuance requires an explicit ACME directory.');
        }
        clearstatcache(true);
        $serving = rtrim($this->certificateRoot, '/');
        $servingState = basename($serving) === 'live' ? dirname($serving) : $serving;
        $resolvedServing = realpath($servingState);
        $servingState = $resolvedServing === false ? $servingState : $resolvedServing;
        if ($workspace === $servingState || str_starts_with($workspace, $servingState . '/')
            || $workspace === '/etc/letsencrypt' || str_starts_with($workspace, '/etc/letsencrypt/')) {
            throw new RuntimeException('A candidate cannot use the serving certificate workspace.');
        }
        $mode = @fileperms($workspace);
        if (preg_match('~\A/(?:[a-zA-Z0-9_-][a-zA-Z0-9_.-]*/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\z~D', $workspace) !== 1
            || realpath($workspace) !== $workspace || !is_dir($workspace)
            || $mode === false || ($mode & 0777) !== 0700 || !is_writable($workspace)
            || !function_exists('posix_geteuid') || @fileowner($workspace) !== posix_geteuid()
            || @scandir($workspace) !== ['.', '..']) {
            throw new RuntimeException('Supply an empty, canonical private certificate candidate directory.');
        }
        // Exclusive creation makes retry after a partial or uncertain attempt
        // fail closed. The operator retains the directory for reconciliation.
        $config = @fopen($workspace . '/empty.ini', 'x');
        if ($config === false) {
            throw new RuntimeException('The candidate directory could not be reserved.');
        }
        fclose($config);
        foreach (['config', 'work', 'logs'] as $name) {
            if (!@mkdir($workspace . '/' . $name, 0700)) {
                throw new RuntimeException('The candidate directory could not be prepared.');
            }
        }
        $candidate = new self($this->config, $this->commandRunner, $workspace . '/config/live');
        $candidate->candidateWorkspace = $workspace;
        $material = $candidate->issue($commonName, $includeWildcard);
        unset($material['command']);
        $material['publication'] = 'not_published';
        return $material;
    }

    private function wildcardEnabled(): bool
    {
        return !in_array($this->config['wildcard_enabled'] ?? true, [false, '0', 0], true);
    }

    /**
     * @param list<string> $domains
     * @return array<mixed>
     */
    private function runCertbot(string $commonName, array $domains, bool $renewal): array
    {
        $paths = $this->certificatePaths($commonName);
        $email = trim((string) ($this->config['acme_email'] ?? $this->config['email'] ?? ''));
        $credentialsFile = trim((string) ($this->config['dns_credentials_file'] ?? ''));

        if ($email === '') {
            throw new RuntimeException('SSL ACME email is required for DNS-01 certificate operations.');
        }

        if ($credentialsFile === '') {
            throw new RuntimeException('SSL DNS credentials file is required for DNS-01 certificate operations.');
        }

        $certbotBin = trim((string) ($this->config['certbot_bin'] ?? 'certbot'));
        if ($certbotBin === '') {
            $certbotBin = 'certbot';
        }

        $propagationSeconds = max(1, (int) ($this->config['dns_propagation_seconds'] ?? 30));
        $args = [
            $certbotBin,
            'certonly',
            '--non-interactive',
            '--agree-tos',
            '--dns-rfc2136',
            '--dns-rfc2136-credentials',
            $credentialsFile,
            '--dns-rfc2136-propagation-seconds',
            (string) $propagationSeconds,
            '--cert-name',
            $commonName,
            '--email',
            $email,
        ];

        if ($this->candidateWorkspace !== null) {
            $args[] = '--config';
            $args[] = $this->candidateWorkspace . '/empty.ini';
            $args[] = '--config-dir';
            $args[] = $this->candidateWorkspace . '/config';
            $args[] = '--work-dir';
            $args[] = $this->candidateWorkspace . '/work';
            $args[] = '--logs-dir';
            $args[] = $this->candidateWorkspace . '/logs';
            $args[] = '--no-directory-hooks';
        }

        $acmeServer = trim((string) ($this->config['acme_server'] ?? ''));
        if ($acmeServer !== '') {
            $args[] = '--server';
            $args[] = $acmeServer;
        }

        $forceRenewal = $renewal || (($this->config['force_renewal'] ?? false) === true);
        if ($forceRenewal) {
            $args[] = '--force-renewal';
        }

        foreach ($domains as $domain) {
            $args[] = '-d';
            $args[] = $domain;
        }

        $result = $this->executeCommand($this->buildCommand($args));

        if ($result['exit_code'] !== 0) {
            $message = trim($result['stderr']);
            if ($message === '') {
                $message = trim($result['stdout']);
            }

            if ($message === '') {
                $message = 'Certbot command failed.';
            }

            throw new RuntimeException($message);
        }

        $validity = $this->certificateValidity($paths['fullchain_path']);

        return [
            'provider' => $this->providerName(),
            'common_name' => $commonName,
            'domains' => $domains,
            'issued_at' => $validity['issued_at'],
            'expires_at' => $validity['expires_at'],
            'certificate_path' => $paths['certificate_path'],
            'fullchain_path' => $paths['fullchain_path'],
            'private_key_path' => $paths['private_key_path'],
            'command' => $result['command'],
        ];
    }

    /**
     * @param list<string> $parts
     */
    private function buildCommand(array $parts): string
    {
        return implode(' ', array_map(static fn (string $part): string => escapeshellarg($part), $parts));
    }

    /**
     * @return array{exit_code: int, stdout: string, stderr: string, command: string}
     */
    private function executeCommand(string $command): array
    {
        if ($this->commandRunner !== null) {
            $result = ($this->commandRunner)($command);

            if (!is_array($result)) {
                throw new RuntimeException('ACME command runner must return an array result.');
            }

            return [
                'exit_code' => (int) ($result['exit_code'] ?? 1),
                'stdout' => (string) ($result['stdout'] ?? ''),
                'stderr' => (string) ($result['stderr'] ?? ''),
                'command' => $command,
            ];
        }

        if (!function_exists('proc_open')) {
            $stdout = [];
            $exitCode = 1;
            @exec($command . ' 2>&1', $stdout, $exitCode);

            return [
                'exit_code' => $exitCode,
                'stdout' => implode("\n", $stdout),
                'stderr' => '',
                'command' => $command,
            ];
        }

        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Failed to execute ACME command.');
        }

        // A child can fill stderr before closing stdout (or the reverse).
        // Drain both pipes without keeping arbitrarily long provider output.
        $output = [1 => '', 2 => ''];
        $open = $pipes;
        foreach ($open as $pipe) {
            stream_set_blocking($pipe, false);
        }

        try {
            while ($open !== []) {
                $read = $open;
                $write = null;
                $except = null;
                $ready = @stream_select($read, $write, $except, 1);
                if ($ready === false) {
                    // An interrupted wait may be retried; non-blocking reads
                    // also allow progress if the selector is unavailable.
                    $read = $open;
                    usleep(20000);
                }
                foreach ($read as $channel => $pipe) {
                    $chunk = fread($pipe, 8192);
                    if ($chunk === false) {
                        throw new RuntimeException('Could not read the ACME command result.');
                    }
                    if ($chunk !== '') {
                        $output[$channel] = substr($output[$channel] . $chunk, -4096);
                    }
                    if (feof($pipe)) {
                        fclose($pipe);
                        unset($open[$channel]);
                    }
                }
            }
        } finally {
            foreach ($open as $pipe) {
                fclose($pipe);
            }
            $exitCode = proc_close($process);
        }
        $stdout = $output[1];
        $stderr = $output[2];

        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'command' => $command,
        ];
    }

    private function validLineageName(string $commonName): bool
    {
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        return strlen($commonName) <= 253 && preg_match('/^' . $label . '(?:\.' . $label . ')+$/D', $commonName) === 1;
    }

    /** @return array{certificate_path: string, fullchain_path: string, private_key_path: string} */
    private function certificatePaths(string $commonName): array
    {
        if (!$this->validLineageName($commonName)) {
            throw new RuntimeException('The certificate name is not a valid DNS hostname.');
        }
        // --cert-name is fixed above. Never use a file path printed in command output.
        // The lineage root is local installation configuration, not a request value.
        $root = rtrim($this->certificateRoot, '/');
        if (!str_starts_with($root, '/') || preg_match('~(?:^|/)\.\.?(/|$)|[%?#\x00-\x1F\x7F]~', $root) !== 0) {
            throw new RuntimeException('The Certbot certificate directory is not valid.');
        }
        return $this->localLineagePaths($root, $commonName);
    }

    /**
     * The caller constrains the name to DNS labels and the root to an absolute local directory.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @return array{certificate_path: string, fullchain_path: string, private_key_path: string}
     */
    private function localLineagePaths(string $root, string $hostname): array
    {
        $lineage = $root . '/' . $hostname;
        return ['certificate_path' => $lineage . '/cert.pem', 'fullchain_path' => $lineage . '/fullchain.pem',
            'private_key_path' => $lineage . '/privkey.pem'];
    }

    /**
     * Resolve only the public fullchain of the validated local lineage. Permit
     * Certbot's standard live-to-archive link, never a different lineage.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     */
    private function localPublicChain(string $fullchainPath): ?string
    {
        // Certbot has just run and may have replaced the live symlink.
        clearstatcache(true, $fullchainPath);
        $live = realpath(dirname($fullchainPath, 2));
        $path = realpath($fullchainPath);
        if ($live === false || $path === false) {
            return null;
        }
        $hostname = basename(dirname($fullchainPath));
        if ($path === $live . '/' . $hostname . '/fullchain.pem') {
            return $path;
        }
        $archive = dirname($live) . '/archive/' . $hostname;
        return dirname($path) === $archive && preg_match('/\Afullchain[1-9][0-9]*\.pem\z/D', basename($path)) === 1
            ? $path
            : null;
    }

    /**
     * The live symlink selects a name, but the path opened below is the
     * corresponding entry from the already validated local directory.
     */
    private function resolveChainEntry(string $fullchainPath): ?string
    {
        $expected = $this->localPublicChain($fullchainPath);
        if ($expected === null) {
            return null;
        }
        $target = basename($expected);
        try {
            $directory = new \FilesystemIterator(dirname($expected), \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO);
            $examined = 0;
            /** @var \SplFileInfo $entry */
            foreach ($directory as $entry) {
                if (++$examined > 4096) {
                    return null;
                }
                if ($entry->getFilename() === $target) {
                    return $entry->getPathname();
                }
            }
        } catch (\UnexpectedValueException) {
            return null;
        }

        return null;
    }

    /** Read only the regular file resolved for this lineage and reject a change during the read. */
    private function readLocalPublicChain(string $fullchainPath): ?string
    {
        $maxBytes = 131072;
        clearstatcache(true);
        $path = $this->resolveChainEntry($fullchainPath);
        $before = $path === null ? false : @lstat($path);
        if ($path === null || $before === false || ($before['mode'] & 0170000) !== 0100000
            || $before['nlink'] !== 1 || $before['size'] < 1 || $before['size'] > $maxBytes) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            $start = fstat($handle);
            if ($start === false || !self::sameChainFile($before, $start)) {
                return null;
            }
            $bytes = @stream_get_contents($handle, $maxBytes + 1);
            $end = fstat($handle);
            clearstatcache(true);
            $resolved = $this->localPublicChain($fullchainPath);
            $after = $resolved === $path ? @lstat($path) : false;
            if (!is_string($bytes) || strlen($bytes) !== $before['size'] || $end === false || $after === false
                || !self::sameChainFile($before, $end) || !self::sameChainFile($before, $after)) {
                return null;
            }
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<mixed> $first
     * @param array<mixed> $second
     */
    private static function sameChainFile(array $first, array $second): bool
    {
        foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
            if ($first[$field] !== $second[$field]) {
                return false;
            }
        }
        return true;
    }

    /** @return array{issued_at: string, expires_at: string} */
    private function certificateValidity(string $fullchainPath): array
    {
        $content = $this->readLocalPublicChain($fullchainPath);
        if ($content === null
            || preg_match('/\A-----BEGIN CERTIFICATE-----\R[A-Za-z0-9+\/=\r\n]+-----END CERTIFICATE-----/', ltrim($content), $leaf) !== 1
            || !function_exists('openssl_x509_parse')) {
            throw new RuntimeException('Certbot certificate validity could not be verified.');
        }
        // Certbot writes the leaf first. A later valid issuer certificate cannot stand in for it.
        $parsed = @openssl_x509_parse($leaf[0]);
        $from = is_array($parsed) ? ($parsed['validFrom_time_t'] ?? null) : null;
        $to = is_array($parsed) ? ($parsed['validTo_time_t'] ?? null) : null;
        $now = time();
        if (!is_int($from) || !is_int($to) || $from > $now || $to <= $now || $to <= $from) {
            throw new RuntimeException('Certbot certificate validity could not be verified.');
        }
        return ['issued_at' => gmdate('Y-m-d H:i:s', $from), 'expires_at' => gmdate('Y-m-d H:i:s', $to)];
    }

    private function normalizeDomain(string $domainName): string
    {
        $domainName = strtolower(trim($domainName));

        if (str_starts_with($domainName, '*.')) {
            $domainName = substr($domainName, 2);
        }

        return rtrim($domainName, '.');
    }

    /**
     * @param list<string> $domains
     * @return list<string>
     */
    private function normalizeDomainList(array $domains): array
    {
        $normalized = [];

        foreach ($domains as $domain) {
            $domain = trim(strtolower($domain));
            if ($domain === '') {
                continue;
            }

            $isWildcard = str_starts_with($domain, '*.');
            $base = $this->normalizeDomain($domain);
            $value = $isWildcard ? '*.' . $base : $base;

            if (in_array($value, $normalized, true)) {
                continue;
            }

            $normalized[] = $value;
        }

        return $normalized;
    }
}
