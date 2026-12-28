<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialOfferUnavailable;
use App\Services\SignupTrialTerms;
use App\Services\TrialProgress;
use App\Services\TrialProvisioning;
use PDO;
use RuntimeException;

final class SignupTrialController
{
    public function __construct(private readonly Application $app) {}

    public function show(Request $request): Response { return $this->handle($request, false)->withHeaders($this->headers()); }
    public function accept(Request $request): Response { return $this->handle($request, true)->withHeaders($this->headers()); }
    public function cancel(Request $request): Response { return $this->handle($request, true, true)->withHeaders($this->headers()); }
    public function provision(Request $request): Response { return $this->handle($request, true, false, true)->withHeaders($this->headers()); }

    private function handle(Request $request, bool $saving, bool $canceling = false, bool $provisioning = false): Response
    {
        if ($this->app->config('billing.signup_trials_enabled', false) !== true) { return new Response('Not found.',404); }
        if (!PlatformSuperAdmin::isDirectSession() || $this->app->auth()->inCustomerSupport()) {
            return new Response('Sign in directly with your customer account to review trial terms.',403);
        }
        try {
            $user=$this->app->auth()->refreshUser();
            if ($user === null) { return $this->app->redirect('/login'); }
            $customer=PlatformSuperAdmin::id($user['customer_id'] ?? null);
            $actor=PlatformSuperAdmin::id($user['id'] ?? null);
            if ($customer === null || $actor === null || !in_array('customer',$user['roles'],true) || in_array('admin',$user['roles'],true)) {
                return new Response('A direct customer account is required.',403);
            }
            $pdo=$this->app->db()->pdo();
            $account=$pdo->prepare("SELECT id FROM customers WHERE id=? AND status='active'");$account->execute([$customer]);
            if ($account->fetchColumn() === false) { return new Response('Customer account access is unavailable.',403); }
            $planId=PlatformSuperAdmin::id($request->route('id'));
            if ($planId === null) { return new Response('Not found.',404); }
            $identity=$actor.':'.$customer;
            if ($saving) {
                $token=$request->bodyInput('_csrf');
                if (!is_string($token) || !verify_csrf($token)) { return $this->reviewAgain('Your session token is invalid. Open the trial terms again.',$planId,403); }
                if ($request->bodyInput('trial_identity') !== $identity) { return $this->reviewAgain('This trial form belongs to a different account. Open a new review.',$planId,403); }
                try {
                    if ($provisioning) {
                        if ($request->bodyInput('request_setup') !== '1') { throw new RuntimeException('Confirm website setup explicitly.'); }
                        (new TrialProvisioning($this->app))->queue($customer,$planId,$actor,$request->bodyInput('terms_sha256'));
                    } elseif ($canceling) {
                        (new SignupTrialEnrollment($this->app))->cancel($customer,$planId,$actor,
                            $request->bodyInput('cancel_trial'),$request->bodyInput('terms_sha256'));
                    } else { (new SignupTrialEnrollment($this->app))->start($customer,$planId,$actor,
                        $request->bodyInput('accept_paid_conversion'),$request->bodyInput('terms_sha256'));
                    }
                    return $this->app->redirect('/trials/'.$planId,303);
                } catch (SignupTrialOfferUnavailable) {
                    return $this->app->render('customer/signup-trial', ['unavailable' => true], 409);
                } catch (\PDOException) {
                    return $this->reviewAgain('The trial change could not be verified. Check its recorded state before retrying.',$planId,503);
                } catch (RuntimeException) {
                    if ($provisioning) { return $this->reviewAgain('Website setup could not be confirmed. Reload the recorded setup status before trying again. The accepted trial dates still apply.',$planId,409); }
                    if ($canceling) { return $this->reviewAgain('Cancellation was not recorded. Review the current trial status and any invoice before trying again.',$planId,409); }
                    return $this->reviewAgain('Trial terms or eligibility changed, or acceptance is incomplete. Review the current terms and explicitly accept them again.',$planId,409);
                }
            }
            try { $view=(new TrialProgress($this->app))->read($customer,$planId,$actor,$request->input('before_event')); }
            catch (RuntimeException) { return $this->reviewAgain('Trial status or history changed. Open the original recorded trial and review its current status.',$planId,409); }
            if ($view !== null) {
                return $this->app->render('customer/signup-trial',$view+['identity'=>$identity,'planId'=>$planId]);
            }
            $existing=$pdo->prepare('SELECT id FROM services WHERE customer_id=? LIMIT 1');$existing->execute([$customer]);
            if ($existing->fetchColumn() !== false) { return new Response('Signup trials are available before your first service. View your dashboard for existing services.',409); }
            $offer=$pdo->prepare('SELECT pl.*, pl.is_active AS plan_active,p.is_active AS product_active,
                p.name AS product_name,p.service_type,t.trial_days,t.revision FROM plans pl
                JOIN products p ON p.id=pl.product_id JOIN signup_trial_offers t ON t.plan_id=pl.id
                WHERE pl.id=? AND t.enabled=1');
            $offer->execute([$planId]);$plan=$offer->fetch(PDO::FETCH_ASSOC);
            if (!is_array($plan) || !(new \App\Services\RawHostingPurchasePolicy($this->app))->allowsTrialOffer($plan)) {
                return $this->app->render('customer/signup-trial', ['unavailable' => true], 404);
            }
            try { $terms=SignupTrialTerms::fromPlan($plan,(int)$plan['trial_days'],(int)$plan['revision'])->snapshot(); }
            catch (RuntimeException) {
                return $this->app->render('customer/signup-trial', ['unavailable' => true], 404);
            }
            return $this->app->render('customer/signup-trial',compact('terms','identity','planId'));
        } catch (\Throwable) { return new Response('Trial information could not be loaded. Please reload before continuing.',503); }
    }

    private function reviewAgain(string $message,int $planId,int $status): Response
    {
        return new Response('<p>'.e($message).'</p><p><a href="/trials/'.$planId.'">Review trial terms and recorded state</a></p>',
            $status,['Content-Type'=>'text/html; charset=utf-8']);
    }

    /** @return array<string,string> */
    private function headers(): array
    {
        return ['Cache-Control'=>'private, no-store, max-age=0','Referrer-Policy'=>'no-referrer','X-Robots-Tag'=>'noindex'];
    }
}
