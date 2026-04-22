<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);

require_once $rootPath . '/src/Support/helpers.php';

spl_autoload_register(static function (string $class) use ($rootPath): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = $rootPath . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

require_once $rootPath . '/tests/Support/Fakes.php';

function test_assert_true(bool $condition, string $message = 'Expected condition to be true.'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function test_assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $detail = $message !== '' ? $message . ' ' : '';
        $detail .= 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . '.';

        throw new RuntimeException($detail);
    }
}

function test_assert_count(int $expectedCount, array $items, string $message = ''): void
{
    test_assert_same($expectedCount, count($items), $message);
}

function test_assert_throws(callable $callback, string $exceptionClass, string $messageContains = ''): void
{
    try {
        $callback();
    } catch (Throwable $throwable) {
        test_assert_true(
            $throwable instanceof $exceptionClass,
            'Expected exception of type ' . $exceptionClass . ', got ' . $throwable::class . '.'
        );

        if ($messageContains !== '') {
            test_assert_true(
                str_contains($throwable->getMessage(), $messageContains),
                'Expected exception message to contain "' . $messageContains . '", got "' . $throwable->getMessage() . '".'
            );
        }

        return;
    }

    throw new RuntimeException('Expected exception of type ' . $exceptionClass . ' but nothing was thrown.');
}
