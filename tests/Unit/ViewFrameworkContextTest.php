<?php

declare(strict_types=1);

use App\Application;
use App\Support\FlashMessages;
use App\View\View;

return [
    'view and layout use framework-owned context without leaking page-local fields' => static function (): void {
        $prior = $_SESSION ?? [];
        $root = sys_get_temp_dir() . '/sc-view-context-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        try {
            $_SESSION = [];
            FlashMessages::add('info', 'Session notice');
            $body = <<<'VIEW'
<?php echo $app->config('name') . ':' . ($authUser === null ? 'guest' : 'named') . ':' . $flashes[0]['message'] . ':' . $label;
VIEW;
            $layout = <<<'VIEW'
<?php echo '[' . $app->config('name') . ':' . ($authUser === null ? 'guest' : 'named') . ':' . $flashes[0]['message'] . ':' . (isset($label) ? 'page-field-leaked' : 'layout-only') . ':' . $content . ']';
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
];
