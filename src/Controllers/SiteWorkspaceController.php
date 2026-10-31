<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use RuntimeException;

final class SiteWorkspaceController
{
    public function __construct(private readonly Application $app) {}

    public function messages(Request $request): Response { return $this->show($request, false); }
    public function message(Request $request): Response { return $this->show($request, true); }

    private function show(Request $request, bool $detail): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) { return $this->app->redirect('/login'); }
        if ($this->app->auth()->hasRole('admin')) { return $this->app->redirect('/admin'); }
        try {
            $serviceId = $this->positiveId($request->route('id'));
            $cursor = $request->input('before');
            $before = $cursor === null || $cursor === '' ? null : $this->positiveId($cursor);
            $context = $this->app->forms()->workspace((int)($user['customer_id'] ?? 0), $serviceId, $before,
                $detail ? $this->positiveId($request->route('submissionId')) : null);
        } catch (RuntimeException $error) {
            return $this->app->render('customer/messages-unavailable', [], 404);
        }
        return $this->app->render($detail ? 'customer/message-detail' : 'customer/messages-index', $context);
    }

    private function positiveId(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string)$value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false) {
            throw new RuntimeException('Invalid message link.');
        }
        return (int)$value;
    }
}
