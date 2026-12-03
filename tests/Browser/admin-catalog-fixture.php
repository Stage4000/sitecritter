<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminCatalogFixture.php';
set_error_handler(static function(int $level,string $message,string $file,int $line):never{throw new ErrorException($message,0,$level,$file,$line);});
$fixture=new Tests\Support\AdminCatalogFixture();
try {
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        if(array_key_exists('fault',$input))$fixture->app->fault=(string)$input['fault'];
        if(array_key_exists('actor',$input))$fixture->identity->actorId=$input['actor'];
        $response=isset($input['path'])?$fixture->send((string)($input['method']??'GET'),(string)$input['path'],(array)($input['form']??[])):['state'=>$fixture->state()];
        echo json_encode($response,JSON_THROW_ON_ERROR)."\n";fflush(STDOUT);
    }
}finally{$fixture->close();}
