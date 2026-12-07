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
use DateTimeImmutable;
use DomainException;
use PDO;

final class StatisticsController
{
    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $this->app->redirect('/login'); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin'); }
            if (!in_array('customer', $roles, true)) { throw new DomainException(); }
            $service = filter_var($request->route('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $customer = (int) ($user['customer_id'] ?? 0);
            if ($service === false || $customer < 1) { throw new DomainException(); }
            $query = $this->app->db()->pdo()->prepare("SELECT s.id,s.name,s.service_type,p.builder_enabled,w.builder_enrolled,w.id AS website_id,w.name AS website_name FROM services s LEFT JOIN websites w ON w.service_id=s.id LEFT JOIN plans p ON p.id=s.plan_id WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting' LIMIT 1");
            $query->execute(['service'=>$service,'customer'=>$customer]);
            $site = $query->fetch(PDO::FETCH_ASSOC);
            if (!$site) { throw new DomainException(); }
        } catch (DomainException) {
            return $this->app->render('customer/statistics-error', ['status'=>404], 404);
        } catch (\Throwable) {
            return $this->app->render('customer/statistics-error', ['status'=>503], 503);
        }
        $notice = ''; $status = 200;
        $now = new DateTimeImmutable('now');
        try { $period = new StatisticsPeriod($request->all(), $now); }
        catch (DomainException $error) { $period = new StatisticsPeriod([], $now); $notice = $error->getMessage() . ' Showing the default last 7 completed days in UTC.'; $status = 422; }
        $report = StatisticsAggregate::unavailable($period);
        // Server-side service pin. This route never writes statistics or chooses a source from user input.
        if ($status === 200 && $this->app->config('statistics_pilot_service', 0) === $service) {
            try {
                $report = StatisticsSavedDays::report($this->app->db()->pdo(), $service, $customer, (int) $site['website_id'], $period, $now);
            } catch (\Throwable) {
                $report = StatisticsSavedDays::emptyReport($period, 'savedDaysError');
                $status = 503;
            }
        }
        return $this->app->render('customer/statistics', ['site'=>$site, 'service'=>$site, 'workspaceSection'=>'statistics',
            'workspaceHasSiteRecord'=>$site['website_id'] !== null,
            'canEdit'=>BuilderEnrollmentPolicy::allows($site + ['website'=>['builder_enrolled'=>$site['builder_enrolled']]]), 'period'=>$period,
            'report'=>$report, 'notice'=>$notice], $status)
            ->withHeaders(['Cache-Control'=>'private, no-store']);
    }
}
