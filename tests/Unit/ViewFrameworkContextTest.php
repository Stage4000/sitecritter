<?php

declare(strict_types=1);

use App\Application;
use App\Support\FlashMessages;
use App\View\View;
use App\View\ViewScope;

return [
    'view and layout use framework-owned context without leaking page-local fields' => static function (): void {
        $prior = $_SESSION ?? [];
        $root = sys_get_temp_dir() . '/sc-view-context-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        try {
            $_SESSION = [];
            FlashMessages::add('info', 'Session notice');
            $body = <<<'VIEW'
<?php [$app, $authUser, $flashes, $label] = $scope('app', 'authUser', 'flashes', 'label'); echo $app->config('name') . ':' . ($authUser === null ? 'guest' : 'named') . ':' . $flashes[0]['message'] . ':' . $label;
VIEW;
            $layout = <<<'VIEW'
<?php [$app, $authUser, $flashes, $content, $label] = $scope('app', 'authUser', 'flashes', 'content', 'label'); echo '[' . $app->config('name') . ':' . ($authUser === null ? 'guest' : 'named') . ':' . $flashes[0]['message'] . ':' . (isset($label) ? 'page-field-leaked' : 'layout-only') . ':' . $content . ']';
VIEW;
            file_put_contents($root . '/body.php', $body);
            file_put_contents($root . '/shell.php', $layout);
            $view = new View($root, new Application(['name' => 'Fixture']));
            $result = $view->render('body', [
                'label' => 'page data',
                'app' => 'unrelated page value',
                'authUser' => 'unrelated page value',
                'flashes' => 'unrelated page value',
                'content' => 'unrelated page value',
            ], 'shell');
            test_assert_same('[Fixture:guest:Session notice:layout-only:Fixture:guest:Session notice:page data]', $result);
            test_assert_same([], FlashMessages::consume());
        } finally {
            $_SESSION = $prior;
            foreach (['body.php', 'shell.php'] as $file) {
                if (is_file($root . '/' . $file)) unlink($root . '/' . $file);
            }
            rmdir($root);
        }
    },
    'named view fields keep position and return null only for missing or null values' => static function (): void {
        $scope = new ViewScope('view-fixture', ['label' => 'Fixture text', 'enabled' => false, 'unused' => 'Not asked for']);
        test_assert_same(['Fixture text', null, false], $scope('label', 'absent', 'enabled'));
    },
    'view render errors clean only their own output buffer' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-view-buffer-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        try {
            file_put_contents($root . '/sample.php', "<?php echo 'partial output'; ob_start(); echo 'nested partial'; throw new RuntimeException('Fixture render failed.');");
            $view = new View($root, new Application(['name' => 'Fixture']));
            ob_start();
            try {
                $level = ob_get_level();
                echo 'outer output';
                test_assert_throws(fn () => $view->renderStandalone('sample', []), RuntimeException::class);
                test_assert_same($level, ob_get_level());
                test_assert_same('outer output', ob_get_contents());
            } finally {
                ob_end_clean();
            }
        } finally {
            unlink($root . '/sample.php');
            rmdir($root);
        }
    },
];
