<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminCatalogFixture.php';
set_error_handler(static function(int $level,string $message,string $file,int $line):never{throw new ErrorException($message,0,$level,$file,$line);});
$fixture=new Tests\Support\AdminCatalogFixture();
try {
    $fixture->app->router()->get('/templates/{id}/preview', static fn (App\Http\Request $request, App\Application $app) =>
        (new App\Controllers\TemplatePreviewController($app))->show($request));
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        if (($input['control'] ?? '') === 'starter-library') {
            $fixture->pdo->exec('DELETE FROM template_pages; DELETE FROM templates');
            $fixture->app->templates()->seedDefaults();
        }
        if (($input['control'] ?? '') === 'library-edge-cases') {
            $fixture->app->templates()->createTemplate([
                'name' => 'Café <weekend> & Co.', 'category' => 'Art studio', 'is_active' => 0,
                'description' => 'Meet an illustrator in person.',
            ] + Tests\Support\AdminCatalogFixture::template(), 1);
            $fixture->pdo->prepare('INSERT INTO templates (name, category, description, theme_json, is_active) VALUES (?, ?, ?, ?, 0)')
                ->execute([str_repeat('WideWord', 25), 'Other', '<img src=x onerror="alert(1)">', '{}']);
        }
        if(array_key_exists('fault',$input))$fixture->app->fault=(string)$input['fault'];
        if(array_key_exists('actor',$input))$fixture->identity->actorId=$input['actor'];
        $response=isset($input['path'])?$fixture->send((string)($input['method']??'GET'),(string)$input['path'],(array)($input['form']??[])):['state'=>$fixture->state()];
        echo json_encode($response,JSON_THROW_ON_ERROR)."\n";fflush(STDOUT);
    }
}finally{$fixture->close();}
