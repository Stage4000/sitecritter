<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\ForumPublicationService;
use App\Services\ForumPublicationUrls;
use App\Services\ForumPublicRenderer;
use App\Services\ForumReadingSearch;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Anonymous reading of an explicitly approved snapshot; no platform session or owner view enters output. */
final class PublicForumController
{
    private const HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => 'no-store, max-age=0',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
    ];

    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response { return $this->respond($request, 'index'); }
    public function category(Request $request): Response { return $this->respond($request, 'category'); }
    public function thread(Request $request): Response { return $this->respond($request, 'thread'); }

    private function respond(Request $request, string $kind): Response
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return new Response('', 405, self::HEADERS + ['Allow' => 'GET, HEAD', 'Content-Length' => '0']);
        }
        $key = $request->route('publicationKey');
        if (!is_string($key) || preg_match('/\A[a-f0-9]{32}\z/D', $key) !== 1) {
            return $this->unavailable($request, 404);
        }
        $id = null;
        if ($kind !== 'index') {
            $value = $request->route($kind === 'category' ? 'categoryId' : 'threadId');
            if (!is_string($value) || preg_match('/\A[1-9][0-9]*\z/D', $value) !== 1) {
                return $this->unavailable($request, 404);
            }
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) { return $this->unavailable($request, 404); }
        }
        try {
            $reading = (new ForumPublicationService($this->app))->publicReading($key);
            if ($reading === null) { return $this->unavailable($request, 404); }
            if ($kind !== 'index') {
                $records = $reading['snapshot'][$kind === 'category' ? 'categories' : 'threads'];
                if (!in_array($id, array_column($records, 'id'), true)) {
                    return $this->unavailable($request, 404);
                }
            }
            $query = '';
            $status = 200;
            $pageNumber = 1;
            $returnList = null;
            $searchError = null;
            try {
                $query = ForumReadingSearch::normalize($request->input('q'));
                if ($kind !== 'thread') {
                    $pageNumber = ForumReadingSearch::page($request->input('page'));
                }
            } catch (InvalidArgumentException $error) {
                $status = 422;
                $searchError = $error->getMessage();
            }
            if ($kind === 'thread' && $searchError === null) {
                $from = match ($request->input('from')) { 'index' => 'index', 'category' => 'category', default => null };
                if ($from !== null) {
                    try {
                        $pageNumber = ForumReadingSearch::page($request->input('page'));
                        if ($pageNumber > 1) { $returnList = $from; }
                    } catch (InvalidArgumentException) {
                        // An invalid optional return location cannot block access to the approved discussion.
                    }
                }
            }
            $html = (new ForumPublicRenderer())->render(
                $reading['snapshot'],
                static fn (string $page, ?int $pageId = null): string => ForumPublicationUrls::path($key, $page, $pageId),
                $kind,
                $id,
                query: $query,
                searchError: $searchError,
                pageNumber: $pageNumber,
                returnList: $returnList
            );
            return $this->document($request, $html, $status, $kind !== 'thread', $query !== '' || $pageNumber > 1 || $searchError !== null);
        } catch (DomainException | InvalidArgumentException) {
            return $this->unavailable($request, 404);
        } catch (Throwable) {
            return $this->unavailable($request, 503);
        }
    }

    private function document(Request $request, string $html, int $status, bool $searchForm = false, bool $noIndex = false): Response
    {
        $headers = self::HEADERS;
        if ($searchForm) {
            $headers['Content-Security-Policy'] = str_replace("form-action 'none'", "form-action 'self'", $headers['Content-Security-Policy']);
        }
        if ($noIndex) {
            $headers['X-Robots-Tag'] = 'noindex, follow';
        }
        return new Response($request->method() === 'HEAD' ? '' : $html, $status,
            $headers + ['Content-Length' => (string) strlen($html)]);
    }

    private function unavailable(Request $request, int $status): Response
    {
        $title = $status === 503 ? 'Reading area temporarily unavailable' : 'Reading area unavailable';
        $copy = $status === 503 ? 'Please try opening this page again later.' : 'This public reading area or page is not available.';
        return $this->document($request, '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . '</title>'
            . '<style>body{margin:0;background:#f6f8fa;color:#172c3a;font:1.05rem/1.65 system-ui,sans-serif}main{max-width:42rem;padding:3rem 1.4rem;margin:auto}h1{font-size:1.6rem}</style>'
            . '</head><body><main><h1>' . $title . '</h1><p>' . $copy . '</p></main></body></html>', $status);
    }
}
