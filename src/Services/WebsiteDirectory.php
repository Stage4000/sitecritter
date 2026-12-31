<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request;
use PDO;

/**
 * Read-only links between an owner's websites. No global "active site" session state.
 * @phpstan-import-type Activity from WebsiteDirectoryPages
 * @phpstan-import-type Page from WebsitePageLibrary
 * @phpstan-import-type Comparison from WebsitePageLibrary
 */
final class WebsiteDirectory
{
    private const PAGE_SIZE = 12;

    private const FILTERS = [
        'builder' => "s.status = 'active' AND s.parent_hold_service_id IS NULL AND p.builder_enabled = 1 AND w.builder_enrolled = 1",
        'setup' => "s.status IN ('pending','awaiting_payment','queued','provisioning','runtime_ready','reactivating') AND s.parent_hold_service_id IS NULL AND NOT " . SiteHealthChecklist::RECORDED_HOLD_SQL,
        'attention' => "(" . SiteHealthChecklist::RECORDED_HOLD_SQL . " OR s.parent_hold_service_id IS NOT NULL OR s.status IN ('failed','provisioning_failed','activation_failed','suspended','suspending','on_hold'))",
    ];

    // Carry only the tool, never a record, draft, search or return URL from the original site.
    private const TOOLS = [
        'builder' => ['Edit website', '/builder'],
        'redirects' => ['Publish review', '/builder/releases'],
        'media' => ['Media', '/media'],
        'articles' => ['Articles', '/articles'],
        'products' => ['Products', '/store/products'],
        'forum' => ['Forum', '/forum'],
        'paid-access' => ['Paid access', '/paid-access'],
        'messages' => ['Messages', '/forms'],
        'email' => ['Email alerts', '/forms/email-settings'],
        'statistics' => ['Statistics', '/statistics'],
        'health' => ['Launch checklist', '#site-health'],
        'domains' => ['Domains', '#domains'],
        'connect-domain' => ['Connect domain', '#primary-domain'],
        'dns-records' => ['DNS records', '#dns-records'],
        'ssl' => ['HTTPS', '#ssl'],
        'backups' => ['Backups', '#backups'],
        'business-email' => ['Business email', '#business-email'],
    ];

    public static function tool(mixed $name): string
    {
        return is_string($name) && isset(self::TOOLS[$name]) ? $name : 'overview';
    }

    private static function filter(mixed $value): string
    {
        return is_string($value) && isset(self::FILTERS[$value]) ? $value : 'all';
    }

    /** @return array<string,string> */
    private static function choices(): array
    {
        return ['overview' => 'Overview'] + array_map(static fn (array $tool): string => $tool[0], self::TOOLS);
    }

    /**
     * @return array{sites:list<array{id:int,name:string,domain:string,service:string,status:string,state:string,builder:bool,shortcut:?string}>,
     *     activity:array<int,Activity>,show:string,layout:string,position:array<string,int>,
     *     query:string,tool:string,label:string,choices:array<string,string>,source:?int,from_tool:string,back_url:string,
     *     back_label:string,newer:?int,older:?int,notice:string,
     *     page_library?:array{pages:list<Page>,site:?int,version:string,can_compare:bool,origin?:string,part?:int,
     *         comparison?:Comparison|null}}|null
     */
    public static function find(PDO $pdo, int $customerId, Request $request, ?int $actor = null): ?array
    {
        $source = self::number($request->route('id'));
        $fromTool = 'overview';
        $backUrl = '/dashboard#websites';
        $backLabel = 'All services';
        if ($request->route('id') !== null) {
            if ($source === null) {
                return null;
            }
            $check = $pdo->prepare("SELECT s.status, s.parent_hold_service_id, s.service_type,
                       p.builder_enabled, w.id AS website_id, w.builder_enrolled
                  FROM services s
                  LEFT JOIN plans p ON p.id = s.plan_id
                  LEFT JOIN websites w ON w.service_id = s.id
                 WHERE s.id = ? AND s.customer_id = ? AND s.service_type = 'website_hosting'");
            $check->execute([$source, $customerId]);
            /** @var array{status:string,parent_hold_service_id:int|string|null,service_type:string,builder_enabled:int|string|null,
             *     website_id:int|string|null,builder_enrolled:int|string|null}|false $sourceRow */
            $sourceRow = $check->fetch(PDO::FETCH_ASSOC);
            if ($sourceRow === false) {
                return null;
            }

            $backUrl = '/services/' . $source;
            $backLabel = 'Back to website #' . $source;
            // Search can change the destination tool, but never the origin.
            $origin = self::tool($request->input('from_tool'));
            [$available, $hasSite, $builder] = self::access($sourceRow);
            $backSuffix = self::shortcut($origin, $available, $hasSite, $builder);
            if ($available && $backSuffix !== null) {
                $fromTool = $origin;
                $backUrl .= $backSuffix;
                $backLabel = 'Back to ' . ($origin === 'builder' ? 'Builder' : self::TOOLS[$origin][0]);
            }
        }
        $raw = $request->input('q', '');
        $valid = is_string($raw) && mb_check_encoding($raw, 'UTF-8') && mb_strlen($raw) <= 120
            && !preg_match('/[\x00-\x1f\x7f]/', $raw);
        $search = $valid ? trim($raw) : '';
        $tool = self::tool($request->input('tool'));
        $show = self::filter($request->input('show'));
        $layout = match ($request->input('layout')) {
            'cards' => 'cards',
            'list' => 'list',
            default => $source === null ? 'cards' : 'list',
        };
        $older = self::number($request->input('older'));
        $newer = self::number($request->input('newer'));
        $badCursor = ($older !== null && $newer !== null)
            || ($request->input('older') !== null && $older === null)
            || ($request->input('newer') !== null && $newer === null);
        $choices = self::choices();
        $result = [
            'activity' => [], 'show' => $show, 'layout' => $layout, 'position' => [],
            'sites' => [], 'query' => $search, 'tool' => $tool, 'label' => $choices[$tool], 'choices' => $choices,
            'source' => $source, 'from_tool' => $fromTool, 'back_url' => $backUrl, 'back_label' => $backLabel,
            'newer' => null, 'older' => null, 'notice' => '',
        ];
        if ($source === null && $request->input('view') === 'pages') {
            $site = self::number($request->input('site'));
            $version = $request->input('version', 'all');
            $validVersion = is_string($version) && isset(WebsitePageLibrary::VERSIONS[$version]);
            $result['page_library'] = ['site' => $site, 'version' => $validVersion ? $version : 'all', 'pages' => [],
                'can_compare' => $actor !== null && $actor > 0];
            if (!$valid || !$validVersion || ($site === null && $request->input('site') !== null) || $badCursor) {
                $result['notice'] = match (true) {
                    !$valid => 'Enter a page or website search of up to 120 characters.',
                    $badCursor => 'That list position is unavailable. Start again from the first page.',
                    default => 'That page filter is unavailable. Choose a new filter.',
                };
                return $result;
            }
            $compare = self::number($request->input('compare'));
            // Dashboard and release links point to an exact page. It can be
            // outside the first library window, which is ordered by revision.
            $comparisonSource = match ($request->input('from')) {
                'dashboard' => 'dashboard',
                'release' => 'release',
                default => 'library',
            };
            $focused = $comparisonSource !== 'library' && $compare !== null
                && $site !== null && $older === null && $newer === null && $version === 'changed' && $search === '';
            $library = WebsitePageLibrary::read($pdo, $customerId, $search, $version, $site, $older, $newer,
                $focused ? $compare : null);
            if ($library === null) {
                $result['notice'] = 'We couldn’t load saved pages. Try again or open a website in Builder.';
                return $result;
            }
            if ($older !== null || $newer !== null) {
                $result['position'] = $older !== null ? ['older' => $older] : ['newer' => $newer];
            }
            $result['page_library']['pages'] = $library['pages'];
            if ($request->input('compare') !== null) {
                $result['page_library']['origin'] = $focused ? $comparisonSource : 'library';
                $result['page_library']['part'] = self::number($request->input('part')) ?? 1;
                $result['page_library']['comparison'] = WebsitePageLibrary::compare(
                    $pdo, $customerId, $actor, $library['pages'], $compare,
                    self::number($request->input('saved')), self::number($request->input('published'))
                );
            }
            $result['newer'] = $library['newer'];
            $result['older'] = $library['older'];
            if (!$library['pages'] && ($older !== null || $newer !== null)) {
                $result['notice'] = 'There are no more results here. Start again from the first page.';
            }
            return $result;
        }
        if (!$valid || $badCursor) {
            $result['notice'] = $badCursor ? 'That list position is unavailable. Start again from the first page.'
                : 'Enter a name, domain or website number of up to 120 characters.';
            return $result;
        }

        $sql = "SELECT s.id, s.name AS service_name, s.status, s.parent_hold_service_id, s.service_type,
                       CASE WHEN " . SiteHealthChecklist::RECORDED_HOLD_SQL . " THEN 1 ELSE 0 END AS recorded_website_hold,
                       p.builder_enabled, w.name AS website_name, w.id AS website_id, w.builder_enrolled, d.domain_name
                  FROM services s
                  JOIN plans p ON p.id = s.plan_id
                  LEFT JOIN websites w ON w.service_id = s.id
                  LEFT JOIN domains d ON d.id = (
                      SELECT MIN(primary_domain.id) FROM domains primary_domain
                       WHERE primary_domain.service_id = s.id AND primary_domain.customer_id = s.customer_id
                         AND primary_domain.is_primary = 1
                  )
                 WHERE s.customer_id = :owner AND s.service_type = 'website_hosting'";
        $parameters = ['owner' => $customerId];
        if (isset(self::FILTERS[$show])) {
            $sql .= ' AND ' . self::FILTERS[$show];
        }
        $exact = str_starts_with($search, '#') ? self::number(substr($search, 1)) : null;
        if ($exact !== null) {
            $sql .= ' AND s.id = :number';
            $parameters['number'] = $exact;
        } elseif ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (s.name LIKE :service ESCAPE '!' OR w.name LIKE :website ESCAPE '!' OR d.domain_name LIKE :domain ESCAPE '!'";
            $parameters += ['service' => $pattern, 'website' => $pattern, 'domain' => $pattern];
            $number = self::number($search);
            if ($number !== null) {
                $sql .= ' OR s.id = :number';
                $parameters['number'] = $number;
            }
            $sql .= ')';
        }
        if ($older !== null || $newer !== null) {
            $sql .= $older !== null ? ' AND s.id < :cursor' : ' AND s.id > :cursor';
            $parameters['cursor'] = $older ?? $newer;
            $result['position'] = $older !== null ? ['older' => $older] : ['newer' => $newer];
        }
        $sql .= ($newer !== null ? ' ORDER BY s.id ASC' : ' ORDER BY s.id DESC') . ' LIMIT ' . (self::PAGE_SIZE + 1);
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        /** @var list<array{id:int|string,service_name:string,status:string,service_type:string,parent_hold_service_id:int|string|null,
         *     recorded_website_hold:int|string,builder_enabled:int|string,website_id:int|string|null,website_name:?string,builder_enrolled:int|string|null,domain_name:?string}> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > self::PAGE_SIZE;
        if ($more) {
            array_pop($rows);
        }
        if ($newer !== null) {
            $rows = array_reverse($rows);
        }
        if ($rows === []) {
            if ($older !== null || $newer !== null) {
                $result['notice'] = 'This page has no more websites. Start again from the first page.';
            }
            return $result;
        }
        if ($older !== null || ($newer !== null && $more)) {
            $result['newer'] = (int) $rows[0]['id'];
        }
        if ($newer !== null || $more) {
            $result['older'] = (int) $rows[array_key_last($rows)]['id'];
        }
        $websites = [];
        foreach ($rows as $row) {
            [$available, $hasSite, $builder] = self::access($row);
            if ($builder && $layout === 'cards') {
                $websites[(int) $row['id']] = (int) $row['website_id'];
            }
            $state = $row['parent_hold_service_id'] !== null || !empty($row['recorded_website_hold']) ? 'on_hold' : $row['status'];
            $result['sites'][] = [
                'id' => (int) $row['id'], 'name' => trim($row['website_name'] ?? '') ?: $row['service_name'],
                'domain' => $row['domain_name'] ?? '', 'service' => $row['service_name'],
                'state' => $state,
                'status' => match ($state) {
                    'active' => 'Active', 'awaiting_payment' => 'Payment needed', 'suspended' => 'Paused',
                    'runtime_ready' => 'Not public yet', 'provisioning' => 'Being set up',
                    'failed', 'provisioning_failed', 'activation_failed' => 'Needs attention',
                    default => ucfirst(str_replace('_', ' ', $state)),
                },
                'builder' => $builder, 'shortcut' => self::shortcut($tool, $available, $hasSite, $builder),
            ];
        }
        $result['activity'] = WebsiteDirectoryPages::read($pdo, $customerId, $websites);
        return $result;
    }

    /**
     * @param array{status:string,parent_hold_service_id:int|string|null,service_type:string,builder_enabled:int|string|null,
     *     website_id:int|string|null,builder_enrolled:int|string|null,id?:int|string,service_name?:string,
     *     website_name?:string|null,domain_name?:string|null,recorded_website_hold?:int|string} $row
     * @return array{bool,bool,bool}
     */
    private static function access(array $row): array
    {
        $available = $row['status'] === 'active' && $row['parent_hold_service_id'] === null;
        $hasSite = $row['website_id'] !== null;
        $builder = $available && $hasSite && BuilderEnrollmentPolicy::allows([
            'service_type' => $row['service_type'], 'builder_enabled' => $row['builder_enabled'],
            'website' => ['builder_enrolled' => $row['builder_enrolled']],
        ]);
        return [$available, $hasSite, $builder];
    }

    private static function shortcut(string $tool, bool $available, bool $hasSite, bool $builder): ?string
    {
        $suffix = self::TOOLS[$tool][1] ?? null;
        $canContinue = match ($tool) {
            'overview' => false,
            'messages', 'email' => $available && $hasSite,
            'statistics' => $available,
            default => $builder || ($suffix !== null && str_starts_with($suffix, '#')),
        };
        return $canContinue ? $suffix : null;
    }

    private static function number(mixed $value): ?int
    {
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1 || (string) (int) $value !== $value) {
            return null;
        }
        return (int) $value;
    }
}
