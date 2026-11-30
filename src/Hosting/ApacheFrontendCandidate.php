<?php
declare(strict_types=1);
namespace App\Hosting;

/** Pure HTTP fragments, not a trusted profile or installable server configuration.
 * No I/O, authority lookup, TLS, module loading, activation or publication API.
 * All content branches have an unconditional deny latch, including the panel.
 */
final class ApacheFrontendCandidate
{
    /**
     * @param array<mixed> $profile Unverified source inputs; never an acceptance record.
     * @param array<mixed> $inventory Complete synthetic/bracketed domain inventory.
     * @param array<mixed> $routes Explicit admission or path-free held/retired routes.
     * @return array{activation_allowed: false, verification: string, generation: int, fragments: array<string,string>, sha256: string}
     */
    public function render(array $profile, array $inventory, array $routes): array
    {
        $this->keys($profile,['version','generation','panel_host','panel_public','panel_socket']);
        if (($profile['version']??null)!==1 || !$this->id($profile['generation']??null)) { $this->refuse(); }
        $panel=$this->host($profile['panel_host']??null);
        $public=$this->path($profile['panel_public']); $socket=$this->path($profile['panel_socket']);
        if (!str_ends_with($public,'/public') || !str_starts_with($socket,'/run/sitecritter-panel/')
            || !str_ends_with($socket,'.sock') || substr_count(substr($socket,strlen('/run/sitecritter-panel/')),'/')!==0
            || str_starts_with($public,'/run/')) { $this->refuse(); }
        if (!array_is_list($inventory) || !array_is_list($routes) || count($inventory)>10_000 || count($routes)>10_000) { $this->refuse(); }
        $domains=[]; $owners=[];
        foreach ($inventory as $row) {
            if (!is_array($row)) { $this->refuse(); }
            $this->keys($row,['domain_name','service_id','customer_id','status','is_primary']);
            $name=$this->host($row['domain_name']??null);
            if (!$this->id($row['service_id']??null) || !$this->id($row['customer_id']??null)
                || !in_array($row['is_primary']??null,[0,1],true) || !is_string($row['status']??null) || strlen($row['status'])>64
                || isset($domains[$name])) { $this->refuse(); }
            $this->origin($name,$panel,$row['service_id'],$owners);
            $domains[$name]=$row;
        }
        ksort($domains,SORT_STRING); $inventory=array_values($domains);
        $bound=[]; $prepared=[]; $names=[]; $bases=[];
        $bytes=strlen($this->denied('localhost'))+strlen($this->panel($panel,$public,$socket));
        foreach ($routes as $route) {
            if (!is_array($route) || !$this->id($route['service_id']??null) || !$this->id($route['customer_id']??null)
                || !in_array($route['mode']??null,['admission','held','retired'],true) || isset($bound[$route['service_id']])) { $this->refuse(); }
            $service=$route['service_id']; $customer=$route['customer_id']; $bound[$service]=$customer;
            if ($route['mode']==='admission') {
                $this->keys($route,['service_id','customer_id','mode','public_path','data_path']);
                if (!is_string($route['public_path']) || !is_string($route['data_path'])) { $this->refuse(); }
                $target=new ApacheRenderTarget($service,$customer,$route['public_path'],$route['data_path']);
                foreach ([$target->publicPath,$target->dataPath] as $path) {
                    if ($this->overlap($this->parentPath($public),$this->parentPath($path))) { $this->refuse(); }
                }
                $bases[]=$this->parentPath($target->publicPath);
                $text=(new ApacheAdmissionConfig())->renderCandidate($target,$inventory,$panel,$profile['generation']);
                foreach ($inventory as $row) {
                    if ($row['service_id']===$service) { $names[$row['domain_name']]=$service; }
                }
            } else {
                $this->keys($route,['service_id','customer_id','mode','hosts']);
                if (!is_array($route['hosts']) || !array_is_list($route['hosts']) || $route['hosts']===[] || count($route['hosts'])>100) { $this->refuse(); }
                $held=[];
                foreach ($route['hosts'] as $host) {
                    $name=$this->host($host);
                    if (isset($held[$name]) || (isset($domains[$name]) && ($domains[$name]['service_id']!==$service || $domains[$name]['customer_id']!==$customer))) { $this->refuse(); }
                    $this->origin($name,$panel,$service,$owners); $held[$name]=true; $names[$name]=$service;
                }
                ksort($held,SORT_STRING);
                $text='';
                foreach (array_keys($held) as $name) { $text.=$this->denied($name); }
            }
            $bytes+=strlen($text);
            if ($bytes>16_777_216) { $this->refuse(); }
            $prepared[$service]=$text;
        }
        foreach ($inventory as $row) {
            if (($bound[$row['service_id']]??null)!==$row['customer_id'] || ($names[$row['domain_name']]??null)!==$row['service_id']) { $this->refuse(); }
        }
        sort($bases,SORT_STRING);
        $seen=[];
        foreach ($bases as $base) {
            if (isset($seen[$base])) { $this->refuse(); }
            $ancestor=$this->parentPath($base);
            while ($ancestor!=='/') {
                if (isset($seen[$ancestor])) { $this->refuse(); }
                $ancestor=$this->parentPath($ancestor);
            }
            $seen[$base]=true;
        }
        ksort($prepared,SORT_NUMERIC);
        $fragments=['000-deny.conf'=>$this->denied('localhost'),'010-panel.conf'=>$this->panel($panel,$public,$socket)];
        foreach ($prepared as $service=>$text) { $fragments['100-service-'.$service.'.conf']=$text; }
        // Insertion order is part of the manifest. No wildcard includes/selector are emitted.
        return ['activation_allowed'=>false,'verification'=>'unverified-disabled-http-fragments','generation'=>$profile['generation'],
            'fragments'=>$fragments,'sha256'=>hash('sha256',json_encode($fragments,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))];
    }

    /**
     * @param array<mixed> $value
     * @param list<string> $keys
     */
    private function keys(array $value,array $keys): void
    {
        $actual=array_keys($value); sort($actual); sort($keys);
        if ($actual!==$keys) { $this->refuse(); }
    }

    /** @phpstan-assert-if-true positive-int $value */
    private function id(mixed $value): bool { return is_int($value) && $value>0; }
    private function host(mixed $value): string
    {
        if (!is_string($value) || (new ApacheSiteConfig())->hostname($value)!==$value) { $this->refuse(); }
        return $value;
    }

    private function path(mixed $value): string
    {
        if (!is_string($value)) { $this->refuse(); }
        ApacheRenderTarget::assertPath($value);
        return $value;
    }

    /** @param array<string,int> $owners */
    private function origin(string $host,string $panel,int $service,array &$owners): void
    {
        $suffix=static fn(string $name): string=>implode('.',array_slice(explode('.',$name),-2));
        $key=$suffix($host);
        if ($key===$suffix($panel) || (isset($owners[$key]) && $owners[$key]!==$service)) { $this->refuse(); }
        $owners[$key]=$service;
    }

    /** Inputs are canonical POSIX paths, independent of the renderer's host OS. */
    private function parentPath(string $path): string
    {
        $separator = strrpos($path, '/');
        return $separator === false || $separator === 0 ? '/' : substr($path, 0, $separator);
    }

    private function overlap(string $a,string $b): bool { return $a==='/' || $b==='/' || $a===$b || str_starts_with($a,$b.'/') || str_starts_with($b,$a.'/'); }
    private function refuse(): never { throw new \RuntimeException('Invalid disabled frontend candidate input.'); }

    private function denied(string $host): string
    {
        return "# DISABLED CANDIDATE; no serving proof or installed ownership.\n<VirtualHost *:80>\n    ServerName $host\n    <Location \"/\">\n        AuthMerging Off\n        Require all denied\n    </Location>\n    ErrorDocument 403 \"Service unavailable.\"\n</VirtualHost>\n";
    }

    private function panel(string $host,string $public,string $socket): string
    {
        $gate="tolower(req('Host')) in { '$host', '$host:80' }";
        // Explicit source equivalent of public/.htaccess, never AllowOverride.
        // The denial latch is present in Directory AND PHP LocationMatch because
        // Apache section merging can replace an earlier Require block.
        $text=<<<APACHE
# UNVERIFIED DISABLED PANEL CANDIDATE; requires independent profile/FPM acceptance.
<VirtualHost *:80>
    ServerName {$host}
    DocumentRoot "{$public}"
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
        <RequireAll>
            Require all denied
            Require expr "{$gate}"
        </RequireAll>
        <IfModule rewrite_module>
            RewriteEngine On
            RewriteCond %{REQUEST_FILENAME} !-f
            RewriteCond %{REQUEST_FILENAME} !-d
            RewriteRule ^ index.php [L,QSA]
        </IfModule>
    </Directory>
    <IfModule dir_module>
        DirectoryIndex index.php
    </IfModule>
    <LocationMatch "(?i:\\.(?:php[0-9]*|phtml|pht|phar|phps)(?:[./]|$))">
        AuthMerging Off
        Require all denied
    </LocationMatch>
    <LocationMatch "^/index\\.php\\z">
        AuthMerging Off
        <RequireAll>
            Require all denied
            Require expr "{$gate}"
        </RequireAll>
    </LocationMatch>
    <LocationMatch "(?:^|/)\\.">
        AuthMerging Off
        Require all denied
    </LocationMatch>
    <LocationMatch "(?i:\\.(?:inc|ini|sql|bak|log|conf)(?:[./]|$))">
        AuthMerging Off
        Require all denied
    </LocationMatch>
    <IfModule proxy_module>
        ProxyRequests Off
        ProxyPassInherit Off
        <IfModule proxy_fcgi_module>
            ProxyFCGIBackendType FPM
            ProxyPassMatch "^/index\\.php\\z" "unix:{$socket}|fcgi://localhost{$public}/index.php"
        </IfModule>
    </IfModule>
</VirtualHost>

APACHE;
        return str_replace("\r\n", "\n", $text);
    }
}
