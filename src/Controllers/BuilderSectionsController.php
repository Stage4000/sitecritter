<?php

declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Support\CsrfToken;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderAuthoredCatalog;
use App\Services\BuilderBlockStack;
use App\Services\BuilderFooterEdit;
use App\Services\BuilderPageHistory;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderSavedPhotos;
use App\Services\BuilderSavedText;
use App\Services\BuilderReleasePreview;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteStyles;
use App\Services\BuilderSettingsAccessChanged;
use App\Services\BuilderSiteHeader;
use App\Services\BuilderSectionLibrary;
use App\Services\BuilderSectionAccessChanged;
use App\Services\BuilderSectionConflict;
use App\Services\BuilderSectionConflictReason;
use App\Services\BuilderSectionValidationException;
use App\Services\BuilderSectionValidationReason;
use App\Services\CustomerSupportGrants;
use DomainException;
use Throwable;

final class BuilderSectionsController
{
    private const HEADERS=['Cache-Control'=>'private, no-store, max-age=0','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff'];
    public function __construct(private readonly Application $app) {}
    public function index(Request $request):Response { return $this->respond($request,'index'); }
    public function capture(Request $request):Response { return $this->respond($request,'capture'); }
    public function download(Request $request):Response { return $this->respond($request,'download'); }
    public function detail(Request $request):Response { return $this->respond($request,'detail'); }
    public function preview(Request $request):Response { return $this->respond($request,'preview'); }
    public function receipt(Request $request):Response { return $this->respond($request,'receipt'); }

    /** @psalm-api */
    public function releasePreview(Request $request): Response
    {
        $headers = self::HEADERS + [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'X-Robots-Tag' => 'noindex',
        ];
        $user = $this->app->auth()->refreshUser();
        if ($user === null || !$this->direct($user)) {
            return new Response('{}', 403, $headers);
        }
        /** @var mixed $candidate */
        $candidate = $request->input('candidate');
        try {
            $customer = $this->id($user['customer_id'] ?? null);
            $service = $this->id($request->route('id'));
            $page = $this->optionalId($request->input('page_id'));
            $revision = $this->optionalId($request->input('revision'));
        } catch (BuilderSectionValidationException) {
            return new Response('{}', 400, $headers);
        }
        // Review pins the entire release. The editor knows only its last
        // confirmed page revision. Never fall back to an unpinned preview.
        if ($candidate === null) {
            if ($page === null || $revision === null) return new Response('{}', 400, $headers);
        } elseif (!is_string($candidate) || preg_match('/\A[a-f0-9]{64}\z/D', $candidate) !== 1
            || $page !== null || $revision !== null) {
            return new Response('{}', 400, $headers);
        }
        try {
            $preview = (new BuilderReleasePreview($this->app))->read($customer, $service, $candidate, $page, $revision);
            if ($preview === null) return new Response('{}', 409, $headers);
            return new Response(json_encode($preview, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 200, $headers);
        } catch (\PDOException | \JsonException) {
            return new Response('{}', 503, $headers);
        } catch (\RuntimeException | DomainException) {
            return new Response('{}', 404, $headers);
        }
    }

    private function pricesUnavailable(): Response
    {
        return $this->app->render('customer/builder-find', [
            'notice' => 'Price review is unavailable for this website.',
        ], 404)->withHeaders(self::HEADERS);
    }

    /** @param array<mixed> $user */
    private function reviewPrices(Request $request, array $user, string $identity): Response
    {
        try {
            $service = $this->id($request->route('id'));
            $actor = $this->id($user['id'] ?? null);
            $customer = $this->id($user['customer_id'] ?? null);
            $cursor = $this->scalar($request->bodyInput('cursor') ?? '');
        } catch (BuilderSectionValidationException) {
            return $this->pricesUnavailable();
        }

        try {
            if ($request->bodyInput('review') !== 'prices' || $request->bodyInput('photos') !== null) {
                throw new DomainException('Unknown review.');
            }
            $result = (new \App\Services\BuilderSavedPrices($this->app))->prices(
                $actor, $customer, $service, $identity, $cursor
            );
        } catch (DomainException) {
            return $this->pricesUnavailable();
        } catch (BuilderPageValidationException $exception) {
            return $this->app->render('customer/builder-find', [
                'builderPath' => '/services/' . $service . '/builder',
                'notice' => $exception->conflict ? 'A saved page changed. Open Review prices again to check the latest amounts.'
                    : 'Open Review prices again to start at the first page.',
            ], $exception->conflict ? 409 : 422)->withHeaders(self::HEADERS);
        } catch (\PDOException) {
            return $this->app->render('customer/builder-find', [
                'notice' => 'Price review is temporarily unavailable. Return to Builder and try again later.',
            ], 503)->withHeaders(self::HEADERS);
        }

        return $this->app->render('customer/builder-find', [
            'builderPath' => '/services/' . $service . '/builder', 'identity' => $identity,
            'result' => $result, 'continued' => $cursor !== '', 'prices' => true,
        ])->withHeaders(self::HEADERS);
    }

    /** @psalm-api A search can contain private copy. Use the POST body only. */
    public function findText(Request $request): Response
    {
        $user = $this->app->auth()->refreshUser();
        $photoReview = $request->bodyInput('photos') !== null;
        $token = $request->bodyInput('_csrf');
        $identity = $request->bodyInput('identity');
        if ($user === null || !$this->direct($user) || !\App\Services\PlatformSuperAdmin::isDirectSession()
            || !is_string($token) || !CsrfToken::verify($token) || !is_string($identity)) {
            return $this->findUnavailable(403, $photoReview);
        }
        if ($request->bodyInput('review') !== null) {
            return $this->reviewPrices($request, $user, $identity);
        }
        try {
            $service = $this->id($request->route('id'));
            $actor = $this->id($user['id'] ?? null);
            $customer = $this->id($user['customer_id'] ?? null);
            $filter = $photoReview ? $this->scalar($request->bodyInput('photos')) : null;
            $phrase = $filter === null ? trim($this->scalar($request->bodyInput('phrase'))) : '';
            $cursor = $this->scalar($request->bodyInput('cursor') ?? '');
            $sensitive = $request->bodyInput('sensitive') === '1';
            $whole = $request->bodyInput('whole') === '1';
        } catch (BuilderSectionValidationException) {
            return $this->findUnavailable(404, $photoReview);
        }
        try {
            if ($filter !== null) {
                $byPhoto = $request->bodyInput('group') === 'photo';
                $result = (new BuilderSavedPhotos($this->app))->review(
                    $actor, $customer, $service, $identity, $filter, $cursor, $byPhoto
                );
                return $this->app->render('customer/builder-photos', [
                    'builderPath' => '/services/' . $service . '/builder', 'identity' => $identity,
                    'result' => $result, 'filter' => $filter, 'continued' => $cursor !== '',
                    'cursor' => $cursor, 'byPhoto' => $byPhoto,
                ])->withHeaders(self::HEADERS);
            }
            $result = (new BuilderSavedText($this->app))->search(
                $actor, $customer, $service, $identity, $phrase, $sensitive, $whole, $cursor
            );
        } catch (DomainException) {
            return $this->findUnavailable(404, $photoReview);
        } catch (BuilderPageValidationException $exception) {
            if ($filter !== null) {
                return $this->app->render('customer/builder-photos', [
                    'builderPath' => '/services/' . $service . '/builder', 'identity' => $identity,
                    'notice' => $exception->conflict ? 'A saved page changed. Review the latest photos from the beginning.'
                        : 'Start again to check saved photos with the available filters.',
                ], $exception->conflict ? 409 : 422)->withHeaders(self::HEADERS);
            }
            return $this->app->render('customer/builder-find', [
                'builderPath' => '/services/' . $service . '/builder',
                'notice' => $exception->getMessage(),
            ], $exception->conflict ? 409 : 422)->withHeaders(self::HEADERS);
        } catch (\PDOException) {
            return $this->findUnavailable(503, $photoReview);
        }

        return $this->app->render('customer/builder-find', [
            'builderPath' => '/services/' . $service . '/builder', 'identity' => $identity,
            'result' => $result, 'phrase' => $phrase, 'sensitive' => $sensitive,
            'whole' => $whole, 'continued' => $cursor !== '',
        ])->withHeaders(self::HEADERS);
    }

    private function findUnavailable(int $status, bool $photos): Response
    {
        return $this->app->render($photos ? 'customer/builder-photos' : 'customer/builder-find', [
            'notice' => match ($status) {
                403 => $photos ? 'Sign in directly as the website owner and reopen Builder to review photos.'
                    : 'Sign in directly as the website owner and open Builder again to search.',
                503 => $photos ? 'Photo review is temporarily unavailable. Return to Builder and try again later.'
                    : 'Search is temporarily unavailable. Return to Builder and try again later.',
                default => 'This website is unavailable. Open your websites to check your access.',
            },
        ], $status)->withHeaders(self::HEADERS);
    }

    /** @psalm-api Read saved versions without writing to the page. */
    public function history(Request $request): Response
    {
        $headers = self::HEADERS + [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        $user = $this->app->auth()->refreshUser();
        $token = $request->bodyInput('_csrf');
        $identity = $request->bodyInput('identity');
        if ($user === null || !$this->direct($user) || !is_string($token)
            || !CsrfToken::verify($token) || !is_string($identity)) {
            return new Response('{}', 403, $headers);
        }
        try {
            $source = $this->optionalId($request->bodyInput('source'));
            $before = $this->optionalId($request->bodyInput('before'));
            if ($source !== null && $before !== null) {
                return new Response('{}', 400, $headers);
            }
            $history = (new BuilderPageHistory($this->app))->read(
                $this->id($user['id'] ?? null), $this->id($user['customer_id'] ?? null),
                $this->id($request->route('id')), $this->id($request->route('pageId')), $identity,
                $this->id($request->bodyInput('revision')), $source, $before
            );
            if ($history === null) return new Response('{}', 409, $headers);
            return new Response(json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 200, $headers);
        } catch (BuilderSectionValidationException) {
            return new Response('{}', 400, $headers);
        } catch (\PDOException | \JsonException) {
            return new Response('{}', 503, $headers);
        } catch (DomainException | \RuntimeException) {
            return new Response('{}', 404, $headers);
        }
    }

    /** @psalm-api */
    public function header(Request $request): Response
    {
        return $this->sharedDesign($request, 'header');
    }

    /** @psalm-api */
    public function footer(Request $request): Response
    {
        return $this->sharedDesign($request, 'footer');
    }

    /** @psalm-api */
    public function styles(Request $request): Response
    {
        return $this->sharedDesign($request, 'styles');
    }

    /** @param 'header'|'footer'|'styles' $part */
    private function sharedDesign(Request $request, string $part): Response
    {
        $headers = self::HEADERS + ['Content-Type' => 'application/json; charset=utf-8'];
        $user = $this->app->auth()->refreshUser();
        $token = $request->bodyInput('_csrf');
        $identity = $request->bodyInput('identity');
        if ($user === null || !$this->direct($user) || !is_string($token)
            || !CsrfToken::verify($token) || !is_string($identity)) {
            return new Response('{}', 403, $headers);
        }
        try {
            $actor = $this->id($user['id'] ?? null);
            $customer = $this->id($user['customer_id'] ?? null);
            $service = $this->id($request->route('id'));
            $editor = new BuilderSiteDesignEditor($this->app);
            $operation = $request->bodyInput('operation');
            if ($operation === 'read') {
                $snapshot = $editor->read($actor, $customer, $service, $identity, $part,
                    $request->bodyInput('include_previews') === '1');
                return new Response(json_encode(['snapshot' => $snapshot], JSON_THROW_ON_ERROR), 200, $headers);
            }
            $version = $request->bodyInput('version');
            if (!in_array($operation, ['save', 'preview'], true) || !is_string($version)
                || !preg_match('/\A[a-f0-9]{64}\z/D', $version)) {
                return new Response('{}', 422, $headers);
            }
            $edit = match ($part) {
                'styles' => BuilderSiteStyles::fromRequest($request->bodyInput('design')),
                'footer' => BuilderFooterEdit::fromRequest($request->bodyInput('design')),
                'header' => BuilderSiteHeader::fromRequest($request->bodyInput('design')),
            };
            if ($operation === 'preview') {
                $headers += [
                    'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
                    'Cross-Origin-Resource-Policy' => 'same-origin',
                    'X-Robots-Tag' => 'noindex',
                ];
                $page = $this->id($request->bodyInput('page_id'));
                $revision = $this->id($request->bodyInput('revision'));
                $html = $this->app->builder()->previewSiteDesign(
                    $actor, $customer, $service, $identity, $version, $edit, $page, $revision
                );
                if ($html === null) return new Response('{}', 409, $headers);
                return new Response(json_encode([
                    'identity' => $identity, 'version' => $version, 'part' => $part,
                    'page' => (string) $page, 'revision' => (string) $revision, 'html' => $html,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 200, $headers);
            }
            $review = null;
            if ($request->bodyInput('review_page') !== null || $request->bodyInput('review_revision') !== null) {
                $review = [
                    'id' => $this->id($request->bodyInput('review_page')),
                    'revision' => $this->id($request->bodyInput('review_revision')),
                ];
            }
            $result = $editor->save($actor, $customer, $service, $identity, $version, $edit,
                function () use ($actor, $customer): void {
                    $fresh = $this->app->auth()->refreshUser();
                    if ($fresh === null || !$this->direct($fresh) || (int) $fresh['id'] !== $actor
                        || (int) ($fresh['customer_id'] ?? 0) !== $customer) {
                        throw new BuilderSettingsAccessChanged('Website access changed.');
                    }
                }, $review);
            return new Response(json_encode($result, JSON_THROW_ON_ERROR), $result['conflict'] ? 409 : 200, $headers);
        } catch (BuilderSectionValidationException | BuilderSettingsAccessChanged) {
            return new Response('{}', 403, $headers);
        } catch (\InvalidArgumentException $e) {
            return new Response(json_encode(['message' => $e->getMessage()], JSON_THROW_ON_ERROR), 422, $headers);
        } catch (Throwable) {
            return new Response('{}', 503, $headers);
        }
    }

    /**
     * Render this tab's blocks or the whole page. Neither the submitted fields nor the
     * resulting document enter a draft revision, session flash or release.
     * @psalm-api
     */
    public function canvas(Request $request): Response
    {
        $headers = self::HEADERS + [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        ];
        $user = $this->app->auth()->refreshUser();
        $token = $request->bodyInput('_csrf');
        if ($user === null || !$this->direct($user) || !is_string($token) || !CsrfToken::verify($token)) {
            return new Response('{}', 403, $headers);
        }
        $stack = $request->bodyInput('block_stack_json');
        $title = $request->bodyInput('title');
        $accent = $request->bodyInput('accent_color');
        if (!is_string($stack) || !is_string($title) || !is_string($accent)
            || !mb_check_encoding($title, 'UTF-8')
            || !preg_match('/\A#[a-f0-9]{6}\z/iD', $accent)) {
            return new Response('{}', 422, $headers);
        }
        if (mb_strlen($title) > 255) {
            return new Response('{"message":"Shorten the page title to 255 characters to preview your edits."}', 422, $headers);
        }
        $view = match ($request->bodyInput('view')) {
            null, 'blocks' => 'blocks',
            'page' => 'page',
            'editor' => 'editor',
            default => null,
        };
        if ($view === null) {
            return new Response('{}', 422, $headers);
        }
        $header = null;
        if ($request->bodyInput('header') !== null) {
            if ($view !== 'page') {
                return new Response('{}', 422, $headers);
            }
            try {
                $header = BuilderSiteHeader::fromRequest($request->bodyInput('header'));
            } catch (\InvalidArgumentException) {
                return new Response('{"message":"Check your site header before previewing."}', 422, $headers);
            }
        }
        $footer = null;
        if ($request->bodyInput('footer') !== null) {
            if ($view !== 'page' || $header !== null) {
                return new Response('{}', 422, $headers);
            }
            try {
                $footer = BuilderFooterEdit::fromRequest($request->bodyInput('footer'));
            } catch (\InvalidArgumentException $error) {
                return new Response(json_encode(['message' => $error->getMessage()], JSON_THROW_ON_ERROR), 422, $headers);
            }
        }
        $styles = null;
        if ($request->bodyInput('styles') !== null) {
            if ($view !== 'page' || $header !== null || $footer !== null) {
                return new Response('{}', 422, $headers);
            }
            try {
                $styles = BuilderSiteStyles::fromRequest($request->bodyInput('styles'));
            } catch (\InvalidArgumentException $error) {
                return new Response(json_encode(['message' => $error->getMessage()], JSON_THROW_ON_ERROR), 422, $headers);
            }
        }
        $menu = null;
        if ($view !== 'blocks') {
            $path = $request->bodyInput('path');
            $visibility = $request->bodyInput('menu');
            if (!is_string($path) || !mb_check_encoding($path, 'UTF-8')
                || !in_array($visibility, ['visible', 'hidden', 'members'], true)) {
                return new Response('{}', 422, $headers);
            }
            if (mb_strlen($path) > 255) {
                return new Response('{"message":"Shorten the page address to 255 characters to preview your edits."}', 422, $headers);
            }
            $menu = ['path' => trim($path), 'visibility' => $visibility];
        }
        if (strlen($stack) + strlen($title) + strlen($accent) + strlen($menu['path'] ?? '') > \App\Services\BuilderPageSubmission::MAX_BYTES) {
            return new Response('{}', 413, $headers);
        }
        try {
            $html = $this->app->builder()->canvasPreview(
                $this->id($user['customer_id'] ?? null), $this->id($request->route('id')),
                $this->id($request->bodyInput('page_id'), 0), $stack, $title, $accent, $menu, $header,
                editableDesign: $view === 'editor', footer: $footer, styles: $styles
            );
            return new Response(json_encode(['html' => $html], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 200, $headers);
        } catch (\App\Services\BuilderPageValidationException $error) {
            $message = $error->errors['block_stack_json'] ?? 'Check your block settings before previewing.';
            return new Response(json_encode(['message' => $message], JSON_THROW_ON_ERROR | JSON_HEX_TAG), 422, $headers);
        } catch (\PDOException | \JsonException) {
            return new Response('{}', 503, $headers);
        } catch (DomainException | \RuntimeException) {
            return new Response('{}', 404, $headers);
        }
    }

    /** @psalm-api Read-only catalog preview for a direct customer using the site's saved theme. */
    public function example(Request $request): Response
    {
        $headers = self::HEADERS + [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; sandbox allow-same-origin",
        ];
        $user = $this->app->auth()->refreshUser();
        if ($user === null || !$this->direct($user)) {
            return new Response('Block preview unavailable.', 403, $headers);
        }

        // No request content, saved section IDs or arbitrary media URLs enter the renderer.
        foreach (BuilderAuthoredCatalog::snapshot() as $design) {
            if ($design['id'] !== $request->route('layout') || !is_array($design['content'])) {
                continue;
            }
            /** @var array<string,mixed> $sample Named fields from the validated catalog. */
            $sample = $design['content'];
            try {
                $html = $this->app->builder()->sectionPreviewHtml(
                    $this->id($user['customer_id'] ?? null),
                    $this->id($request->route('id')),
                    $sample
                );
                return new Response($html, 200, $headers);
            } catch (DomainException|\RuntimeException) {
                // An inaccessible website and a missing layout have the same response.
                break;
            }
        }
        return new Response('Block preview unavailable.', 404, $headers);
    }

    /** @return array<int,int> */
    private function selectionRevisions(mixed $pins): array
    {
        if (!is_string($pins) || strlen($pins) > BuilderBlockStack::MAX_BLOCKS * 40) {
            throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);
        }
        $revisions = [];
        foreach (explode(',', $pins) as $pair) {
            [$id, $revision] = array_pad(explode(':', $pair, 2), 2, null);
            $id = $this->id($id);
            if (isset($revisions[$id]) || count($revisions) >= BuilderBlockStack::MAX_BLOCKS) {
                throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);
            }
            $revisions[$id] = $this->id($revision);
        }
        return $revisions;
    }

    private function respond(Request $request,string $mode):Response
    {
        $service=null;$id=null;$identity=null;$authorize=null;$input=[];$base='/dashboard';$json=$request->input('format')==='json';
        try {
            $user=$this->app->auth()->refreshUser();
            if($user===null)return $this->app->redirect('/login')->withHeaders(self::HEADERS);
            if(!$this->direct($user))throw BuilderSectionAccessChanged::directAccountRequired();
            $customer=$this->id($user['customer_id']??null);$actor=$this->id($user['id']??null);$service=$this->id($request->route('id'));
            $identity=[$customer,$actor];$base='/services/'.$service.'/builder/sections';
            $authorize=function()use($customer,$actor):void {
                $fresh=$this->app->auth()->refreshUser();
                if($fresh===null || !$this->direct($fresh) || (int)($fresh['id']??0)!==$actor || (int)($fresh['customer_id']??0)!==$customer)throw BuilderSectionAccessChanged::libraryAccessChanged();
            };
            $model=new BuilderSectionLibrary($this->app);$post=$request->method()==='POST';
            if($post) {
                $input = [
                    'source_page' => $request->bodyInput('source_page'),
                    'source_revision' => $request->bodyInput('source_revision'),
                    'position' => $request->bodyInput('position'),
                    'source_hash' => $request->bodyInput('source_hash'),
                    'name' => $request->bodyInput('name'),
                    'operation_key' => $request->bodyInput('operation_key'),
                    'confirm' => $request->bodyInput('confirm'),
                    'action' => $request->bodyInput('action'),
                    'revision' => $request->bodyInput('revision'),
                ];
                $csrf=$request->bodyInput('_csrf');if(!is_string($csrf) || !CsrfToken::verify($csrf))throw BuilderSectionAccessChanged::sessionRefreshRequired();
            }
            if($mode==='download') {
                $body=$model->download($customer,$service,$actor,$authorize);
                return new Response($body,200,['Content-Type'=>'application/json; charset=utf-8',
                    'Content-Disposition'=>'attachment; filename="sitecritter-sections-reference.json"']+self::HEADERS);
            }
            if($mode==='index') {
                $search=$request->input('q','');if(!is_string($search))throw new BuilderSectionValidationException(BuilderSectionValidationReason::SearchNameRequired);
                /** @var mixed $pins Raw input; selectionRevisions validates its shape. */
                $pins = $request->input('picks');
                /** @var mixed $picker Raw input; compare strictly against the site-scoped key. */
                $picker = $request->input('picker');
                $before = $this->optionalId($request->input('before'));
                $cues = null;
                $destination = $request->input('destination');
                $page = $revision = null;
                if ($destination !== null) {
                    if ($pins === null || !is_string($destination)
                        || !preg_match('/\A([1-9]\d{0,18}):([1-9]\d{0,18})\z/D', $destination, $parts)) {
                        throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);
                    }
                    $page = $this->id($parts[1]);
                    $revision = $this->id($parts[2]);
                }
                if ($pins !== null) {
                    if (!$json || !is_string($picker) || $search !== '' || $before !== null) {
                        throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);
                    }
                    $context = $model->selection(
                        $customer, $service, $actor, $this->selectionRevisions($pins), $authorize, $page, $revision
                    );
                } else {
                    $context = $model->workspace($customer, $service, $actor, $search, $before, $authorize);
                    $cues = $context['sectionCues'];
                }
                if ($json) {
                    $website = $context['website']['id'];
                    $data = ['ok' => true, 'sections' => $context['sections'], 'nextBefore' => $context['nextBefore'] ?? null, 'websiteId' => $website];
                    // An editor left open across a session or website change must
                    // never receive a different owner's entries into that draft.
                    if ($picker !== null) {
                        $expected = implode(':', [$actor, $customer, $service, $website]);
                        if ($picker !== $expected) throw BuilderSectionAccessChanged::libraryAccessChanged();
                        $data['picker'] = $expected;
                        if ($destination !== null) $data['destination'] = $destination;
                        if ($cues !== null) $data['cues'] = $cues;
                    }
                    return $this->json($data);
                }
                return $this->page('builder-sections',$context,$base);
            }
            if($mode==='receipt') {
                $key=$request->route('operationKey');if(!is_string($key))throw new DomainException('Receipt unavailable.');
                $receipt=$model->operation($customer,$service,$actor,$key,$authorize);$context=$model->workspace($customer,$service,$actor,'',null,$authorize);
                return $this->page('builder-section-receipt',$context+['receipt'=>$receipt,'replayed'=>false],$base);
            }
            if($mode==='capture') {
                if($post) {
                    $key=$this->scalar(($input['operation_key']??null));
                    $model->capture($customer,$service,$actor,$this->id(($input['source_page']??null)),$this->id(($input['source_revision']??null)),$this->id(($input['position']??null),0),
                        $this->scalar(($input['source_hash']??null)),$this->scalar(($input['name']??null)),$key,($input['confirm']??null)==='1',$authorize);
                    return $this->app->redirect($base.'/receipts/'.$key,303)->withHeaders(self::HEADERS);
                }
                $sourceId = $this->optionalId($request->input('page'));
                try {
                    $context = $model->captureContext(
                        $customer, $service, $actor, $sourceId, $this->optionalId($request->input('position'), 0),
                        $this->optionalId($request->input('page_before')), $authorize
                    );
                    // The inspector refers to a specific block in a saved revision.
                    // Never offer to capture another block now occupying that slot.
                    if ($request->input('from_revision') !== null) {
                        $source = $context['source'] ?? null;
                        $expected = $this->id($request->input('from_revision'));
                        if (!is_array($source) || ($source['currentRevisionId'] ?? null) !== $expected
                            || !isset($context['candidate'])) {
                            throw new BuilderSectionConflict(BuilderSectionConflictReason::PreviewSourceChanged);
                        }
                    }
                } catch (BuilderSectionConflict $error) {
                    if ($json || $sourceId === null || $request->input('from_revision') === null) {
                        throw $error;
                    }
                    // Make a new choice from the page, never reuse an old position.
                    return $this->unavailable($base, 409, 'The saved page changed. Check its blocks before choosing one to save.', recovery: [
                        'href' => $base . '/capture?page=' . $sourceId, 'label' => 'Review blocks on this page',
                    ]);
                }
                if($request->input('format')==='preview') {
                    /** @var mixed $source */
                    $source = $context['source'] ?? null;
                    /** @var mixed $candidate */
                    $candidate = $context['candidate'] ?? null;
                    /** @var mixed $revision */
                    $revision = is_array($source) ? ($source['currentRevisionId'] ?? null) : null;
                    /** @var mixed $hash */
                    $hash = is_array($candidate) ? ($candidate['hash'] ?? null) : null;
                    $block = $this->previewBlock(is_array($candidate) ? ($candidate['block'] ?? null) : null);
                    if ((!is_int($revision) && !is_string($revision)) || !is_string($hash) || $block === null
                        || (string)$revision !== $this->scalar($request->input('source_revision'))
                        || !hash_equals($hash,$this->scalar($request->input('source_hash')))) {
                        throw new BuilderSectionConflict(BuilderSectionConflictReason::PreviewSourceChanged);
                    }
                    return $this->previewResponse($this->app->builder()->sectionPreviewHtml($customer,$service,$block));
                }
                return $this->page('builder-section-capture',$context,$base);
            }
            $id=$this->id($request->route('sectionId'));
            if($post) {
                $key=$this->scalar(($input['operation_key']??null));$revision=$this->id(($input['revision']??null));
                if(($input['action']??null)==='rename')$model->rename($customer,$service,$actor,$id,$revision,$this->scalar(($input['name']??null)),$key,$authorize);
                elseif(($input['action']??null)==='delete')$model->delete($customer,$service,$actor,$id,$revision,$key,($input['confirm']??null)==='1',$authorize);
                else throw new BuilderSectionValidationException(BuilderSectionValidationReason::ActionRequired);
                return $this->app->redirect($base.'/receipts/'.$key,303)->withHeaders(self::HEADERS);
            }
            if($mode==='preview' || $json) {
                $revision=$this->id($request->input('revision'));$context=$model->load($customer,$service,$actor,$id,$revision,$authorize);
                if($json)return $this->json(['ok'=>true,'section'=>$context['section']]);
                /** @var mixed $section */
                $section = $context['section'] ?? null;
                $block = $this->previewBlock(is_array($section) ? ($section['block'] ?? null) : null);
                if ($block === null) {
                    throw new DomainException('This library entry or website is unavailable.');
                }
                return $this->previewResponse($this->app->builder()->sectionPreviewHtml($customer,$service,$block));
            }
            if ($request->input('place') !== null) {
                $title = $request->input('title', '');
                if (!is_string($title)) {
                    throw new BuilderSectionValidationException(BuilderSectionValidationReason::PageTitleInvalid);
                }
                try {
                    $context = $model->destinations(
                        $customer, $service, $actor, $id, $this->id($request->input('place')),
                        trim($title), $this->optionalId($request->input('before')), $authorize
                    );
                } catch (BuilderSectionConflict) {
                    return $this->unavailable($base, 409, 'The library entry changed. Review the latest version before choosing a page.', recovery: [
                        'href' => $base . '/' . $id, 'label' => 'Review current section',
                    ]);
                }
                return $this->page('builder-section-detail', $context, $base);
            }
            return $this->page('builder-section-detail',$model->manage($customer,$service,$actor,$id,$authorize),$base);
        }catch(BuilderSectionAccessChanged $error) {
            $message = $error->customerMessage();
            return $json ? $this->json(['ok'=>false,'message'=>$message],403) : $this->unavailable($base,403,$message);
        }
        catch(BuilderSectionConflict $error) { $status=409;$notice=$error->customerMessage(); }
        catch(BuilderSectionValidationException $error) { $status=422;$notice=$error->customerMessage(); }
        catch(DomainException) { return $json?$this->json(['ok'=>false,'message'=>'This library entry or website is unavailable.'],404):$this->unavailable($base,404,'This library entry or website is unavailable.'); }
        catch(Throwable) { $status=503;$notice='We could not confirm this library operation. Keep the original form and check its receipt before trying again.'; }
        if($json)return $this->json(['ok'=>false,'message'=>$notice],$status);
        $retained=$this->retained($input);
        if($identity!==null && $service!==null && $input!==[]) {
            try {
                $model=new BuilderSectionLibrary($this->app);$context=$mode==='detail' && $id!==null
                    ?$model->manage($identity[0],$service,$identity[1],$id,$authorize)
                    :$model->workspace($identity[0],$service,$identity[1],'',null,$authorize);
                $view=$mode==='capture'?'builder-section-capture':'builder-section-detail';
                if($status===422) {
                    try {
                        $editable=$this->nameCorrectionContext($model,$identity[0],$service,$identity[1],$id,$mode,$input,$retained,$authorize);
                        if($editable!==null)return $this->page($view,$editable+['mode'=>'validation','retained'=>$retained,'notice'=>$notice],$base,422);
                    } catch(BuilderSectionConflict $error) { $status=409;$notice=$error->customerMessage(); }
                    catch(DomainException) { /* An unverifiable original reference stays in same-request recovery. */ }
                }
                if($mode==='capture')$context+=['source'=>null,'candidate'=>null,'blocks'=>[],'sourcePages'=>[],'nextPageBefore'=>null,'pageBefore'=>null];
                return $this->page($view,$context+['mode'=>'paused','retained'=>$retained,'notice'=>$notice],$base,$status);
            }catch(BuilderSectionAccessChanged) { return $this->unavailable($base,403,'Your current account cannot use this library.'); }
            catch(Throwable) { /* Retain only request scalars after a fresh site/actor read below. */
                try { (new BuilderSectionLibrary($this->app))->workspace($identity[0],$service,$identity[1],'',null,$authorize);
                    return $this->unavailable($base,$status,$notice,$retained);
                }catch(Throwable) { return $this->unavailable($base,403,'Your current account cannot use this library.'); }
            }
        }
        return $this->unavailable($base,$status,$notice);
    }

    /** Definitive name errors may be edited only against their exact original review.
     * @param array<mixed> $input
     * @param array<string,string> $retained
     * @return array<mixed>|null */
    private function nameCorrectionContext(BuilderSectionLibrary $model,int $customer,int $service,int $actor,?int $id,string $mode,array $input,array $retained,?callable $authorize):?array
    {
        if(!isset($retained['name']) || ($input['name']??null)!==$retained['name'])return null;
        try { BuilderSectionLibrary::validateName($retained['name']);return null; }
        catch(BuilderSectionValidationException) { /* This submitted name cannot have been committed. */ }
        $fields=$mode==='capture'?['source_page','source_revision','position','source_hash','operation_key']
            :($mode==='detail' && ($input['action']??null)==='rename'?['action','revision','operation_key']:[]);
        if($fields===[])return null;
        foreach($fields as $field)if(!isset($retained[$field]) || ($input[$field]??null)!==$retained[$field])return null;
        $operationKey = $retained['operation_key'] ?? null;
        if ($operationKey === null || preg_match('/\A[a-f0-9]{64}\z/D', $operationKey) !== 1) return null;
        if ($mode === 'capture') {
            $hash = $retained['source_hash'] ?? null;
            if ($hash === null || preg_match('/\A[a-f0-9]{64}\z/D', $hash) !== 1) return null;
            $context = $model->captureContext($customer, $service, $actor, $this->id($retained['source_page'] ?? null),
                $this->id($retained['position'] ?? null, 0), null, $authorize);
            $source = is_array($context['source'] ?? null) ? $context['source'] : [];
            $candidate = is_array($context['candidate'] ?? null) ? $context['candidate'] : [];
            if ((int) ($source['currentRevisionId'] ?? 0) !== $this->id($retained['source_revision'] ?? null)
                || !is_string($candidate['hash'] ?? null) || !hash_equals($candidate['hash'], $hash)) {
                throw new BuilderSectionConflict(BuilderSectionConflictReason::SavedPageChanged);
            }
            return $context;
        }
        if ($id === null) return null;
        $context = $model->manage($customer, $service, $actor, $id, $authorize);
        $section = is_array($context['section'] ?? null) ? $context['section'] : [];
        if ((string) ($section['revision'] ?? '') !== (string) $this->id($retained['revision'] ?? null)) {
            throw new BuilderSectionConflict(BuilderSectionConflictReason::RenameRevisionChanged);
        }
        return $context;
    }

    /** @param array<mixed> $user */
    private function direct(array $user):bool
    {
        return in_array('customer',(array)($user['roles']??[]),true) && array_intersect((array)($user['roles']??[]),['admin','support','support_agent'])===[]
            && !array_key_exists(CustomerSupportGrants::SESSION_KEY,(array)($_SESSION??[])) && ($user['support_mode']??null)!=='admin_switch' && !$this->app->auth()->inCustomerSupport();
    }
    /** @param array<mixed> $context */
    private function page(string $view,array $context,string $base,int $status=200):Response
    {
        return $this->app->render('customer/'.$view,$context+['basePath'=>$base,'notice'=>'','retained'=>[],'operationKey'=>bin2hex(random_bytes(32)),
            'deleteOperationKey'=>bin2hex(random_bytes(32)),'mode'=>'normal'],$status)->withHeaders(self::HEADERS);
    }
    /** @param array<mixed> $retained
     * @param array{href:string,label:string}|null $recovery */
    private function unavailable(string $base, int $status, string $notice, array $retained = [], ?array $recovery = null): Response
    {
        return $this->app->render('customer/builder-sections-unavailable', [
            'basePath' => $base, 'backUrl' => $base, 'notice' => $notice, 'retained' => $retained, 'recovery' => $recovery,
        ], $status)->withHeaders(self::HEADERS);
    }
    /** @param array<mixed> $data */
    private function json(array $data,int $status=200):Response
    {
        return new Response(json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$status,['Content-Type'=>'application/json; charset=utf-8']+self::HEADERS);
    }
    /** @return array<string,mixed>|null */
    private function previewBlock(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        foreach (array_keys($value) as $key) {
            if (!is_string($key)) {
                return null;
            }
        }
        /** @var array<string,mixed> $value */
        return $value;
    }

    private function previewResponse(string $html):Response
    {
        return new Response($html,200,['Content-Type'=>'text/html; charset=utf-8','Content-Security-Policy'=>"default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; sandbox allow-same-origin"]+self::HEADERS);
    }
    private function id(mixed $value,int $min=1):int
    {
        if((!is_string($value)&&!is_int($value)) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D',(string)$value)!==1
            || ($id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]))===false)throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);return $id;
    }
    private function optionalId(mixed $value,int $min=1):?int { return $value===null?null:$this->id($value,$min); }
    private function scalar(mixed $value):string { if(!is_string($value))throw new BuilderSectionValidationException(BuilderSectionValidationReason::OriginalFieldsRequired);return $value; }
    /** @param array<mixed> $input
     * @return array<string,string> */
    private function retained(array $input):array
    {
        $values=[];foreach(['source_page','source_revision','position','source_hash','name','operation_key','confirm','action','revision'] as $field) {
            $value=$input[$field]??null;$limit=$field==='name'?4096:128;
            if(is_string($value) && strlen($value)<=$limit && mb_check_encoding($value,'UTF-8') && preg_match('/[\x00-\x1F\x7F]/',$value)!==1)$values[$field]=$value;
        }return $values;
    }
}
