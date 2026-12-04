<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/OperatorAlertQueueFixture.php';

/** @return array{routes:array<string,array{html:string,view:string,role:string}>,states:array<string,array{html:string,view:string,role:string}>} */
function screenshot_operator_alert_screens(): array
{
    $fixture = new Tests\Support\OperatorAlertQueueFixture();
    try {
        $render = static function (string $path, int $status = 200) use ($fixture): string {
            [$actual, , $html] = $fixture->dispatch('GET', $path);
            if ($actual !== $status || strlen($html) < 100) {
                throw new RuntimeException('The synthetic operator alert route did not render its expected response.');
            }
            return $html;
        };
        $routes = [
            '/admin/alerts' => ['html' => $render('/admin/alerts'), 'view' => 'admin/operator-alerts', 'role' => 'admin'],
            '/admin/alerts/{id}' => ['html' => $render('/admin/alerts/100'), 'view' => 'admin/operator-alert', 'role' => 'admin'],
        ];
        $unavailable = $render('/admin/alerts/999999', 404);
        $service = $fixture->service();
        $current = $service->detail(1, 100)['alert'];
        $service->act(1, 100, 'acknowledge', $current['revision'], $current['fingerprint'], null, false);
        $current = $service->detail(1, 100)['alert'];
        $service->act(1, 100, 'resolve', $current['revision'], $current['fingerprint'], 'fixed', true);
        return ['routes' => $routes, 'states' => [
            'unavailable' => ['html' => $unavailable, 'view' => 'admin/operator-alert-unavailable', 'role' => 'admin'],
            'resolved' => ['html' => $render('/admin/alerts/100'), 'view' => 'admin/operator-alert', 'role' => 'admin'],
        ]];
    } finally {
        $fixture->close();
    }
}
