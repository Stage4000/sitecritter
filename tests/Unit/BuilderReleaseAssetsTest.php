<?php

declare(strict_types=1);

use App\Services\BuilderReleaseAssets;
use Tests\Support\BlogReleaseMediaFixture;
require_once dirname(__DIR__) . '/Support/BuilderReleaseAssetsFixture.php';

return [
    'Builder snapshots reject malformed saved inventory metadata before capturing a photo' => static function (): void {
        $fixture = new BlogReleaseMediaFixture(true);
        try {
            $artifact = builder_release_asset_snapshot($fixture);
            $assets = new BuilderReleaseAssets($fixture->app);
            $path = '/uploads/service-10/photo.png';
            $row = ['website_id' => 20, 'public_path' => $path];
            $context = ['service' => ['id' => 10], 'website' => ['id' => 20, 'assets' => [$row]]];
            $artifact['files'] = ['index.html' => '<img src="' . $path . '">'];
            BuilderReleaseAssets::verify($assets->snapshot($artifact, $context));
            $matching = $context;
            $matching['website']['assets'][] = $row;
            test_assert_same($assets->snapshot($artifact, $context), $assets->snapshot($artifact, $matching));
            foreach (['invalid', [$row, ['website_id' => 21, 'public_path' => $path]], [['website_id' => 20, 'public_path' => 10]]] as $records) {
                $invalid = $context;
                $invalid['website']['assets'] = $records;
                test_assert_throws(fn () => $assets->snapshot($artifact, $invalid), RuntimeException::class, 'upload inventory is invalid');
            }
            $invalid = $context;
            $invalid['service']['id'] = null;
            test_assert_throws(fn () => $assets->snapshot($artifact, $invalid), RuntimeException::class, 'verified checked website');
            $artifact['manifestJson'] = '"not a release manifest"';
            test_assert_throws(fn () => $assets->snapshot($artifact, $context), RuntimeException::class, 'Release manifest is invalid');
        } finally { $fixture->close(); }
    },
    'Builder release inventory requires the recorded byte length and exact digest' => static function (): void {
        $fixture = new BlogReleaseMediaFixture(true);
        try {
            $artifact = builder_release_asset_snapshot($fixture);
            BuilderReleaseAssets::verify($artifact);
            $manifest = json_decode($artifact['manifestJson'], true, 32, JSON_THROW_ON_ERROR);
            $entry = $manifest['files']['index.html'];
            foreach ([
                ['size' => (string) $entry['size'], 'sha256' => $entry['sha256']],
                ['size' => $entry['size'], 'sha256' => str_repeat('0', 64)],
                ['sha256' => $entry['sha256'], 'size' => $entry['size']],
            ] as $invalid) {
                $changed = $manifest;
                $changed['files']['index.html'] = $invalid;
                $json = json_encode($changed, JSON_THROW_ON_ERROR);
                test_assert_throws(
                    static fn () => BuilderReleaseAssets::verify(['manifestJson' => $json, 'id' => hash('sha256', $json)] + $artifact),
                    RuntimeException::class,
                    'Release file checksum or path mismatch.',
                );
            }
        } finally {
            $fixture->close();
        }
    },
    'Builder immutable photos preserve structured copy quotations alternative text and nonimage references byte for byte' => static function (): void {
        foreach ([false, true] as $managed) {
            $f = new BlogReleaseMediaFixture($managed);
            try {
                $source = 'https://platform.example.test/uploads/service-10/photo.png';
                $copy = 'Authored image reference: ' . $source;
                $assets = [['website_id' => 20, 'public_path' => '/uploads/service-10/photo.png']];
                $app = new App\Application(['url' => 'https://platform.example.test', 'paths' => ['uploads' => $f->configured]]);
                $blocks = App\Services\BuilderBlockStack::parse(json_encode([
                    ['type' => 'cards', 'items' => [['heading' => 'Synthetic card', 'body' => $copy, 'image_url' => '/uploads/service-10/photo.png', 'image_alt' => $copy]]],
                    ['type' => 'process', 'steps' => [['heading' => 'Synthetic process', 'body' => $copy]]],
                    ['type' => 'testimonials', 'quotes' => [['quote' => $copy, 'name' => 'Synthetic attribution', 'image_url' => '/uploads/service-10/photo.png', 'image_alt' => $copy]]],
                ], JSON_THROW_ON_ERROR), $assets, 'https://platform.example.test');
                $quality = (new App\Services\BuilderQualityPolicy())->evaluatePage(['version' => 2, 'sections' => $blocks], $f->configured, 10);
                test_assert_same(false, $quality['publish_blocked']);
                $builder = new App\Services\BuilderService($app);
                $render = new ReflectionMethod($builder, 'renderStructuredBlock');
                $html = '<!doctype html><html><body>';
                foreach ($blocks as $block) { $html .= $render->invoke($builder, $block, ['id' => 20, 'assets' => $assets]); }
                $html .= '<a href="' . $source . '" data-image="' . $source . '">Authored link</a></body></html>';
                $base = builder_release_asset_snapshot($f);
                $base['files'] = ['index.html' => $html];
                $release = (new BuilderReleaseAssets($app))->snapshot($base, ['service' => ['id' => 10], 'website' => ['id' => 20, 'assets' => $assets]]);
                BuilderReleaseAssets::verify($release);
                $media = '/media/' . hash('sha256', BlogReleaseMediaFixture::bytes()) . '.png';
                // Only these two exact attribute tokens may differ from saved preview.
                $expected = str_replace('src="' . $source . '"', 'src="' . $media . '"', $html);
                test_assert_same($expected, $release['files']['index.html']);
                test_assert_same(5, substr_count($release['files']['index.html'], $copy));
                test_assert_same(BlogReleaseMediaFixture::bytes(), $release['files'][ltrim($media, '/')]);
            } finally { $f->close(); }
        }
    },
    'Builder photo rewriting preserves raw markup while recognizing repeated escaped single and unquoted image attributes' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            $source = '/uploads/service-10/photo.png';
            $foreign = 'https://foreign.example.test/uploads/not-owned.png';
            $template = '<!doctype html><html><head><title>Authored ' . $source . '</title>'
                . '<style>/* <img src="' . $foreign . '"> ' . $source . ' */</style></head><body>'
                . '<!-- <img src="' . $foreign . '"> ' . $source . ' -->'
                . '<script>const markup = \'<img src="' . $foreign . '">\'; const url = "' . $source . '";</script>'
                . '<div data-note=\'<img src="' . $foreign . '">\'>' . $source . '</div>'
                . '<img src="%ONE%" alt="' . $source . '" data-src="' . $source . '">'
                . "<IMG SRC='%TWO%' title='" . $source . "'>"
                . '<img src=%THREE% alt=authored>'
                . '<img src="%FOUR%" src="' . $foreign . '" alt="duplicate inactive src stays unchanged">'
                . '<img alt="no src; ' . $source . '"><p>' . $source . '</p></body></html>';
            $html = strtr($template, ['%ONE%' => $source, '%TWO%' => '&#47;uploads&#x2F;service-10/photo.png',
                '%THREE%' => $source, '%FOUR%' => $source . '?one=1&amp;two=2']);
            $base = builder_release_asset_snapshot($f);
            $base['files'] = ['index.html' => $html];
            $release = (new BuilderReleaseAssets($f->app))->snapshot($base, ['service' => ['id' => 10],
                'website' => ['id' => 20, 'assets' => [['website_id' => 20, 'public_path' => $source]]]]);
            BuilderReleaseAssets::verify($release);
            $media = '/media/' . hash('sha256', BlogReleaseMediaFixture::bytes()) . '.png';
            test_assert_same(strtr($template, array_fill_keys(['%ONE%', '%TWO%', '%THREE%', '%FOUR%'], $media)), $release['files']['index.html']);
            test_assert_same(['index.html', ltrim($media, '/')], array_keys($release['files']));
        } finally { $f->close(); }
    },
    'Builder photo rewriting refuses ambiguous DOM token agreement or incomplete attributes before capturing bytes' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            $base = builder_release_asset_snapshot($f);
            $context = ['service' => ['id' => 10], 'website' => ['id' => 20,
                'assets' => [['website_id' => 20, 'public_path' => '/uploads/service-10/photo.png']]]];
            $base['files'] = ['index.html' => '<img src="https://foreign.example.test/uploads/not-owned.png" src="/uploads/service-10/photo.png">'];
            test_assert_throws(fn () => (new BuilderReleaseAssets($f->app))->snapshot($base, $context), RuntimeException::class, 'foreign origin');
            // libxml treats this textarea's tag-looking content differently from
            // HTML raw-text rules. Refuse rather than guessing which spans to edit.
            $base['files'] = ['index.html' => '<textarea><img src="/uploads/service-10/photo.png"></textarea>'];
            unlink($f->leaf); // An attempted image read would fail with a different error.
            test_assert_throws(fn () => (new BuilderReleaseAssets($f->app))->snapshot($base, $context), RuntimeException::class, 'safely matched');
            foreach (['<img src="/uploads/service-10/photo.png', '<!--><img src="/uploads/service-10/photo.png">-->', '<!---><img src="/uploads/service-10/photo.png">-->'] as $ambiguous) {
                $base['files'] = ['index.html' => $ambiguous];
                test_assert_throws(fn () => (new BuilderReleaseAssets($f->app))->snapshot($base, $context), RuntimeException::class, 'safely read');
            }
        } finally { $f->close(); }
    },
    'Builder release photo capture accepts direct and managed roots with identical verified immutable inventories' => static function (): void {
        $previous = null;
        foreach ([false, true] as $managed) {
            $f = new BlogReleaseMediaFixture($managed);
            try {
                $before = $f->pdo->query('SELECT * FROM website_assets')->fetchAll();
                $artifact = builder_release_asset_snapshot($f); BuilderReleaseAssets::verify($artifact);
                $media = 'media/' . hash('sha256', BlogReleaseMediaFixture::bytes()) . '.png';
                test_assert_same(BlogReleaseMediaFixture::bytes(), $artifact['files'][$media]);
                test_assert_true(str_contains($artifact['files']['index.html'], 'src="/' . $media . '"'));
                test_assert_true(!str_contains($artifact['files']['index.html'], '/uploads/'));
                if ($previous !== null) { test_assert_same($previous, $artifact); }
                $previous = $artifact;
                test_assert_same($before, $f->pdo->query('SELECT * FROM website_assets')->fetchAll());
                test_assert_same($managed, is_link($f->configured));
                unlink($f->leaf); test_assert_same(BlogReleaseMediaFixture::bytes(), $artifact['files'][$media]);
                BuilderReleaseAssets::verify($artifact);
            } finally { $f->close(); }
        }
    },
    'Builder photo capture rejects tenant path origin descendant links nonregular and invalid image bytes' => static function (): void {
        foreach (['leaf-link','owned-alias','service-link','sibling-link','directory','fifo','missing','empty','corrupt','mime','oversize','foreign-site','foreign-service','foreign-origin','traversal'] as $fault) {
            $f = new BlogReleaseMediaFixture(true);
            try {
                $source = null; $assets = null;
                if ($fault === 'leaf-link') { rename($f->leaf,$f->leaf . '.real'); symlink($f->leaf . '.real',$f->leaf); }
                elseif ($fault === 'owned-alias') { test_assert_true(link($f->leaf, dirname($f->leaf) . '/local-alias.png')); }
                elseif ($fault === 'service-link') { $directory = dirname($f->leaf); rename($directory,$directory . '-real'); symlink($directory . '-real',$directory); }
                elseif ($fault === 'sibling-link') { mkdir($f->uploads . '/service-11'); $other=$f->uploads . '/service-11/photo.png'; file_put_contents($other,BlogReleaseMediaFixture::bytes()); unlink($f->leaf); symlink($other,$f->leaf); }
                elseif ($fault === 'directory') { unlink($f->leaf); mkdir($f->leaf); }
                elseif ($fault === 'fifo') { unlink($f->leaf); test_assert_true(posix_mkfifo($f->leaf,0600)); }
                elseif ($fault === 'missing') { unlink($f->leaf); }
                elseif ($fault === 'mime') { rename($f->leaf,dirname($f->leaf) . '/photo.jpg'); $source='/uploads/service-10/photo.jpg'; }
                elseif ($fault === 'foreign-site') { $assets=[['website_id'=>21,'public_path'=>'/uploads/service-10/photo.png']]; }
                elseif ($fault === 'foreign-service') { $source='/uploads/service-11/photo.png'; }
                elseif ($fault === 'foreign-origin') { $source='https://foreign.example.test/uploads/service-10/photo.png'; }
                elseif ($fault === 'traversal') { $source='/uploads/service-10/../service-10/photo.png'; }
                else { file_put_contents($f->leaf,match($fault){'empty'=>'','corrupt'=>'not a photo',default=>BlogReleaseMediaFixture::bytes() . str_repeat('x',2097153-strlen(BlogReleaseMediaFixture::bytes()))}); }
                test_assert_throws(fn()=>builder_release_asset_snapshot($f,$source,$assets),RuntimeException::class,'referenced upload');
            } finally { $f->close(); }
        }
    },
    'Builder immutable photo limits accept two mebibytes per image and retain the six mebibyte release cap' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            $bytes=BlogReleaseMediaFixture::bytes() . str_repeat('x',2097152-strlen(BlogReleaseMediaFixture::bytes()));
            file_put_contents($f->leaf,$bytes);
            $artifact=builder_release_asset_snapshot($f); BuilderReleaseAssets::verify($artifact);
            test_assert_same($bytes,$artifact['files']['media/' . hash('sha256',$bytes) . '.png']);
            $html=''; $assets=[];
            foreach (['a','b','c'] as $index=>$name) {
                $data=substr($bytes,0,-1) . $name; file_put_contents(dirname($f->leaf) . '/' . $name . '.png',$data);
                $path='/uploads/service-10/' . $name . '.png'; $assets[]=['website_id'=>20,'public_path'=>$path]; $html.='<img src="' . $path . '">';
            }
            $base=builder_release_asset_snapshot($f);
            $base['files']=['index.html'=>$html];
            test_assert_throws(fn()=>(new BuilderReleaseAssets($f->app))->snapshot($base,['service'=>['id'=>10],'website'=>['id'=>20,'assets'=>$assets]]),RuntimeException::class,'six-megabyte');
            // Reusing an image adds markup but does not count its bytes twice.
            // Start exactly at the cap, then exercise rounding across a KB boundary.
            $base['files']['index.html'] .= '<img src="/uploads/service-10/a.png">';
            $snapshot = new BuilderReleaseAssets($f->app);
            $context = ['service'=>['id'=>10], 'website'=>['id'=>20, 'assets'=>$assets]];
            $rewritten = str_repeat('<img src="/media/' . str_repeat('0', 64) . '.png">', 4);
            $last = dirname($f->leaf) . '/c.png';
            file_put_contents($last, substr($bytes, 0, 2097152 - strlen($rewritten)));
            $full = $snapshot->snapshot($base, $context);
            test_assert_same(6291456, array_sum(array_map('strlen', $full['files'])));
            test_assert_same(4, count($full['files']));
            foreach ([1 => 1, 1000 => 1, 1001 => 2] as $excess => $kb) {
                $over = $base;
                $over['files']['index.html'] .= str_repeat(' ', $excess);
                test_assert_throws(
                    fn() => $snapshot->snapshot($over, $context),
                    RuntimeException::class,
                    'Reduce the total by at least ' . $kb . ' KB. Replace a large photo'
                );
            }
            test_assert_same($full['id'], $snapshot->snapshot($base, $context)['id']);
        } finally { $f->close(); }
    },
    'Builder immutable photo capture rejects deterministic identical-byte root directory and leaf swaps around descriptor reads' => static function (): void {
        // Real child processes confine namespace interception to each single read, without timing races.
        $code = <<<'CHILD'
        namespace App\Services {
            function fopen(string $filename,string $mode):mixed {
                if (($GLOBALS['builder_phase'] ?? '') === 'open') { ($GLOBALS['builder_hook'])(); }
                return \fopen($filename,$mode);
            }
            function stream_get_contents($stream,int $length):string|false {
                $bytes = \stream_get_contents($stream,$length);
                if (($GLOBALS['builder_phase'] ?? '') === 'read') { ($GLOBALS['builder_hook'])(); }
                return $bytes;
            }
        }
        namespace {
        CHILD;
        $code .= 'require ' . var_export(dirname(__DIR__) . '/bootstrap.php',true) . ';require '
            . var_export(dirname(__DIR__) . '/Support/BuilderReleaseAssetsFixture.php',true) . ';';
        $code .= <<<'CHILD'
            $f = new Tests\Support\BlogReleaseMediaFixture(true);
            try {
                $fault = $argv[1]; $GLOBALS['builder_phase'] = $argv[2]; $mutated = false;
                $before = $f->pdo->query('SELECT * FROM website_assets')->fetchAll();
                $GLOBALS['builder_hook'] = static function () use ($f,$fault,&$mutated):void {
                    unset($GLOBALS['builder_phase']);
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
                try { builder_release_asset_snapshot($f); } catch (RuntimeException) { $rejected = true; }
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
