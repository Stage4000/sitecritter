<?php

declare(strict_types=1);

use App\Http\Response;

return [
    'Response accepts ordinary fields and revalidates its immutable overlay' => static function (): void {
        $response = new Response('ok', 200, ['Content-Type'=>'text/plain; charset=utf-8',
            'Cache-Control'=>'private, no-store', 'X-Optional'=>'', 'X-Text'=>'café']);
        $updated = $response->withHeaders(['Cache-Control'=>'public, max-age=30', 'X-Spacing'=>"first\tsecond"]);
        $headers = new ReflectionProperty(Response::class, 'headers');
        test_assert_same('private, no-store', $headers->getValue($response)['Cache-Control']);
        test_assert_same('public, max-age=30', $headers->getValue($updated)['Cache-Control']);
        test_assert_same('café', $headers->getValue($updated)['X-Text']);
    },
    'Response refuses malformed field names at construction' => static function (): void {
        foreach ([['Bad Name'=>'value'], [''=>'value'], ['Name:'=>'value'], [0=>'value']] as $headers) {
            test_assert_throws(static fn () => new Response('', 200, $headers), InvalidArgumentException::class);
        }
    },
    'Response refuses non-string values and disallowed control characters' => static function (): void {
        foreach ([['X-Field'=>[]], ['X-Field'=>1], ['X-Field'=>"control\x00"], ['X-Field'=>"control\x7F"]] as $headers) {
            test_assert_throws(static fn () => new Response('', 200, $headers), InvalidArgumentException::class);
        }
        $response = new Response('');
        test_assert_throws(static fn () => $response->withHeaders(['X-Field'=>"control\x0B"]), InvalidArgumentException::class);
    },
];
