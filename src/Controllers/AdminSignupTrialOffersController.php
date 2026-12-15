<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\PlatformSuperAdmin;
use App\Services\SignupTrialOffers;
use RuntimeException;

final class AdminSignupTrialOffersController
{
    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response
    {
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null) return $this->denied();
        if ($request->input('view') === 'enrollments') {
            return (new AdminTrialEnrollmentsController($this->app))->index($request);
        }
        try {
            $offers = (new SignupTrialOffers($this->app))->adminOffers();
            return $this->app->render('admin/trial-offers', compact('offers'))->withHeaders(['Cache-Control'=>'private, no-store']);
        } catch (\Throwable) {
            return new Response('Trial offer configuration is unavailable. Check that its migration has been applied.', 503, ['Cache-Control'=>'private, no-store']);
        }
    }

    public function save(Request $request): Response
    {
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null) return $this->denied();
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) return new Response('Invalid session token.', 403, ['Cache-Control'=>'private, no-store']);
        $id = PlatformSuperAdmin::id($request->route('id'));
        $revision = $request->bodyInput('revision');
        $enabled = $request->bodyInput('enabled');
        if ($id === null || !is_string($revision) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $revision) !== 1
            || filter_var($revision, FILTER_VALIDATE_INT) === false || !in_array($enabled, [null, '1'], true)) {
            return new Response('Reload the trial offer before saving.', 422, ['Cache-Control'=>'private, no-store']);
        }
        try {
            (new SignupTrialOffers($this->app))->save($id, $request->bodyInput('trial_days'), $enabled === '1', (int) $revision);
            FlashMessages::add('success', 'Trial offer configuration saved. Customer trial enrollment is not activated by this change.');
        } catch (\PDOException) {
            FlashMessages::add('danger', 'The trial offer could not be confirmed. Reload configuration before trying again.');
        } catch (RuntimeException $error) {
            FlashMessages::add('danger', $error->getMessage());
        }
        return new Response('', 303, ['Location'=>'/admin/trial-offers', 'Cache-Control'=>'private, no-store']);
    }

    private function denied(): Response
    {
        return new Response('Direct Super admin access required.', 403, ['Cache-Control'=>'private, no-store']);
    }
}
