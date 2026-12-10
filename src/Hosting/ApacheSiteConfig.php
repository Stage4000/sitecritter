<?php
declare(strict_types=1);

namespace App\Hosting;

use RuntimeException;

/** Native HTTP configuration only. No listener, TLS, host writes or activation. */
final class ApacheSiteConfig
{
    // Deliberately excludes encoded paths, dot-directories and PATH_INFO. The
    // fixed backend authority/socket cannot be influenced by a request capture.
    public const PHP_PATH = '^/((?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.php)\z';

    /** @param array<mixed> $domainInventory Complete trusted database domain inventory, validated before use. */
    public function render(RuntimeTarget $target, array $domainInventory, string $controlPlaneHost, string $state): string
    {
        $target->assertConfigurationSafe();
        return $this->renderBody($target, $domainInventory, $controlPlaneHost, $state);
    }

    /**
     * Standalone inspection preserves binding validation but never serves content.
     * @param array<mixed> $domainInventory
     * @psalm-api Called by the non-activating hosting-site-config CLI.
     */
    public function renderPreview(RuntimeTarget $target, array $domainInventory, string $controlPlaneHost, string $state): string
    {
        $target->assertConfigurationSafe();
        return "# Standalone preview: refuses all requests; not an activation receipt.\n"
            . $this->renderBody($target, $domainInventory, $controlPlaneHost, $state, true);
    }

    /** Pure source candidate: no path observations and no claim of installed ownership.
     * @param array<mixed> $domainInventory
     */
    public function renderCandidate(ApacheRenderTarget $target, array $domainInventory, string $controlPlaneHost, string $state): string
    {
        // Heredoc newlines follow the source checkout. Normalize before applying
        // line-anchored denial rules so CRLF cannot skip a required latch.
        $body=str_replace("\r\n", "\n", $this->renderBody($target, $domainInventory, $controlPlaneHost, $state));
        // A pure candidate has no authority/ownership evidence. Keep every allow
        // branch denied even if a caller bypasses the frontend fragment composer.
        $body=preg_replace_callback('/^(\s*)Require expr "(.+)"$/m', static function(array $match): string {
            // Keep the requirement at its original Directory/LocationMatch scope.
            // Admission decoration can then add authentication there, rather than
            // placing authn directives inside an outer authorization container.
            return $match[1].'Require expr "false && ('.$match[2].')"';
        }, $body);
        if ($body===null) { throw new RuntimeException('Unable to render disabled candidate.'); }
        return $body;
    }

    /** @param array<mixed> $domainInventory */
    private function renderBody(RuntimeTarget|ApacheRenderTarget $target, array $domainInventory, string $controlPlaneHost, string $state, bool $preview = false): string
    {
        if (!in_array($state, ['active', 'suspended'], true)) { throw new RuntimeException('Unsupported site configuration state.'); }
        $panel = $this->hostname($controlPlaneHost);
        if (count($domainInventory) > 10_000) { throw new RuntimeException('Domain inventory exceeds the source renderer limit.'); }
        $domains = []; $inventory = [];
        foreach ($domainInventory as $domain) {
            if (!is_array($domain) || !is_string($domain['domain_name'] ?? null)
                || !$this->validId($domain['service_id'] ?? null) || !$this->validId($domain['customer_id'] ?? null)) {
                throw new RuntimeException('Invalid domain inventory binding.');
            }
            $name = $this->hostname($domain['domain_name']);
            if (isset($inventory[$name])) { throw new RuntimeException('Domain inventory has duplicate hostnames.'); }
            $inventory[$name] = (int) $domain['service_id'];
            if ((int) $domain['service_id'] === $target->serviceId) { $domains[] = $domain; }
        }
        if ($domains === [] || count($domains) > 100) { throw new RuntimeException('Site configuration requires a bounded domain binding set.'); }
        $names = []; $primary = null;
        foreach ($domains as $domain) {
            if ((int) $domain['customer_id'] !== $target->customerId || ($state === 'active' && ($domain['status'] ?? null) !== 'dns_ready')
                || !in_array($domain['is_primary'] ?? null, [0, '0', false, 1, '1', true], true)) {
                throw new RuntimeException('Domain ownership or readiness does not match the site target.');
            }
            $name = $this->hostname($domain['domain_name']);
            // Conservative cookie-origin separation. Equal final two labels
            // are rejected even for unrelated multi-label public-suffix domains.
            // This is fail-closed, not an embedded public-suffix implementation.
            if ($this->suffix($name) === $this->suffix($panel) || isset($names[$name])) {
                throw new RuntimeException('Domain conflicts with the control plane or another site binding.');
            }
            foreach ($inventory as $other => $serviceId) {
                if ($serviceId !== $target->serviceId && $this->suffix($other) === $this->suffix($name)) {
                    throw new RuntimeException('Domain cookie origin overlaps another service.');
                }
            }
            if (in_array($domain['is_primary'], [1, '1', true], true)) {
                if ($primary !== null) { throw new RuntimeException('Site has multiple primary domain bindings.'); }
                $primary = $name;
            }
            $names[$name] = true;
        }
        if ($primary === null) { throw new RuntimeException('Site requires one primary domain binding.'); }
        $aliases = array_values(array_diff(array_keys($names), [$primary])); sort($aliases, SORT_STRING);
        $aliasLine = $aliases === [] ? '' : '    ServerAlias ' . implode(' ', $aliases) . "\n";
        $hosts = [];
        foreach (array_keys($names) as $name) { $hosts[] = "'" . $name . "'"; $hosts[] = "'" . $name . ":80'"; }
        sort($hosts, SORT_STRING);
        $hostGate = "tolower(req('Host')) in { " . implode(', ', $hosts) . ' }';
        $fingerprint = $target->fingerprint();
        $public = $target->publicPath;
        $directoryAccess = $preview ? 'Require all denied' : 'Require expr "' . $hostGate . '"';
        $body = <<<APACHE
# Source configuration only; no accepted runtime or TLS binding.
# Service {$target->serviceId}, customer {$target->customerId}, target {$fingerprint}
<VirtualHost *:80>
    ServerName {$primary}
{$aliasLine}    DocumentRoot "{$public}"
    AllowEncodedSlashes Off
    <Directory "/">
        AllowOverride None
        AllowOverrideList None
        Options None
        Require all denied
    </Directory>
    <Directory "{$public}">
        AllowOverride None
        AllowOverrideList None
        Options None
        SetHandler none
        {$directoryAccess}
    </Directory>
    <IfModule dir_module>
        DirectoryIndex index.php index.html
    </IfModule>
    <IfModule proxy_module>
        ProxyRequests Off
        ProxyPassInherit Off
    </IfModule>

APACHE;
        if ($state === 'suspended' || $preview) {
            return $body . <<<'APACHE'
    <Location "/">
        AuthMerging Off
        Require all denied
    </Location>
    ErrorDocument 403 "Service temporarily unavailable."
</VirtualHost>

APACHE;
        }
        $pattern = self::PHP_PATH;
        $socket = '/run/sitecritter-fpm/scsite_' . $target->serviceId . '.sock';
        $body .= <<<APACHE
    <LocationMatch "(?i:\.(?:php[0-9]*|phtml|pht|phar|phps)(?:[./]|$))">
        AuthMerging Off
        Require all denied
    </LocationMatch>
    <LocationMatch "{$pattern}">
        AuthMerging Off
        Require expr "{$hostGate}"
    </LocationMatch>
    <LocationMatch "(?:^|/)\.">
        AuthMerging Off
        Require all denied
    </LocationMatch>
    <LocationMatch "(?i:\.(?:inc|ini|sql|bak|log|conf)(?:[./]|$))">
        AuthMerging Off
        Require all denied
    </LocationMatch>
    <IfModule proxy_module>
        <IfModule proxy_fcgi_module>
            ProxyFCGIBackendType FPM
            ProxyPassMatch "{$pattern}" "unix:{$socket}|fcgi://localhost/public/\$1"
        </IfModule>
    </IfModule>

APACHE;
        // Do not fall back to shared mod_php, static PHP source, or another proxy.
        foreach (['!proxy_module', '!proxy_fcgi_module', 'php_module', 'php7_module', 'php8_module'] as $module) {
            $body .= <<<APACHE
    <IfModule {$module}>
        <LocationMatch "^/">
            AuthMerging Off
            Require all denied
        </LocationMatch>
    </IfModule>

APACHE;
        }
        return $body . "</VirtualHost>\n";
    }

    /** Shared pure hostname policy; normalization never attests ownership. */
    public function hostname(string $name): string
    {
        $name = strtolower($name);
        if (strlen($name) > 253 || filter_var($name, FILTER_VALIDATE_IP) !== false
            || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D', $name) !== 1) {
            throw new RuntimeException('Site configuration requires a strict DNS hostname.');
        }
        return $name;
    }

    private function suffix(string $hostname): string
    {
        return implode('.', array_slice(explode('.', $hostname), -2));
    }

    private function validId(mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A[1-9][0-9]*\z/D', (string) $value) === 1
            && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }
}
