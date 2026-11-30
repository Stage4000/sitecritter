<?php
declare(strict_types=1);
namespace Tests\Support;

use Closure;
use RuntimeException;
use Throwable;

/** Disposable test support only. Not a production writer or a concurrent path-security boundary. */
final class BlogArtifactFixtureWriter
{
    private string $root;
    private array $owned=[];
    public function __construct()
    {
        $this->root=sys_get_temp_dir().'/sitecritter-blog-artifact-'.bin2hex(random_bytes(12));
        if(!mkdir($this->root,0700)){throw new RuntimeException('Fixture root creation failed.');}
    }
    public function root():string{return $this->root;}
    /** Write callback receives an exclusive file resource and bytes, returns bytes written (or false). */
    public function stage(array $artifact,?Closure $write=null):string
    {
        $this->validate($artifact);
        if (!self::isCanonicalDirectory($this->root)) {
            throw new RuntimeException('Fixture root changed.');
        }
        $directory=$this->root.'/'.$artifact['releaseId'];
        if(file_exists($directory)||is_link($directory)){throw new RuntimeException('Existing artifact must not be overwritten.');}
        if(!mkdir($directory,0700)){throw new RuntimeException('Artifact directory creation failed.');}
        $this->owned[]=$directory;
        try{
            foreach($artifact['files'] as $path=>$bytes){
                $parent=dirname($directory.'/'.$path);
                if($parent!==$directory && !is_dir($parent) && !mkdir($parent,0700)){throw new RuntimeException('Fixture subdirectory failed.');}
                if (!self::isCanonicalDirectory($parent)) {
                    throw new RuntimeException('Fixture path changed.');
                }
                $file=$directory.'/'.$path;$stream=fopen($file,'xb');if($stream===false){throw new RuntimeException('Exclusive fixture file creation failed.');}
                try{$written=$write?$write($stream,$bytes):fwrite($stream,$bytes);if($written!==strlen($bytes)||!fflush($stream)){throw new RuntimeException('Incomplete fixture write.');}}
                finally{if(!fclose($stream)){throw new RuntimeException('Fixture close failed.');}}
                $actual=file_get_contents($file);if($actual===false || strlen($actual)!==$artifact['manifest'][$path]['size'] || hash('sha256',$actual)!==$artifact['manifest'][$path]['sha256']){throw new RuntimeException('Fixture output verification failed.');}
            }
            return $directory;
        }catch(Throwable $error){$this->removeOwned($directory);throw $error;}
    }
    private static function isCanonicalDirectory(string $path): bool
    {
        return !is_link($path) && is_dir($path) && realpath($path) === str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    private function validate(array $artifact):void
    {
        if(!isset($artifact['releaseId'],$artifact['files'],$artifact['manifest'],$artifact['manifestJson']) || !is_string($artifact['releaseId']) || !preg_match('/^[a-f0-9]{64}$/D',$artifact['releaseId']) || !is_array($artifact['files']) || !is_array($artifact['manifest']) || !is_string($artifact['manifestJson'])){throw new RuntimeException('Malformed fixture artifact.');}
        $files=$artifact['files'];if(count($files)<1 || count($files)>101 || !array_key_exists('index.html',$files)){throw new RuntimeException('Invalid artifact file count.');}
        $manifest=[];$total=0;
        foreach($files as $path=>$bytes){
            if(!is_string($path)||!is_string($bytes)||!preg_match('~^(?:index\.html|[a-z0-9]+(?:-[a-z0-9]+)*/index\.html)$~D',$path)||strlen($path)>161){throw new RuntimeException('Invalid artifact path or bytes.');}
            $total+=strlen($bytes);if(strlen($bytes)>524288 || $total>6*1024*1024){throw new RuntimeException('Artifact too large.');}
            $manifest[$path]=['sha256'=>hash('sha256',$bytes),'size'=>strlen($bytes)];
        }
        ksort($manifest,SORT_STRING);$metadata=json_decode($artifact['manifestJson'],true,512,JSON_THROW_ON_ERROR);
        if(!is_array($metadata)||($metadata['files']??null)!==$manifest){throw new RuntimeException('Artifact metadata mismatch.');}
        $json=json_encode($metadata,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if($artifact['manifest']!==$manifest || $artifact['manifestJson']!==$json || !hash_equals(hash('sha256',$json),$artifact['releaseId'])){throw new RuntimeException('Artifact manifest mismatch.');}
    }
    private function removeOwned(string $directory):void
    {
        if(!in_array($directory,$this->owned,true)){throw new RuntimeException('Unowned fixture path.');}
        if(is_link($directory)){throw new RuntimeException('Fixture directory replaced; cleanup refused.');}
        if(!is_dir($directory)){return;}
        foreach(scandir($directory)?:[] as $name){if($name==='.'||$name==='..'){continue;}$path=$directory.'/'.$name;
            if(is_link($path)){if(!unlink($path)){throw new RuntimeException('Fixture link cleanup failed.');}continue;}
            if(is_dir($path)){foreach(scandir($path)?:[] as $child){if($child==='.'||$child==='..'){continue;}$leaf=$path.'/'.$child;if(is_dir($leaf)&&!is_link($leaf)){throw new RuntimeException('Unexpected fixture directory; cleanup refused.');}if(!unlink($leaf)){throw new RuntimeException('Fixture leaf cleanup failed.');}}if(!rmdir($path)){throw new RuntimeException('Fixture directory cleanup failed.');}}
            elseif(!unlink($path)){throw new RuntimeException('Fixture cleanup failed.');}
        }
        if(!rmdir($directory)){throw new RuntimeException('Artifact cleanup failed.');}
    }
    public function cleanup():void
    {
        if (!self::isCanonicalDirectory($this->root)) {
            throw new RuntimeException('Fixture root changed; cleanup refused.');
        }
        foreach($this->owned as $directory){$this->removeOwned($directory);}
        // Never remove unowned files introduced by a test or another process.
        if((scandir($this->root)?:[])!==['.','..']){throw new RuntimeException('Unowned fixture entries remain.');}
        if(!rmdir($this->root)){throw new RuntimeException('Fixture root cleanup failed.');}
    }
}
