<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BlogApprovalInbox;
use App\Services\BlogApprovalQuery;
use App\Services\BlogApprovalQueryRejected;
use App\Services\PlatformSuperAdmin;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class BlogApprovalsController
{
    public function __construct(private readonly Application $app, private readonly ?DateTimeImmutable $clock = null) {}

    public function index(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) return $this->app->redirect('/login')->withHeaders(['Cache-Control'=>'private, no-store']);
            $roles = (array)($user['roles'] ?? []);
            if (in_array('admin',$roles,true)) return $this->app->redirect('/admin')->withHeaders(['Cache-Control'=>'private, no-store']);
            $actor = PlatformSuperAdmin::id($user['id'] ?? null);
            $customer = PlatformSuperAdmin::id($user['customer_id'] ?? null);
            $service = PlatformSuperAdmin::id($request->route('id'));
            if (!in_array('customer',$roles,true) || $actor===null || $customer===null || $service===null) throw new DomainException('Approvals unavailable.');
            $notice = '';
            $status = 200;
            try { $query = BlogApprovalQuery::fromInput($request->only(['state','q','topic','after'])); }
            catch (BlogApprovalQueryRejected $error) {
                $query = BlogApprovalQuery::fromInput([]);
                $notice = $error->reason->value . ' Showing the first page of recorded approvals so you can choose again.';
                $status = 422;
            }
            $data = (new BlogApprovalInbox($this->app))->overview($customer,$service,$query,
                $this->clock ?? new DateTimeImmutable('now',new DateTimeZone('UTC')));
            $fresh = $this->app->auth()->refreshUser();
            if (!$fresh || PlatformSuperAdmin::id($fresh['id'] ?? null)!==$actor
                || PlatformSuperAdmin::id($fresh['customer_id'] ?? null)!==$customer
                || !in_array('customer',(array)($fresh['roles'] ?? []),true)
                || in_array('admin',(array)($fresh['roles'] ?? []),true)) throw new DomainException('Account changed.');
            return $this->app->render('customer/article-preview', [
                'canEdit' => $data['canEdit'],
                'service' => $data['service'],
                'website' => $data['website'],
                'counts' => $data['counts'],
                'dueCount' => $data['dueCount'],
                'total' => $data['total'],
                'entries' => $data['entries'],
                'nextAfter' => $data['nextAfter'],
                'approvalInboxMode' => true,
                'query' => $query,
                'notice' => $notice,
                'workspaceSection' => 'articles',
                'workspaceArticleIndex' => false,
                'message' => null,
            ], $status)
                ->withHeaders(['Cache-Control'=>'private, no-store']);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (\Throwable) {
            return $this->unavailable(503);
        }
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/articles-unavailable',['responseStatus'=>$status],$status)
            ->withHeaders(['Cache-Control'=>'private, no-store']);
    }
}
