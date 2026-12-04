<?php

declare(strict_types=1);

use App\Services\BuilderReleaseAssets;
use Tests\Support\BlogReleaseMediaFixture;
require_once dirname(__DIR__) . '/Support/BuilderReleaseAssetsFixture.php';

return [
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
        foreach (['leaf-link','service-link','sibling-link','directory','fifo','missing','empty','corrupt','mime','oversize','foreign-site','foreign-service','foreign-origin','traversal'] as $fault) {
            $f = new BlogReleaseMediaFixture(true);
            try {
                $source = null; $assets = null;
                if ($fault === 'leaf-link') { rename($f->leaf,$f->leaf . '.real'); symlink($f->leaf . '.real',$f->leaf); }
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
