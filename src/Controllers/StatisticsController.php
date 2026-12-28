<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\StatisticsAggregate;
use App\Services\BuilderEnrollmentPolicy;
use App\Services\StatisticsPeriod;
use App\Services\StatisticsSavedDays;
use App\Services\StatisticsSavedPages;
use DateTimeImmutable;
use DomainException;
use PDO;

final class StatisticsController
{
    /** @var array<string,string> */
    private const PRIVATE_REPORT = ['Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
        'X-Content-Type-Options'=>'nosniff', 'X-Robots-Tag'=>'noindex, nofollow'];

    public function __construct(private readonly Application $app) {}

    /** Owner Statistics entry point invoked by the router.
     * @psalm-api
     */
    public function index(Request $request): Response
    {
        $download = $request->input('download_daily');
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null || $user === []) { return $this->app->redirect('/login')->withHeaders(self::PRIVATE_REPORT); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin')->withHeaders(self::PRIVATE_REPORT); }
            if (!in_array('customer', $roles, true)
                || ($download !== null && !SiteConnectionController::canOfferWorkspace($user))) { throw new DomainException(); }
            $canDownload = SiteConnectionController::canOfferWorkspace($user);
            $service = filter_var($request->route('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $customer = (int) ($user['customer_id'] ?? 0);
            if ($service === false || $customer < 1) { throw new DomainException(); }
            $query = $this->app->db()->pdo()->prepare("SELECT s.id,s.name,s.service_type,p.builder_enabled,w.builder_enrolled,w.id AS website_id,w.name AS website_name FROM services s LEFT JOIN websites w ON w.service_id=s.id LEFT JOIN plans p ON p.id=s.plan_id WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting' LIMIT 2");
            $query->execute(['service'=>$service,'customer'=>$customer]);
            $site = $query->fetch(PDO::FETCH_ASSOC);
            if (!$site) { throw new DomainException(); }
            // Do not choose an arbitrary record for the same owned service.
            if ($query->fetch(PDO::FETCH_ASSOC) !== false) {
                return $this->app->render('customer/statistics-error', ['status'=>503], 503)->withHeaders(self::PRIVATE_REPORT);
            }
        } catch (DomainException) {
            return $this->app->render('customer/statistics-error', ['status'=>404], 404)->withHeaders(self::PRIVATE_REPORT);
        } catch (\Throwable) {
            return $this->app->render('customer/statistics-error', ['status'=>503], 503)->withHeaders(self::PRIVATE_REPORT);
        }
        $notice = ''; $status = 200;
        $statisticsRejectedDates = null;
        $now = new DateTimeImmutable('now');
        $pilot = $this->app->config('statistics_pilot_service', 0) === $service;
        $sourceZone = $pilot ? self::sourceZone($this->app->config('statistics_pilot_timezone', 'UTC')) : null;
        $params = $request->all();
        if ($sourceZone !== null && !array_key_exists('timezone', $params)) {
            $params['timezone'] = $sourceZone;
        }
        try { $period = new StatisticsPeriod($params, $now); }
        catch (DomainException $error) {
            if (($params['period'] ?? null) === 'custom') {
                $statisticsRejectedDates = [
                    'start'=>self::editableDate($params['start'] ?? null),
                    'end'=>self::editableDate($params['end'] ?? null),
                ];
            }
            $period = new StatisticsPeriod(['timezone'=>$sourceZone ?? 'UTC'], $now);
            $notice = $error->getMessage() . ' Showing the default last 7 completed days in ' . $period->timezone . '.';
            $status = 422;
        }
        $report = StatisticsAggregate::unavailable($period);
        $sourceRecovery = null;
        if ($pilot && $status === 200) {
            if ($sourceZone === null) {
                $report = StatisticsSavedDays::emptyReport($period, 'savedDaysError');
                $status = 503;
            } elseif ($period->timezone !== $sourceZone) {
                // The source's completed local-day buckets cannot be relabeled into another timezone.
                $report = StatisticsSavedDays::emptyReport($period, 'savedZoneMismatch');
                $sourceRecovery = self::sourceRecovery($period, $sourceZone, $now);
                $status = 422;
            } else {
                try {
                    $report = StatisticsSavedDays::report($this->app->db()->pdo(), $service, $customer, (int) $site['website_id'], $period, $now);
                } catch (\Throwable) {
                    $report = StatisticsSavedDays::emptyReport($period, 'savedDaysError');
                    $status = 503;
                }
            }
        }
        if ($download === null && $canDownload && ($report['state'] ?? null) === 'noSavedDays') {
            foreach (['olderSavedDay'=>false, 'newerSavedDay'=>true] as $key => $newer) {
                try {
                    $pdo = $this->app->db()->pdo();
                    $website = (int) $site['website_id'];
                    $report[$key] = $newer
                        ? StatisticsSavedDays::neighboringSavedDay($pdo, $service, $customer, $website, $period, $now, true)
                        : StatisticsSavedDays::olderSavedDay($pdo, $service, $customer, $website, $period, $now);
                } catch (\Throwable) {
                    // Optional shortcuts must not change the current report.
                }
            }
        }
        // Missing optional ranking storage must not suppress saved site totals.
        $report['pageBreakdownAvailable'] = false;
        if ($download === null && $pilot && $canDownload && $status === 200
            && in_array($report['state'] ?? null,['ready','stale'],true) && is_array($report['daily'] ?? null)) {
            try {
                $breakdown=StatisticsSavedPages::breakdown($this->app->db()->pdo(),$service,$customer,
                    (int)$site['website_id'],$period,$report['daily']);
                if ($breakdown!==null) {
                    $report['pageBreakdownAvailable']=true;
                    $report['pages']=$breakdown['pages'];
                    $report['pageViewCoverage']=$breakdown;
                }
            } catch (\Throwable) {
                // No page ranking from incomplete, unavailable, or replaced records.
            }
        }
        $isPartial = $pilot && $status === 200 && ($report['state'] ?? null) === 'partial';
        $completeSubrange = $isPartial ? $period->completeSubrange($report['daily'] ?? null) : null;
        $previousSubrange = $isPartial && $completeSubrange === null
            ? $period->completeSubrange($report['previousDaily'] ?? null, true) : null;
        $exportable = $status === 200 && $pilot && $canDownload && in_array($report['state'] ?? null, ['ready', 'stale'], true);
        $csv = $exportable ? self::dailyCsv($report['daily'] ?? null, $period) : null;
        $comparison = $csv === null ? null
            : self::dailyCsv($report['daily'] ?? null, $period, $report['previousDaily'] ?? false);
        if ($download !== null) {
            $requestedCsv = match ($download) { '1' => $csv, 'comparison' => $comparison, default => null };
            if ($requestedCsv === null) {
                return new Response('A complete saved daily report is not available for download.', $status === 503 ? 503 : 422,
                    self::PRIVATE_REPORT + ['Content-Type'=>'text/plain; charset=utf-8']);
            }
            $filename = $download === 'comparison' ? 'sitecritter-daily-statistics-comparison.csv' : 'sitecritter-saved-daily-statistics.csv';
            return new Response($requestedCsv, 200, self::PRIVATE_REPORT + ['Content-Type'=>'text/csv; charset=utf-8',
                'Content-Disposition'=>'attachment; filename="' . $filename . '"']);
        }
        $exportPeriod = ['period'=>'custom', 'start'=>$period->start->format('Y-m-d'),
            'end'=>$period->end->format('Y-m-d'), 'timezone'=>$period->timezone];
        $dailyExportQuery = $csv === null ? null
            : http_build_query(['download_daily'=>'1'] + $exportPeriod, '', '&', PHP_QUERY_RFC3986);
        $comparisonExportQuery = $comparison === null ? null
            : http_build_query(['download_daily'=>'comparison'] + $exportPeriod, '', '&', PHP_QUERY_RFC3986);
        return $this->app->render('customer/statistics', ['site'=>$site, 'service'=>$site, 'workspaceSection'=>'statistics',
            'workspaceHasSiteRecord'=>$site['website_id'] !== null,
            'canEdit'=>BuilderEnrollmentPolicy::allows($site + ['website'=>['builder_enrolled'=>$site['builder_enrolled']]]), 'period'=>$period,
            'report'=>$report, 'notice'=>$notice, 'statisticsSourceZone'=>$sourceZone,
            'statisticsRejectedDates'=>$statisticsRejectedDates,
            'statisticsSourceRecovery'=>$sourceRecovery, 'statisticsDailyExportQuery'=>$dailyExportQuery,
            'statisticsComparisonExportQuery'=>$comparisonExportQuery, 'statisticsCompleteSubrange'=>$completeSubrange,
            'statisticsPreviousSubrange'=>$previousSubrange,
            'statisticsSourceRangeTable'=>self::reportTable($params['range_table'] ?? null),
            'statisticsOpenTable'=>self::reportTable($params['table'] ?? null),
            'statisticsSourceRangeQuery'=>$period->sourceRangeQuery($params['range_start'] ?? null, $params['range_end'] ?? null)], $status)
            ->withHeaders(self::PRIVATE_REPORT);
    }
    private static function reportTable(mixed $table): ?string
    {
        if (is_string($table) && preg_match('/\Aweekday-[1-7]\z/', $table) === 1) {
            return $table;
        }
        return match ($table) {
            'previous' => 'previous',
            'paired' => 'paired',
            default => null,
        };
    }

    private static function editableDate(mixed $input): string
    {
        if (!is_string($input) || preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D', $input, $parts) !== 1) {
            return '';
        }
        return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) ? $input : '';
    }

    /** @return array{query:string,label:string} */
    private static function sourceRecovery(StatisticsPeriod $period, string $zone, DateTimeImmutable $now): array
    {
        $selection = ['period'=>$period->preset, 'timezone'=>$zone];
        $label = 'Show the last ' . $period->preset . ' days in ' . $zone;
        if ($period->preset === 'custom') {
            $selection['start'] = $period->start->format('Y-m-d');
            $selection['end'] = $period->end->format('Y-m-d');
            try {
                // These are calendar labels, not another timezone's event timestamps.
                // Keep the complete selection only if the source can report those dates.
                new StatisticsPeriod($selection, $now);
                $label = 'Show the selected dates in ' . $zone;
            } catch (DomainException) {
                $selection = ['period'=>'7', 'timezone'=>$zone];
                $label = 'Show the last 7 days in ' . $zone;
            }
        }
        return ['query'=>http_build_query($selection, '', '&', PHP_QUERY_RFC3986), 'label'=>$label];
    }

    private static function dailyCsv(mixed $daily, StatisticsPeriod $period, mixed $previous = null): ?string
    {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9_+\/.\-]*\z/D', $period->timezone) !== 1) {
            return null;
        }
        $comparison = $previous !== null;
        $header = 'Local date,Reporting timezone,Estimated visitors (daily),Page views';
        $csv = [$comparison ? 'Period,' . $header : $header];
        $ranges = [[$daily, $period->dates(), $comparison ? 'Selected,' : '']];
        if ($comparison) {
            $ranges[] = [$previous, $period->dates(true), 'Previous,'];
        }
        foreach ($ranges as [$rows, $dates, $prefix]) {
            if (!is_array($rows) || !array_is_list($rows) || count($rows) !== $period->days) {
                return null;
            }
            foreach ($rows as $index => $row) {
                if (!is_array($row) || ($row['date'] ?? null) !== $dates[$index]
                    || !array_key_exists('visitors', $row) || ($row['visitors'] !== null && !is_int($row['visitors']))
                    || !is_int($row['views'] ?? null)) {
                    return null;
                }
                $csv[] = $prefix . implode(',', [$dates[$index], $period->timezone, $row['visitors'] ?? '', $row['views']]);
            }
        }
        return implode("\r\n", $csv) . "\r\n";
    }

    private static function sourceZone(mixed $configured): ?string
    {
        return StatisticsPeriod::allowsTimezone($configured) ? $configured : null;
    }

}
