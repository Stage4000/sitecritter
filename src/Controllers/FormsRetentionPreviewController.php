<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\FormsRetentionPreview;
use App\Services\PlatformSuperAdmin;
use DateTimeImmutable;
use DomainException;
use Throwable;

/** @psalm-api Resolved by the Forms router. */
final class FormsRetentionPreviewController
{
    /** @var array<string,string> */
    private const PRIVATE_HEADERS = [
        'Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer',
        'X-Content-Type-Options'=>'nosniff','X-Robots-Tag'=>'noindex, nofollow',
    ];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered private Forms retention preview route. */
    public function show(Request $request): Response
    {
        try {
            $auth = $this->app->auth();
            $user = $auth->refreshUser();
            if ($user === null) { return $this->app->redirect('/login')->withHeaders(self::PRIVATE_HEADERS); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin',$roles,true)) { return $this->app->redirect('/admin')->withHeaders(self::PRIVATE_HEADERS); }
            if (!in_array('customer',$roles,true) || !PlatformSuperAdmin::isDirectSession() || $auth->inCustomerSupport()) {
                throw new DomainException();
            }
            $service = filter_var($request->route('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $customer = filter_var($user['customer_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $actor = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($service === false || $customer === false || $actor === false) { throw new DomainException(); }
            $cutoff = null;
            $notice = null;
            $now = new DateTimeImmutable('now');
            try { $cutoff = FormsRetentionPreview::cutoff($request->input('before'),$now); }
            catch (DomainException $error) { $notice = $error->getMessage(); }
            $counts = FormsRetentionPreview::inspect($this->app->db()->pdo(),$service,$customer,$actor,$cutoff);
            return $this->app->render('customer/forms-retention-preview',[
                'serviceId'=>$service,'cutoff'=>$cutoff,'counts'=>$counts,'notice'=>$notice,
                'historyThrough'=>FormsRetentionPreview::historyThrough($cutoff),
                'dateShortcuts'=>FormsRetentionPreview::dateShortcuts($now),
            ],$notice === null ? 200 : 422)->withHeaders(self::PRIVATE_HEADERS);
        } catch (DomainException) {
            return $this->app->render('customer/messages-unavailable',[],404)->withHeaders(self::PRIVATE_HEADERS);
        } catch (Throwable) {
            return $this->app->render('customer/messages-unavailable',[],503)->withHeaders(self::PRIVATE_HEADERS);
        }
    }
}
