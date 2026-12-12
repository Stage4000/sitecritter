<?php

declare(strict_types=1);

use App\Services\BlogReleaseMedia;
use Tests\Support\BlogReleaseMediaFixture;

require_once dirname(__DIR__) . '/Support/BlogReleaseMediaFixture.php';

return [
    'Blog photo direct and managed upload roots return identical immutable bindings without writes' => static function (): void {
        foreach ([false, true] as $managed) {
            $f = new BlogReleaseMediaFixture($managed);
            try {
                $before = $f->pdo->query('SELECT * FROM website_assets')->fetchAll();
                $sha = hash('sha256', BlogReleaseMediaFixture::bytes());
                $expected = ['binding' => ['asset_id' => 1, 'website_id' => 20, 'service_id' => 10,
                    'path' => '/blog/media/' . $sha . '.png', 'sha256' => $sha], 'bytes' => BlogReleaseMediaFixture::bytes()];
                test_assert_same($expected, $f->snapshot());
                test_assert_same($expected, $f->snapshot());
                test_assert_same($before, $f->pdo->query('SELECT * FROM website_assets')->fetchAll());
                test_assert_same(BlogReleaseMediaFixture::bytes(), file_get_contents($f->leaf));
                test_assert_same($managed, is_link($f->configured));
            } finally { $f->close(); }
        }
    },
    'Blog photo reader uses one scoped inventory for each owned image in a batch' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            $second = BlogReleaseMediaFixture::bytes() . 'second fixture';
            $secondPath = dirname($f->leaf) . '/second.png';
            file_put_contents($secondPath, $second);
            $f->pdo->exec("INSERT INTO website_assets VALUES (3,20,'/uploads/service-10/second.png')");
            $reader = new BlogReleaseMedia($f->app);
            test_assert_same(BlogReleaseMediaFixture::bytes(), $reader->snapshot(1, 20, 10, '')['bytes']);
            $photo = $reader->snapshot(3, 20, 10, '');
            test_assert_same($second, $photo['bytes']);
            test_assert_same(3, $photo['binding']['asset_id']);
            test_assert_same(hash('sha256', $second), $photo['binding']['sha256']);
            test_assert_true(link($secondPath, dirname($f->leaf) . '/local-alias.png'));
            test_assert_throws(fn () => $reader->snapshot(3, 20, 10, ''), RuntimeException::class, 'photo');
        } finally { $f->close(); }
    },
    'Blog photo reader keeps asset website service and literal path fences' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            foreach ([[2,20,10], [1,21,10], [1,20,11], [99,20,10]] as [$asset,$website,$service]) {
                test_assert_throws(fn () => $f->snapshot($asset,$website,$service), RuntimeException::class);
            }
            foreach (['/uploads/service-100/photo.png','/uploads/service-10/../photo.png',
                '/uploads/service-10/nested/photo.png','/uploads/service-10/photo.svg',
                '/uploads/service-10/photo.png/','/uploads/service-10/photo.png' . "\0",
                'https://external.invalid/photo.png','/uploads/service-10/é.png'] as $path) {
                $f->path($path);
                test_assert_throws(fn () => $f->snapshot(), RuntimeException::class);
            }
        } finally { $f->close(); }
    },
    'Blog photo reader rejects descendant links nonregular missing corrupt and overlimit files' => static function (): void {
        foreach (['leaf-link','service-link','sibling-link','directory','missing','empty','corrupt','mime','oversize'] as $fault) {
            $f = new BlogReleaseMediaFixture(true);
            try {
                if ($fault === 'leaf-link') { rename($f->leaf,$f->leaf . '.real'); symlink($f->leaf . '.real',$f->leaf); }
                elseif ($fault === 'service-link') { $directory = dirname($f->leaf); rename($directory,$directory . '-real'); symlink($directory . '-real',$directory); }
                elseif ($fault === 'sibling-link') { mkdir($f->uploads . '/service-11'); $other = $f->uploads . '/service-11/photo.png'; file_put_contents($other, BlogReleaseMediaFixture::bytes()); unlink($f->leaf); symlink($other,$f->leaf); }
                elseif ($fault === 'directory') { unlink($f->leaf); mkdir($f->leaf); }
                elseif ($fault === 'missing') { unlink($f->leaf); }
                elseif ($fault === 'mime') { rename($f->leaf,dirname($f->leaf) . '/photo.jpg'); $f->path('/uploads/service-10/photo.jpg'); }
                else { file_put_contents($f->leaf, match ($fault) { 'empty' => '', 'corrupt' => 'not a photo', default => BlogReleaseMediaFixture::bytes() . str_repeat('x',2097153 - strlen(BlogReleaseMediaFixture::bytes())) }); }
                test_assert_throws(fn () => $f->snapshot(), RuntimeException::class, 'photo');
            } finally { $f->close(); }
        }
    },
    'Blog photo size and MIME validation contract remains unchanged at the exact byte boundary' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            $bytes = BlogReleaseMediaFixture::bytes() . str_repeat('x',2097152 - strlen(BlogReleaseMediaFixture::bytes()));
            test_assert_true(BlogReleaseMedia::validImage($bytes,'png'));
            file_put_contents($f->leaf,$bytes);
            test_assert_same($bytes,$f->snapshot()['bytes']);
            test_assert_true(!BlogReleaseMedia::validImage($bytes . 'x','png'));
            test_assert_true(!BlogReleaseMedia::validImage(BlogReleaseMediaFixture::bytes(),'jpg'));
            test_assert_true(!BlogReleaseMedia::validImage(BlogReleaseMediaFixture::bytes(),'jpeg'));
            test_assert_true(!BlogReleaseMedia::validImage('', 'png'));
        } finally { $f->close(); }
    },
    'Blog photo reader rejects deterministic identical-byte root directory and leaf swaps around descriptor reads' => static function (): void {
        // Real child processes confine namespace interception to each single read, without timing races.
        $code = <<<'CHILD'
        namespace App\Services {
            function fopen(string $filename,string $mode):mixed {
                if (($GLOBALS['blog_phase'] ?? '') === 'open') { ($GLOBALS['blog_hook'])(); }
                return \fopen($filename,$mode);
            }
            function stream_get_contents($stream,int $length):string|false {
                $bytes = \stream_get_contents($stream,$length);
                if (($GLOBALS['blog_phase'] ?? '') === 'read') { ($GLOBALS['blog_hook'])(); }
                return $bytes;
            }
        }
        namespace {
        CHILD;
        $code .= 'require ' . var_export(dirname(__DIR__) . '/bootstrap.php',true) . ';require '
            . var_export(dirname(__DIR__) . '/Support/BlogReleaseMediaFixture.php',true) . ';';
        $code .= <<<'CHILD'
            $f = new Tests\Support\BlogReleaseMediaFixture(true);
            try {
                $fault = $argv[1]; $GLOBALS['blog_phase'] = $argv[2]; $mutated = false;
                $before = $f->pdo->query('SELECT * FROM website_assets')->fetchAll();
                $GLOBALS['blog_hook'] = static function () use ($f,$fault,&$mutated):void {
                    unset($GLOBALS['blog_phase']);
                    if ($fault === 'root') {
                        $target = $f->root . '/replacement'; mkdir($target . '/service-10',0700,true);
                        file_put_contents($target . '/service-10/photo.png',Tests\Support\BlogReleaseMediaFixture::bytes());
                        unlink($f->configured); symlink($target,$f->configured);
                    } elseif ($fault === 'root-directory') {
                        rename($f->uploads,$f->uploads . '-old'); mkdir($f->uploads,0700);
                        rename($f->uploads . '-old/service-10',$f->uploads . '/service-10');
                    } elseif ($fault === 'directory') {
                        $directory = dirname($f->leaf); rename($directory,$directory . '-old'); mkdir($directory,0700);
                        rename($directory . '-old/photo.png',$f->leaf);
                    } else {
                        rename($f->leaf,$f->leaf . '.old'); file_put_contents($f->leaf,Tests\Support\BlogReleaseMediaFixture::bytes());
                    }
                    $mutated = true;
                };
                $rejected = false;
                try { $f->snapshot(); } catch (RuntimeException) { $rejected = true; }
                echo json_encode(['mutated' => $mutated,'rejected' => $rejected,
                    'unchanged' => $before === $f->pdo->query('SELECT * FROM website_assets')->fetchAll()],JSON_THROW_ON_ERROR);
            } finally { $f->close(); }
        }
        CHILD;
        foreach (['root','root-directory','directory','leaf'] as $fault) {
            foreach (['open','read'] as $phase) {
                $process = proc_open([PHP_BINARY,'-r',$code,$fault,$phase],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
                test_assert_true(is_resource($process)); fclose($pipes[0]);
                $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                test_assert_same(0,proc_close($process)); test_assert_same('',$errors);
                test_assert_same(['mutated' => true,'rejected' => true,'unchanged' => true],json_decode($output,true,8,JSON_THROW_ON_ERROR),$fault . '/' . $phase);
            }
        }
    },
];
