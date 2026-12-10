<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

$fixture = new Tests\Support\BuilderSocialLinksFixture();
try {
    $app = $fixture->application();
    $service = new App\Services\BuilderService($app);
    $render = new ReflectionMethod($service,'renderFormSectionHtml');
    $section = ['type'=>'form','enabled'=>true,'heading'=>'Synthetic contact','submit_label'=>'Send message'];
    $page = ['id'=>$fixture->contactPageId];
    $site = ['id'=>20];
    $live = (string)$render->invoke($service,$section,$page,$site,false);
    $preview = (string)$render->invoke($service,$section,$page,$site,true);
    echo json_encode([
        'live'=>'<!doctype html><html><head><title>Private form fixture</title></head><body>'
            .str_replace('<form ','<form target="sink" ',$live).'<iframe name="sink" title="Synthetic reply"></iframe></body></html>',
        'preview'=>$preview,
        'action'=>rtrim((string)$app->config('url'),'/').'/forms/submit/20/'.$fixture->contactPageId,
    ],JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
