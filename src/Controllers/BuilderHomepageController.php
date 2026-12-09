<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderHomepageDrafts;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use DomainException;
use PDOException;
use RuntimeException;

final class BuilderHomepageController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered as a customer Builder POST action. */
    public function store(Request $request): Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) { return $this->app->redirect('/login'); }
        $real = $this->app->auth()->refreshRealUser();
        $roles = $user['roles'] ?? null;
        $realRoles = $real['roles'] ?? null;
        $customer = self::positive($user['customer_id'] ?? null);
        $actor = self::positive($user['id'] ?? null);
        $service = self::positive($request->route('id'));
        if (!is_array($roles) || !in_array('customer',$roles,true) || in_array('admin',$roles,true)
            || !is_array($realRoles) || !in_array('customer',$realRoles,true) || in_array('admin',$realRoles,true)
            || $customer === null || $actor === null || $service === null
            || self::positive($real['id'] ?? null) !== $actor || self::positive($real['customer_id'] ?? null) !== $customer) {
            return new Response('Website unavailable.',404,['Cache-Control'=>'private, no-store']);
        }
        $back = '/services/' . $service . '/builder';
        $token = $request->bodyInput('_csrf');
        $home = self::selection($request->bodyInput('home'));
        $target = self::selection($request->bodyInput('target'));
        $address = $request->bodyInput('old_address');
        if (!is_string($token) || !CsrfToken::verify($token) || $request->bodyInput('confirm') !== '1') {
            FlashMessages::add('warning','The homepage was not changed. Reopen Builder and confirm the saved draft change.');
            return $this->app->redirect($back . '#builder-pages-heading');
        }
        if ($home === null || $target === null || !is_string($address)) {
            FlashMessages::add('warning','Choose the listed pages and type a new address for the current homepage.');
            return $this->app->redirect($back . '#builder-pages-heading');
        }
        try {
            (new BuilderHomepageDrafts($this->app))->switchDraftHomepage($customer,$service,$actor,$home[0],$home[1],$target[0],$target[1],$address);
        } catch (PDOException) {
            FlashMessages::add('warning','The homepage change could not be confirmed. Reopen Builder and check what is saved before retrying.');
            return $this->app->redirect($back . '#builder-pages-heading');
        } catch (RuntimeException|DomainException $error) {
            FlashMessages::add('warning',$error->getMessage());
            return $this->app->redirect($back . '#builder-pages-heading');
        }

        FlashMessages::add('success','Homepage changed in the saved drafts only. Review links and decide whether any redirects are needed before publishing.');
        return $this->app->redirect($back . '#link-review');
    }

    private static function positive(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) { return null; }
        $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $id === false ? null : $id;
    }

    /** @return array{int,int}|null */
    private static function selection(mixed $value): ?array
    {
        if (!is_string($value) || preg_match('/\A([1-9][0-9]{0,18}):([1-9][0-9]{0,18})\z/D',$value,$parts) !== 1) { return null; }
        $page = self::positive($parts[1]);
        $revision = self::positive($parts[2]);
        return $page === null || $revision === null ? null : [$page,$revision];
    }
}
