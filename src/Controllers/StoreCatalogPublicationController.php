<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\StoreCatalogPublicationConflict;
use App\Services\StoreCatalogPublicationMedia;
use App\Services\StoreCatalogPublicationService;
use App\Services\StoreCatalogPublicationValidation;
use App\Services\StoreCatalogUrls;
use App\Services\StoreCatalogRenderer;
use App\Services\StoreCatalogQuery;
use App\Services\PlatformSuperAdmin;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class StoreCatalogPublicationController
{
    private const HEADERS = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Robots-Tag'=>'noindex, nofollow'];

    public function __construct(private readonly Application $app) {}

    public function workspace(Request $request): Response
    {
        try { $scope = $this->scope($request); }
        catch (DomainException|InvalidArgumentException $error) { return $this->unavailable($error->getCode()===403?403:404); }
        catch (Throwable) { return $this->unavailable(503); }
        $service = new StoreCatalogPublicationService($this->app);
        if ($request->method() === 'GET' && $request->input('for') === 'builder-link') {
            return $this->builderLink($scope, $service);
        }
        if ($request->method() === 'GET' && $request->input('for') === 'builder-destinations') {
            return $this->builderDestinations($scope, $service);
        }
        $selected = [];
        $search = '';
        $before = null;
        $expected = 0;
        $notice = '';
        try {
            $post = $request->method() === 'POST';
            $input = fn (string $name): mixed => $post ? $request->bodyInput($name) : $request->input($name);
            if ($post) {
                $token = $request->bodyInput('_csrf');
                if (!is_string($token) || !CsrfToken::verify($token)) { return $this->unavailable(403); }
            }
            $search = $this->search($input('q'));
            $before = $this->optionalId($input('before'));
            $selected = $this->ids($input('selected'));
            $action = $post ? $this->publicationAction($request->bodyInput('action')) : null;
            if ($post && $action === 'withdraw') {
                $service->withdraw(...[...$scope, $this->revision($input('expected_revision')), $input('confirm_withdraw') === '1']);
                FlashMessages::add('success', 'Public catalog withdrawn. The saved private Store is unchanged.');
                return $this->redirect($scope[1]);
            }
            if ($post && in_array($action, ['browse', 'older', 'newest', 'review'], true)) {
                $visible = $this->ids($input('visible'));
                $checked = $this->ids($input('checked'));
                $remove = $this->ids($input('remove'));
                if (array_diff($checked, $visible) !== [] || array_diff($remove, $selected) !== []) { throw new InvalidArgumentException(); }
                $merged = array_values(array_diff(array_unique([...array_diff($selected, $visible), ...$checked]), $remove));
                sort($merged, SORT_NUMERIC);
                if (count($merged) > 50) {
                    $notice = 'Choose up to 50 products. The latest page choices were not applied; your previous selection is retained.';
                    $action = 'selection_limit';
                } else { $selected = $merged; }
                if ($action === 'older') { $before = $this->optionalId($input('next_before')); }
                elseif (in_array($action, ['browse', 'newest'], true)) { $before = null; }
            }
            if ($post && $action === 'clear') { $selected = []; }
            $context = $service->workspace(...[...$scope, $search, $before, $selected === [] && !$post && $input('selected') === null ? null : $selected]);
            $selected = array_values(array_map(static fn (array $entry): int => (int) $entry['id'], $context['selection']));
            $expected = $post ? $this->revision($input('expected_revision')) : (int) ($context['publication']['revision'] ?? 0);
            if ($post && $action === 'publish') {
                $fingerprint = $this->fingerprint($input('fingerprint'));
                $service->publish(...[...$scope, $selected, $expected, $fingerprint, $input('confirm_publish') === '1']);
                FlashMessages::add('success', 'Public catalog published. Later private edits stay private until you publish a new copy.');
                return $this->redirect($scope[1]);
            }
            if ($post && $action === 'review') {
                $review = $service->review(...[...$scope, $selected, $expected]);
                return $this->reviewPage($review, $search, $before);
            }
            if (!$post && $input('review') === '1') {
                $expected = $this->revision($input('expected_revision'));
                $review = $service->reviewRead(...[...$scope, $selected, $expected]);
                if (!hash_equals($review['fingerprint'], $this->fingerprint($input('fingerprint')))) { throw new StoreCatalogPublicationConflict(); }
                return $this->reviewPage($review, $search, $before);
            }
            return $this->chooser($context, $selected, $expected, $search, $before, $notice, false, $notice === '' ? 200 : 422);
        } catch (DomainException $error) { return $this->unavailable($error->getCode()===403?403:404); }
        catch (Throwable $error) {
            $invalid = $error instanceof InvalidArgumentException;
            $conflict = $error instanceof StoreCatalogPublicationConflict;
            $status = $invalid ? 422 : ($conflict ? 409 : 503);
            $message = $error instanceof StoreCatalogPublicationValidation ? $error->getMessage() : ($invalid ? 'Check your selection and confirm the intended action. Choose between 1 and 50 eligible products before reviewing.'
                : ($conflict ? 'This publication or its source catalog changed. Your selection is retained. Open a fresh selection copy and review the current content before publishing.'
                    : 'The outcome could not be confirmed. Your selection is retained. Compare a fresh saved copy before trying another publication action.'));
            try {
                $context = $service->workspace(...[...$scope, $search, $before, $selected]);
                return $this->chooser($context, $selected, $expected, $search, $before, $message, !$invalid, $status);
            } catch (DomainException $error) { return $this->unavailable($error->getCode()===403?403:404); }
            catch (Throwable) { return $this->unavailable($status); }
        }
    }

    /** @param array{int,int,int} $scope */
    private function builderDestinations(array $scope, StoreCatalogPublicationService $service): Response
    {
        try {
            $catalog = $service->approvedCatalogForBuilder(...$scope);
            return new Response(json_encode([
                'service' => (string) $scope[1],
                'catalog' => $catalog,
            ], JSON_THROW_ON_ERROR), 200, self::HEADERS + [
                'Content-Type' => 'application/json; charset=utf-8',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (DomainException $error) { return $this->unavailable($error->getCode() === 403 ? 403 : 404); }
        catch (Throwable) { return $this->unavailable(503); }
    }

    /** @param array{int,int,int} $scope */
    private function builderLink(array $scope, StoreCatalogPublicationService $service): Response
    {
        try {
            // All addresses, prices and titles must come from one approved revision.
            $catalog = $service->approvedCatalogForBuilder(...$scope);
            return $this->app->render('customer/builder-public-store-link', [
                'storePublicationPath' => $this->path($scope[1]),
                'approvedCatalog' => $catalog,
            ])->withHeaders(self::HEADERS + ['X-Content-Type-Options'=>'nosniff']);
        } catch (DomainException $error) { return $this->unavailable($error->getCode()===403?403:404); }
        catch (Throwable) { return $this->unavailable(503); }
    }

    public function preview(Request $request): Response
    {
        try {
            [$scope,$ids,$revision,$fingerprint,$reviewQuery]=$this->previewContext($request);
            $review=(new StoreCatalogPublicationService($this->app))->reviewRead(...[...$scope,$ids,$revision]);
            if(!hash_equals($review['fingerprint'],$fingerprint)) {throw new StoreCatalogPublicationConflict();}
            $kind=$request->input('screen')??'index';
            if(!is_string($kind)||!in_array($kind,['index','product'],true)) {throw new DomainException();}
            $id=$kind==='index'?null:$this->id($request->input('item'));
            $query=StoreCatalogQuery::normalize($request->input('q'),$request->input('page'),$request->input('sort'));
            $base=$this->path($scope[1]);
            $link=static function(string $page,?int $item=null,array $search=[])use($base,$reviewQuery):string {
                $search=StoreCatalogQuery::normalize($search['q']??null,$search['page']??null,$search['sort']??null);
                if($search['sort']==='catalog') {unset($search['sort']);}
                return $base.'/preview?'.http_build_query($reviewQuery+['screen'=>$page]+($item===null?[]:['item'=>$item])+$search,'','&',PHP_QUERY_RFC3986);
            };
            $photoLink=static fn(array $photo):string=>self::reviewPhotoUrl($base,$photo,$reviewQuery);
            $backQuery=['selected'=>$ids,'expected_revision'=>$revision,'fingerprint'=>$fingerprint,'review'=>'1','q'=>$reviewQuery['selection_q']];
            if(isset($reviewQuery['selection_before'])) {$backQuery['before']=$reviewQuery['selection_before'];}
            $preview=['backUrl'=>$base.'?'.http_build_query($backQuery,'','&',PHP_QUERY_RFC3986),
                'searchAction'=>$base.'/preview','searchHidden'=>$reviewQuery+['screen'=>'index']];
            $html=(new StoreCatalogRenderer())->render($review['snapshot'],$link,$photoLink,$kind,$id,$query,$preview);
            return new Response($html,200,self::HEADERS+['Content-Type'=>'text/html; charset=utf-8']);
        } catch(DomainException|InvalidArgumentException $error) {return $this->unavailable($error->getCode()===403?403:404);}
        catch(StoreCatalogPublicationConflict) {return $this->unavailable(409);}
        catch(Throwable) {return $this->unavailable(503);}
    }

    public function previewMedia(Request $request): Response
    {
        $headers=self::HEADERS+['Content-Security-Policy'=>"default-src 'none'; sandbox",
            'X-Content-Type-Options'=>'nosniff', 'Cross-Origin-Resource-Policy'=>'same-origin'];
        if(!in_array($request->method(),['GET','HEAD'],true)) {return new Response('',405,$headers+['Allow'=>'GET, HEAD','Content-Length'=>'0']);}
        try {
            [$scope,$ids,$revision,$fingerprint]=$this->previewContext($request);
            $parts=StoreCatalogUrls::mediaParts($request->route('mediaFilename'));
            $sha=$parts['sha256'];$extension=$parts['extension'];
            $media=(new StoreCatalogPublicationService($this->app))->reviewMedia(...[...$scope,$ids,$revision,$fingerprint,$sha,$extension]);
            $mime=StoreCatalogPublicationMedia::mime($extension);
            if($media===null || $mime===null || $media['mime']!==$mime) {throw new DomainException();}
            return new Response($request->method()==='HEAD'?'':$media['bytes'],200,
                $headers+['Content-Type'=>$mime,'Content-Length'=>(string)strlen($media['bytes'])]);
        } catch(DomainException|InvalidArgumentException $error) {$status=$error->getCode()===403?403:404;}
        catch(StoreCatalogPublicationConflict) {$status=409;}
        catch(Throwable) {$status=503;}
        return new Response('',$status,$headers+['Content-Length'=>'0']);
    }

    /** @return array{array{int,int,int},list<int>,int,string,array{selected:list<int>,expected_revision:int,fingerprint:string,selection_q:string,selection_before?:int}} */
    private function previewContext(Request $request): array
    {
        $scope=$this->scope($request);$ids=$this->ids($request->input('selected'));
        $revision=$this->revision($request->input('expected_revision'));
        $fingerprint=$this->fingerprint($request->input('fingerprint'));
        $query=['selected'=>$ids,'expected_revision'=>$revision,'fingerprint'=>$fingerprint,
            'selection_q'=>$this->search($request->input('selection_q'))];
        $before=$this->optionalId($request->input('selection_before'));
        if($before!==null) {$query['selection_before']=$before;}
        return [$scope,$ids,$revision,$fingerprint,$query];
    }

    /** @return array{int,int,int} */
    private function scope(Request $request): array
    {
        $user = $this->app->auth()->refreshUser();
        $roles = (array) ($user['roles'] ?? []);
        if (!in_array('customer', $roles, true) || array_intersect(['admin', 'support', 'support_agent'], $roles) !== [] || !PlatformSuperAdmin::isDirectSession()) { throw new DomainException('', 403); }
        return [$this->id($user['customer_id'] ?? null), $this->id($request->route('id')), $this->id($user['id'] ?? null)];
    }

    /**
     * @param array<mixed> $context
     * @param list<int> $selected
     */
    private function chooser(array $context, array $selected, int $expected, string $search, ?int $before, string $notice, bool $paused, int $status): Response
    {
        $base = $this->path((int) $context['service']['id']);
        $publication = $context['publication'];
        return $this->app->render('customer/store-catalog-publication', self::namedViewData($context) + [
            'workspaceSection'=>'products', 'workspaceProductsIndex'=>false, 'selectedIds'=>$selected, 'expectedRevision'=>$expected,
            'publicationPath'=>$base, 'publicUrl'=>$publication === null ? null : StoreCatalogUrls::publicUrl($this->app->config('url'), $publication['key']),
            'search'=>$search, 'before'=>$before, 'notice'=>$notice, 'publicationPaused'=>$paused,
            'freshSelectionUrl'=>$base . '?' . http_build_query(['selected'=>$selected, 'q'=>$search] + ($before === null ? [] : ['before'=>$before]), '', '&', PHP_QUERY_RFC3986),
        ], $status)->withHeaders(self::HEADERS);
    }

    /** @param array<mixed> $review */
    private function reviewPage(array $review, string $search, ?int $before): Response
    {
        $base = $this->path((int) $review['service']['id']);
        $query=['selected'=>$review['ids'],'expected_revision'=>$review['expectedRevision'],'fingerprint'=>$review['fingerprint'],'selection_q'=>$search];
        if($before!==null) {$query['selection_before']=$before;}
        $photoLink=static fn(array $photo):string=>self::reviewPhotoUrl($base,$photo,$query);
        return $this->app->render('customer/store-catalog-publication-review',self::namedViewData($review)+[
            'workspaceSection'=>'products','workspaceProductsIndex'=>false,'publicationPath'=>$base,
            'search'=>$search,'before'=>$before,
            'publicUrl'=>StoreCatalogUrls::publicUrl($this->app->config('url'),$review['publication']['key']),
            'previewUrl'=>$base.'/preview?'.http_build_query($query,'','&',PHP_QUERY_RFC3986),
            'reviewPhotoUrl'=>$photoLink,
            'selectionUrl'=>$base.'?'.http_build_query(['selected'=>$review['ids'],'q'=>$search]+($before===null?[]:['before'=>$before]),'','&',PHP_QUERY_RFC3986),
        ])->withHeaders(self::HEADERS);
    }

    /**
     * @param array<mixed> $data
     * @return array<string,mixed>
     */
    private static function namedViewData(array $data): array
    {
        $keys = array_map(static function (int|string $key): string {
            if (!is_string($key)) {
                throw new InvalidArgumentException('The saved catalog review is unavailable.');
            }
            return $key;
        }, array_keys($data));
        return array_combine($keys, $data);
    }

    private function publicationAction(mixed $action): string
    {
        if (!is_string($action) || !in_array($action, ['browse', 'older', 'newest', 'clear', 'review', 'publish', 'withdraw'], true)) {
            throw new InvalidArgumentException();
        }
        return $action;
    }

    /**
     * @param array<mixed> $photo
     * @param array<mixed> $query
     */
    private static function reviewPhotoUrl(string $base, array $photo, array $query): string
    {
        $digest = $photo['sha256'] ?? null;
        $extension = $photo['extension'] ?? null;
        if (!is_string($digest) || !is_string($extension)) {
            throw new InvalidArgumentException('The catalog photo address is unavailable.');
        }
        $checked = StoreCatalogUrls::mediaParts($digest . '.' . $extension);
        return $base . '/preview/media/' . $checked['sha256'] . '.' . $checked['extension'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @return list<int> */
    private function ids(mixed $input): array
    {
        if ($input === null) { return []; }
        if (!is_array($input) || !array_is_list($input) || count($input) > 50) { throw new InvalidArgumentException(); }
        $ids = [];
        foreach ($input as $value) { $ids[] = $this->id($value); }
        if (count(array_unique($ids)) !== count($ids)) { throw new InvalidArgumentException(); }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false) { throw new InvalidArgumentException(); }
        return (int) $value;
    }

    private function revision(mixed $value): int
    {
        if ($value === 0 || $value === '0') { return 0; }
        return $this->id($value);
    }

    private function optionalId(mixed $value): ?int { return $value === null || $value === '' ? null : $this->id($value); }
    private function search(mixed $value): string
    {
        if ($value === null) { return ''; }
        if (!is_string($value) || strlen($value) > 480 || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 120) { throw new InvalidArgumentException(); }
        return trim($value);
    }
    private function fingerprint(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[a-f0-9]{64}\z/D', $value) !== 1) { throw new InvalidArgumentException(); }
        return $value;
    }
    private function path(int $service): string { return '/services/' . $service . '/store/publication'; }
    private function redirect(int $service): Response { return new Response('', 303, self::HEADERS + ['Location'=>$this->path($service)]); }
    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/store-catalog-publication-unavailable', ['catalogStatus'=>$status], $status)->withHeaders(self::HEADERS);
    }
}
