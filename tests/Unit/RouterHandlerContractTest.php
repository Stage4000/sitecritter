<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

return [
    'Router binds registered closures and passes only named route parameters' => static function (): void {
        $app = new Application([]);
        $router = new Router();
        $router->get('/fixture/{id}', static function (Request $request, Application $given) use ($app): Response {
            test_assert_same($app, $given);
            test_assert_same('7', $request->route('id'));
            return new Response('ok', 202);
        });
        $response = $router->dispatch(new Request('GET', '/fixture/7', [], [], '', []), $app);
        test_assert_same(202, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
    },
    'Router rejects malformed handlers before dispatch and invalid response types at dispatch' => static function (): void {
        $router = new Router();
        test_assert_throws(static fn () => $router->get('/fixture', ['fixture-controller']), InvalidArgumentException::class);
        test_assert_throws(static fn () => $router->get('/fixture', 123), InvalidArgumentException::class);
        $router->get('/fixture', static fn (): string => 'not a response');
        test_assert_throws(static fn () => $router->dispatch(new Request('GET', '/fixture', [], [], '', []), new Application([])),
            UnexpectedValueException::class);
    },
];
