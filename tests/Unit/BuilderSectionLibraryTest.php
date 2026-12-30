<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Services\BuilderBlockStack;
use App\Services\BuilderSectionAccessChanged;
use App\Services\BuilderSectionConflict;
use App\Services\BuilderSectionLibrary;
use App\Services\BuilderSectionValidationException;
use App\Services\CustomerSupportGrants;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__).'/Support/BuilderSectionLibraryFixture.php';

function builder_sections_unit(callable $work):void
{
    $fixture=new BuilderSectionLibraryFixture();
    try {$work($fixture,new BuilderSectionLibrary($fixture->app));}
    finally {$fixture->close();}
}
function builder_sections_rows(PDO $pdo):array
{
    $rows=[];
    foreach(['websites','website_pages','website_page_revisions','website_assets','website_builder_releases','website_redirect_drafts',
        'service_events','jobs','website_builder_sections','website_builder_section_operations','audit_logs'] as $table) {
        $rows[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $rows;
}
function builder_sections_source(BuilderSectionLibraryFixture $fixture):array
{
    $rows=builder_sections_rows($fixture->pdo);
    unset($rows['website_builder_sections'],$rows['website_builder_section_operations'],$rows['audit_logs']);
    $rows['photo']=is_file($fixture->photo)?hash_file('sha256',$fixture->photo):null;
    return $rows;
}
function builder_sections_key(string $name):string {return hash('sha256','sections-unit-'.$name);}
function builder_sections_capture(BuilderSectionLibraryFixture $fixture,string $name,string $key,int $position=0):array
{
    $model=new BuilderSectionLibrary($fixture->app);$page=$fixture->source->source->homePageId;
    $context=$model->captureContext(1,10,1,$page,$position);
    return $model->capture(1,10,1,$page,$context['source']['currentRevisionId'],$position,$context['candidate']['hash'],$name,$key,true);
}
function builder_sections_input(BuilderSectionLibraryFixture $fixture,string $name,string $key,int $position=0):array
{
    $context=(new BuilderSectionLibrary($fixture->app))->captureContext(1,10,1,$fixture->source->source->homePageId,$position);
    return ['_csrf'=>'section-library-token','source_page'=>(string)$context['source']['id'],
        'source_revision'=>(string)$context['source']['currentRevisionId'],'position'=>(string)$position,
        'source_hash'=>$context['candidate']['hash'],'name'=>$name,'operation_key'=>$key,'confirm'=>'1'];
}
/** Read the actual native form, including only successful checked controls. */
function builder_sections_native_form(string $html,string $action,string $purpose=''):array
{
    $previous=libxml_use_internal_errors(true);$document=new DOMDocument();$document->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($previous);
    $xpath=new DOMXPath($document);$query='//form[@action="'.$action.'"]';
    if($purpose!=='')$query.='[.//input[@name="action" and @value="'.$purpose.'"]]';
    $form=$xpath->query($query)->item(0);test_assert_true($form instanceof DOMElement,'Original native form is present.');$values=[];$editable=false;
    foreach($xpath->query('.//input[@name]',$form) as $input) {
        $name=$input->getAttribute('name');$type=$input->getAttribute('type');
        if($type==='checkbox'&&!$input->hasAttribute('checked'))continue;
        $values[$name]=$input->getAttribute('value');
        if($name==='name'&&$type!=='hidden'&&!$input->hasAttribute('disabled'))$editable=true;
    }
    return ['values'=>$values,'nameEditable'=>$editable];
}


trait BuilderSectionsUnitFaults
{
    public string $commitFault='';
    public function commit():bool
    {
        $fault=$this->commitFault;$this->commitFault='';
        if($fault==='before')return false;
        $value=parent::commit();if($fault==='after')throw new RuntimeException('Synthetic commit acknowledgement loss.');return $value;
    }
}
if(class_exists('Pdo\\Sqlite')) {class BuilderSectionsUnitPdo extends Pdo\Sqlite {use BuilderSectionsUnitFaults;}}
else {class BuilderSectionsUnitPdo extends PDO {use BuilderSectionsUnitFaults;}}

return [
    'Builder overview offers My sections only to a direct owner, including after leaving assisted access' => static function (): void {
        builder_sections_unit(static function ($f): void {
            $builder = '/services/10/builder';
            $link = 'href="' . $builder . '/sections"';
            $before = builder_sections_rows($f->pdo);
            $overview = static fn() => $f->dispatch('GET', $builder);
            $direct = $overview();
            test_assert_same(200, $direct['status']);
            test_assert_same(1, substr_count($direct['body'], $link));
            $f->pdo->exec('ALTER TABLE users ADD COLUMN support_mode TEXT');
            foreach (['admin_switch', 'support'] as $mode) {
                $f->pdo->prepare('UPDATE users SET support_mode=? WHERE id=1')->execute([$mode]);
                $view = $overview();
                test_assert_same(200, $view['status']);
                test_assert_same(false, str_contains($view['body'], $link));
            }
            $f->pdo->exec('UPDATE users SET support_mode=NULL WHERE id=1');
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = null;
            test_assert_same(false, str_contains($overview()['body'], $link));
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            test_assert_true(str_contains($overview()['body'], $link));
            $f->identity->actor = 2;
            test_assert_same(false, str_contains($overview()['body'], $link));
            test_assert_same($before, builder_sections_rows($f->pdo));
        });
    },
    'Section placement binds an owner, site, section and public destination without changing either' => static function (): void {
        builder_sections_unit(static function ($f, $model): void {
            $id = builder_sections_capture($f, 'First visit timeline', builder_sections_key('use'), 1)['receipt']['sectionId'];
            $base = '/services/10/builder/sections';
            $contact = (int) $f->source->source->contactPageId;
            $revision = (int) $f->pdo->query("SELECT current_revision_id FROM website_pages WHERE id=$contact")->fetchColumn();
            $f->pdo->exec("UPDATE website_pages SET title='Useful %_! <contact>' WHERE id=$contact");
            $state = builder_sections_rows($f->pdo);
            $list = static fn(array $input) => $f->dispatch('GET', "$base/$id", [], $input + ['place' => '1']);
            $response = $list(['title' => '%_!']);
            test_assert_same(200, $response['status']);
            test_assert_same('private, no-store, max-age=0', $response['headers']['Cache-Control']);
            $body = $response['body'];
            test_assert_true(str_contains($body, "pages/$contact#design-use-$id-1-$revision"));
            test_assert_true(str_contains($body, 'Useful %_! &lt;contact&gt;'));
            test_assert_same(1, substr_count($body, 'Preview on page'));
            test_assert_same(false, str_contains($body, 'Listen first'));
            test_assert_true(str_contains($list(['title' => 'missing'])['body'], 'No matching pages'));
            test_assert_same(422, $list(['title' => []])['status']);
            test_assert_same(422, $list(['title' => str_repeat('界', 81)])['status']);
            test_assert_same(422, $list(['before' => '0'])['status']);
            $stale = $list(['place' => '2']);
            test_assert_same(409, $stale['status']);
            test_assert_true(str_contains($stale['body'], 'href="' . $base . '/' . $id . '">Review current section'));
            test_assert_same(false, str_contains($stale['body'], 'Preview on page'));
            test_assert_same(422, $list(['place' => '01'])['status']);
            $selection = ['format' => 'json', 'picker' => '1:1:10:20', 'picks' => "$id:1"];
            $read = static fn(array $input) => $f->dispatch('GET', $base, [], $input + $selection);
            $pin = ['destination' => "$contact:$revision"];
            $result = json_decode($read($pin)['body'], true, 32, JSON_THROW_ON_ERROR);
            test_assert_same($pin['destination'], $result['destination']);
            test_assert_same('Listen first', $result['sections'][0]['block']['steps'][0]['heading']);
            foreach (['01:1', '1:0', ['2:1'], '1:2,3:4', '3:3:3', '2:04', "1:1\n"] as $invalid) {
                test_assert_same(422, $read(['destination' => $invalid])['status']);
            }
            test_assert_same(422, $f->dispatch('GET', $base, [], ['format' => 'json'] + $pin)['status']);
            foreach (['1:' . $revision, "$contact:999", '999:1'] as $missing) {
                $denied = $read(['destination' => $missing]);
                test_assert_same(409, $denied['status']);
                test_assert_same(false, str_contains($denied['body'], 'First visit timeline'));
            }
            test_assert_same(403, $read(['picker' => '1:1:10:21'] + $pin)['status']);
            test_assert_same(409, $read(['picks' => "$id:2"] + $pin)['status']);
            test_assert_same($state, builder_sections_rows($f->pdo));
            $f->pdo->exec("UPDATE website_pages SET website_id=999 WHERE id=$contact");
            test_assert_same(409, $read($pin)['status']);
            test_assert_same(false, str_contains($list([])['body'], 'Useful %_!'));
            $f->pdo->exec("UPDATE website_pages SET website_id=20 WHERE id=$contact");
            $hide = $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
            $schema = ['version' => 2, 'sections' => [['type' => 'content', 'heading' => 'Secret section']], 'theme' => []];
            foreach (['{', str_repeat('a', 262145), json_encode($schema + ['page_access' => []]),
                json_encode($schema + ['page_access' => ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Ask.']])] as $raw) {
                $hide->execute([$raw, $revision]);
                test_assert_same(409, $read($pin)['status']);
                test_assert_same(false, str_contains($list([])['body'], "/pages/$contact#design-use-"));
                test_assert_same(false, str_contains($list([])['body'], 'Secret section'));
            }
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = null;
            test_assert_same(403, $list([])['status']);
            test_assert_same(403, $read($pin)['status']);
        });
    },
    'Section placement keeps title filters across pages, explains incompatible drafts and checks capture coordinates' => static function (): void {
        builder_sections_unit(static function ($f, $model): void {
            $section = builder_sections_capture($f, 'Consultation form', builder_sections_key('consultation'), 2)['receipt']['sectionId'];
            $page = $f->pdo->prepare('INSERT INTO website_pages (id, website_id, title, slug, current_revision_id) VALUES (?,20,?,?,?)');
            $revision = $f->pdo->prepare('INSERT INTO website_page_revisions (id, page_id, revision_number, content_json) VALUES (?,?,1,?)');
            $block = ['type' => 'content', 'heading' => 'Walks', 'body' => 'Bring a map.'];
            for ($id = 100; $id <= 127; $id++) {
                $page->execute([$id, $id === 126 ? 'Elsewhere' : "Rivers & Lakes $id", "/trip-$id", 1000 + $id]);
                $blocks = match ($id) {
                    100 => array_fill(0, 30, $block),
                    101 => [['type' => 'unknown', 'heading' => 'Other editor']],
                    102 => [['type' => 'form', 'heading' => 'Join us', 'enabled' => false]],
                    default => [$block],
                };
                $revision->execute([1000 + $id, $id, json_encode(['version' => 2, 'theme' => [], 'sections' => $blocks], JSON_THROW_ON_ERROR)]);
            }
            $before = builder_sections_rows($f->pdo);
            $base = '/services/10/builder/sections';
            $path = "$base/$section";
            $first = $f->dispatch('GET', $path, [], ['place' => '1', 'title' => 'rivers & lakes']);
            test_assert_same(200, $first['status']);
            test_assert_same(25, substr_count($first['body'], 'class="destination-page"'));
            test_assert_true(str_contains($first['body'], 'rivers%20%26%20lakes&amp;before=102#choose-page'));
            test_assert_true(str_contains($first['body'], 'This page already has a contact form.'));
            test_assert_same(false, str_contains($first['body'], 'Elsewhere'));
            test_assert_same(false, str_contains($first['body'], 'pages/102#design-use-'));
            $last = $f->dispatch('GET', $path, [], ['place' => '1', 'title' => 'rivers & lakes', 'before' => '102']);
            test_assert_same(2, substr_count($last['body'], 'class="destination-page"'));
            test_assert_same(false, str_contains($last['body'], 'Older pages'));
            test_assert_true(str_contains($last['body'], 'First results'));
            test_assert_true(str_contains($last['body'], 'This page is full.'));
            test_assert_true(str_contains($last['body'], 'block the editor cannot open'));
            test_assert_same(false, str_contains($last['body'], 'Preview on page'));
            $home = $f->source->source->homePageId;
            $source = $model->captureContext(1, 10, 1, $home, 2)['source']['currentRevisionId'];
            $query = ['page' => (string) $home, 'position' => '2', 'from_revision' => (string) $source];
            test_assert_same(200, $f->dispatch('GET', "$base/capture", [], $query)['status']);
            foreach ([['position' => '30'], ['from_revision' => '1127']] as $change) {
                $failed = $f->dispatch('GET', "$base/capture", [], $change + $query);
                test_assert_same(409, $failed['status']);
                test_assert_same(false, str_contains($failed['body'], 'Talk to us'));
            }
            foreach (['', '0', '03', ['2']] as $invalid) {
                test_assert_same(422, $f->dispatch('GET', "$base/capture", [], ['from_revision' => $invalid] + $query)['status']);
            }
            test_assert_same($before, builder_sections_rows($f->pdo));
        });
    },
    'Saved section picker reads one site and rejects an entire selection on a stale, missing or damaged pin' => static function (): void {
        builder_sections_unit(static function ($f, $model): void {
            $first = builder_sections_capture($f, 'A private photo', builder_sections_key('photo'))['receipt']['sectionId'];
            $second = builder_sections_capture($f, 'Workflow', builder_sections_key('workflow'), 1)['receipt']['sectionId'];
            $base = '/services/10/builder/sections';
            $scope = '1:1:10:20';
            $query = ['format' => 'json', 'picker' => $scope];
            $get = static fn(array $input) => $f->dispatch('GET', $base, [], $input + $query);
            $read = static fn(array $input) => json_decode($get($input)['body'], true, 32, JSON_THROW_ON_ERROR);
            $state = builder_sections_rows($f->pdo);
            $workspace = $read([]);
            test_assert_same($scope, $workspace['picker']);
            test_assert_same(false, isset($workspace['sections'][0]['block']));
            test_assert_same(false, str_contains(json_encode($workspace), 'Authored planning details'));
            test_assert_same(false, isset(json_decode($f->dispatch('GET', $base, [], ['format' => 'json'])['body'], true)['picker']));
            $pins = ['picks' => "$second:1,$first:1"];
            $response = $get($pins);
            test_assert_same(200, $response['status']);
            test_assert_same('private, no-store, max-age=0', $response['headers']['Cache-Control']);
            $selected = $read($pins);
            test_assert_same([$second, $first], array_column($selected['sections'], 'id'));
            test_assert_same($model->load(1, 10, 1, $first, 1)['section'], $selected['sections'][1]);
            $deny = static function (array $input, int $status) use ($get): void {
                $result = $get($input);
                test_assert_same($status, $result['status']);
                test_assert_same(false, str_contains($result['body'], 'Workflow'));
                test_assert_same(false, str_contains($result['body'], 'A private photo'));
                test_assert_same(false, isset(json_decode($result['body'], true)['sections']));
            };
            foreach (['2:1:10:20', '1:2:10:20', '1:1:11:20', '1:1:10:21'] as $other) {
                $deny(['picker' => $other], 403);
                $deny(['picker' => $other] + $pins, 403);
            }
            foreach (['', [], '0:1', '01:1', '1:0', '1:1,', '1:1:2', '1:1,1:1', '1:1,1:2', '1:99999999999999999999',
                implode(',', array_map(static fn(int $i): string => "$i:1", range(1, 31)))] as $invalid) {
                $deny(['picks' => $invalid], 422);
            }
            $deny(['before' => '2'] + $pins, 422);
            $deny(['q' => 'Workflow'] + $pins, 422);
            $deny(['picks' => "$second:1,$first:2"], 409);
            $deny(['picks' => "$second:1,99999:1"], 404);
            test_assert_same(422, $f->dispatch('GET', $base, [], ['format' => 'json'] + $pins)['status']);
            test_assert_same($state, builder_sections_rows($f->pdo));
            unlink($f->photo);
            $deny($pins, 422);
            test_assert_same(200, $get(['picks' => "$second:1"])['status']);
            $f->pdo->exec("UPDATE website_builder_sections SET block_sha256='wrong' WHERE id=" . $first);
            $deny($pins, 503);
            test_assert_same(false, $f->pdo->inTransaction());
        });
    },
    'Saved section links never expose a private page or a destination unrelated to its buttons' => static function (): void {
        builder_sections_unit(static function ($f, $model): void {
            $pdo = $f->pdo;
            $revision = (int) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id=1')->fetchColumn();
            $schema = json_decode($pdo->query('SELECT content_json FROM website_page_revisions WHERE id=' . $revision)->fetchColumn(), true, 32, JSON_THROW_ON_ERROR);
            $write = $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
            $schema['sections'][0]['items'][0]['button']['url'] = '#contact';
            $schema['sections'][1]['anchor'] = 'section-unrelated';
            $write->execute([json_encode($schema, JSON_THROW_ON_ERROR), $revision]);
            $id = builder_sections_capture($f, 'Nested button', builder_sections_key('nested'))['receipt']['sectionId'];
            $targets = static fn() => $model->selection(1, 10, 1, [$id => 1])['sections'][0]['targets'];
            test_assert_same(['#contact' => '/#contact'], $targets());
            $disabled = $schema;
            $disabled['sections'][2]['enabled'] = false;
            foreach ([
                ['page_access' => ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Join']] + $schema,
                $disabled, ['sections' => []] + $schema, [],
            ] as $other) {
                $write->execute([json_encode($other, JSON_THROW_ON_ERROR), $revision]);
                test_assert_same([], $targets());
            }
        });
    },
    'Section library routed capture management and private preview never change saved pages or approved output'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $base='/services/10/builder/sections';$before=builder_sections_rows($f->pdo);$source=builder_sections_source($f);
            foreach([$base,$base.'/capture',$base.'/capture?page=1'] as $path) {
                $response=$f->dispatch('GET',strtok($path,'?'),[],str_contains($path,'?')?['page'=>'1']:[]);
                test_assert_same(200,$response['status']);test_assert_same('private, no-store, max-age=0',$response['headers']['Cache-Control']);
            }
            test_assert_same($before,builder_sections_rows($f->pdo));$input=builder_sections_input($f,'Authored <section>',builder_sections_key('route'));
            $response=$f->dispatch('POST',$base.'/capture',$input);test_assert_same(303,$response['status']);
            $receipt=$model->operation(1,10,1,$input['operation_key']);$id=$receipt['sectionId'];$saved=builder_sections_rows($f->pdo);
            foreach([$base.'/'.$id,$base.'/receipts/'.$input['operation_key']] as $path) {
                $response=$f->dispatch('GET',$path);test_assert_same(200,$response['status']);test_assert_true(str_contains($response['body'],'Authored &lt;section&gt;'));
            }
            $response=$f->dispatch('GET',$base.'/'.$id.'/preview',[],['revision'=>'1']);test_assert_same(200,$response['status']);
            test_assert_true(str_contains($response['headers']['Content-Security-Policy'],"form-action 'none'"));
            $unavailable = $f->dispatch('GET',$base.'/'.$id,[],['format'=>'json','revision'=>'review']);
            test_assert_same(422,$unavailable['status']);
            test_assert_same(['ok'=>false,'message'=>'Use a valid saved section or page reference.'],
                json_decode($unavailable['body'],true,16,JSON_THROW_ON_ERROR));
            test_assert_true(!str_contains($response['body'],'name="_csrf"'));test_assert_same($saved,builder_sections_rows($f->pdo));test_assert_same($source,builder_sections_source($f));
        });
    },
    'Section library stale JSON choice returns its fixed recovery notice without mutation' => static function (): void {
        builder_sections_unit(static function ($f,$model): void {
            $key = builder_sections_key('stale-json-capture');
            builder_sections_capture($f,'First name',$key);
            $id = $model->operation(1,10,1,$key)['sectionId'];
            $path = '/services/10/builder/sections/'.$id;
            $original = $f->dispatch('GET',$path,[],['format'=>'json','revision'=>'1']);
            test_assert_same(200,$original['status']);
            $model->rename(1,10,1,$id,1,'Second name',builder_sections_key('stale-json-rename'));
            $before = builder_sections_rows($f->pdo);
            $stale = $f->dispatch('GET',$path,[],['format'=>'json','revision'=>'1']);
            test_assert_same(409,$stale['status']);
            test_assert_same(['ok'=>false,'message'=>'This library entry changed. Keep the page editor open and reload the section choice.'],
                json_decode($stale['body'],true,16,JSON_THROW_ON_ERROR));
            test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Section picker keeps valid pages available beside an oversized stored draft' => static function (): void {
        builder_sections_unit(static function ($f,$model):void {
            $page = $f->source->source->contactPageId;
            $home = $f->source->source->homePageId;
            $revision = (int)$f->pdo->query('SELECT current_revision_id FROM website_pages WHERE id='.$page)->fetchColumn();
            $body = '{"version":2,"sections":[{"type":"content","heading":"Legacy fixture"}],"padding":"'
                . str_repeat('😀',1572864) . '"}';
            $write = $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
            $write->execute([$body,$revision]);
            unset($body);
            $before = $f->snapshot();
            $choices = array_column($model->captureContext(1,10,1)['sourcePages'],null,'id');
            test_assert_same(false,$choices[$page]['eligible']);
            test_assert_same('This saved page is too large to inspect.',$choices[$page]['issue']);
            test_assert_same(true,$choices[$home]['eligible']);
            test_assert_true(!array_key_exists('content_json',$choices[$home]));
            test_assert_throws(static fn ()=>$model->captureContext(1,10,1,$page,0),RuntimeException::class,'could not be verified');
            test_assert_same($before,$f->snapshot());
        });
    },
    'Section library preserves every supported block type, layout and Unicode text through placement'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $image=$f->photoUrl;$blocks=[
                ['type'=>'hero','heading'=>'Hero','body'=>'Hello','image_url'=>$image,'button'=>['label'=>'Ask','url'=>'/contact']],
                ['type'=>'content','heading'=>'Content','body'=>str_repeat('😀',4000),'image_url'=>''],
                ['type'=>'features','heading'=>'Features','items'=>['First','Second']],
                ['type'=>'gallery','heading'=>'Gallery','items'=>[$image]],
                ['type'=>'form','heading'=>'Form','enabled'=>true,'collect_phone'=>false],
                ['type'=>'cta','heading'=>'Action','body'=>'Ask us','button'=>['label'=>'Ask','url'=>'/contact']],
                ['type'=>'faq','heading'=>'Questions','entries'=>[['question'=>'When?','answer'=>'Soon.']]],
                ['type'=>'facts','heading'=>'Facts','facts'=>[['label'=>'Founded','value'=>'2020']]],
                ['type'=>'cards','heading'=>'Cards','items'=>[['heading'=>'Card','body'=>'Body','image_url'=>$image,'image_alt'=>'Alt','button'=>['label'=>'Ask','url'=>'/contact']]]],
                ['type'=>'process','heading'=>'Steps','steps'=>[['heading'=>'Listen','body'=>'Plan together.']]],
                ['type'=>'testimonials','heading'=>'Quotes','quotes'=>[['quote'=>'Synthetic quotation','name'=>'Fixture name','role'=>'Fixture','image_url'=>$image,'image_alt'=>'Authored alt']]],
            ];
            $stoneware = \App\Services\BuilderPageDesigns::page('stoneware')['content']['sections'];
            $blocks[] = array_column($stoneware, null, 'type')['pricing'];
            test_assert_same(BuilderBlockStack::TYPES, array_column($blocks, 'type'));
            $f->app->builder()->saveDraft(1,10,$f->source->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks',
                'block_stack_json'=>json_encode($blocks,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)],1);
            $source=builder_sections_source($f);$canonical=BuilderBlockStack::parse(json_encode($blocks,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),[['public_path'=>$image]],'https://platform.example.test');
            $pins = [];
            foreach($canonical as $position=>$block) {
                $receipt=builder_sections_capture($f,$position===1?str_repeat('😀',100):'Block '.$position,builder_sections_key('type-'.$position),$position)['receipt'];
                test_assert_same($block,$model->load(1,10,1,$receipt['sectionId'],1)['section']['block']);
                $pins[$receipt['sectionId']] = 1;
            }
            test_assert_same(count(BuilderBlockStack::TYPES), count($model->workspace(1, 10, 1)['sections']));
            $page = $f->source->source->contactPageId;
            $revision = $model->captureContext(1, 10, 1, $page)['source']['currentRevisionId'];
            $selection = $model->selection(1, 10, 1, $pins, page: $page, revisionId: $revision);
            test_assert_same($canonical, array_column($selection['sections'], 'block'));
            test_assert_same($source,builder_sections_source($f));
            test_assert_throws(fn()=>builder_sections_capture($f,str_repeat('😀',101),builder_sections_key('name-over')),BuilderSectionValidationException::class);
            test_assert_throws(fn()=>builder_sections_capture($f,"Invalid\xff",builder_sections_key('name-bytes')),BuilderSectionValidationException::class);
        });
    },
    'Section library exact operation replays survive rename deletion and source drift without adopting another actor payload'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $input=builder_sections_input($f,'Original',builder_sections_key('replay'));$capture=builder_sections_capture($f,'Original',$input['operation_key']);$id=$capture['receipt']['sectionId'];
            $rename=$model->rename(1,10,1,$id,1,'Renamed',builder_sections_key('rename'));$model->delete(1,10,1,$id,2,builder_sections_key('delete'),true);
            $f->pdo->exec('UPDATE website_pages SET current_revision_id=NULL WHERE id='.(int)$input['source_page']);
            $before=builder_sections_rows($f->pdo);$retry=$model->capture(1,10,1,(int)$input['source_page'],(int)$input['source_revision'],0,$input['source_hash'],'Original',$input['operation_key'],true);
            test_assert_same(['receipt'=>$capture['receipt'],'replayed'=>true],$retry);
            test_assert_same(['receipt'=>$rename['receipt'],'replayed'=>true],$model->rename(1,10,1,$id,1,'Renamed',builder_sections_key('rename')));
            test_assert_same(true,$model->delete(1,10,1,$id,2,builder_sections_key('delete'),true)['replayed']);
            test_assert_throws(fn()=>$model->capture(1,10,1,(int)$input['source_page'],(int)$input['source_revision'],0,$input['source_hash'],'Changed',$input['operation_key'],true),BuilderSectionConflict::class);
            $f->pdo->exec("INSERT INTO users VALUES(5,'Other editor',1,1);INSERT INTO user_roles VALUES(5,1)");
            test_assert_throws(fn()=>$model->capture(1,10,5,(int)$input['source_page'],(int)$input['source_revision'],0,$input['source_hash'],'Original',$input['operation_key'],true),BuilderSectionConflict::class);
            test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Section library source review is revision hash page and index bound with no silent saved-content replacement'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $input=builder_sections_input($f,'Retained name',builder_sections_key('stale'));
            $before=builder_sections_rows($f->pdo);
            test_assert_throws(fn()=>$model->capture(1,10,1,(int)$input['source_page'],(int)$input['source_revision'],0,str_repeat('0',64),'Wrong hash',builder_sections_key('hash'),true),BuilderSectionConflict::class);
            test_assert_same($before,builder_sections_rows($f->pdo));
            $json=$f->pdo->query('SELECT content_json FROM website_page_revisions WHERE id='.(int)$input['source_revision'])->fetchColumn();
            $blocks=json_decode($json,true,32,JSON_THROW_ON_ERROR)['sections'];$blocks[0]['heading']='Changed saved heading';
            $f->app->builder()->saveDraft(1,10,$f->source->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],1);
            $before=builder_sections_rows($f->pdo);$response=$f->dispatch('POST','/services/10/builder/sections/capture',$input);
            test_assert_same(409,$response['status']);test_assert_true(str_contains($response['body'],'Retained name'));test_assert_same($before,builder_sections_rows($f->pdo));
            test_assert_throws(fn()=>$model->capture(1,10,1,(int)$input['source_page'],(int)$input['source_revision'],30,$input['source_hash'],'Bad index',builder_sections_key('index'),true),BuilderSectionValidationException::class);
            test_assert_throws(fn()=>$model->captureContext(1,10,1,999,0),DomainException::class);
        });
    },
    'Section library absent or foreign local images return typed validation while management cleanup remains available'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $saved=builder_sections_capture($f,'Photo block',builder_sections_key('photo'))['receipt'];$id=$saved['sectionId'];unlink($f->photo);$before=builder_sections_rows($f->pdo);
            test_assert_throws(fn()=>$model->load(1,10,1,$id,1),BuilderSectionValidationException::class);
            $response=$f->dispatch('GET','/services/10/builder/sections/'.$id,[],['format'=>'json','revision'=>'1']);test_assert_same(422,$response['status']);
            test_assert_same(200,$f->dispatch('GET','/services/10/builder/sections/'.$id)['status']);test_assert_same($before,builder_sections_rows($f->pdo));
            $model->rename(1,10,1,$id,1,'Cleanup photo',builder_sections_key('cleanup-rename'));$model->delete(1,10,1,$id,2,builder_sections_key('cleanup-delete'),true);
            $revision=(int)$f->pdo->query('SELECT current_revision_id FROM website_pages WHERE id=1')->fetchColumn();$json=$f->pdo->query('SELECT content_json FROM website_page_revisions WHERE id='.$revision)->fetchColumn();
            $schema=json_decode($json,true,32,JSON_THROW_ON_ERROR);$schema['sections'][0]['items'][0]['image_url']='/uploads/service-11/foreign.png';
            $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?')->execute([json_encode($schema,JSON_THROW_ON_ERROR),$revision]);$before=builder_sections_rows($f->pdo);
            test_assert_throws(fn()=>$model->captureContext(1,10,1,1,0),BuilderSectionValidationException::class);test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Section capture excludes protected legacy malformed and foreign saved sources without manufacturing content'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $page=$f->source->source->homePageId;$revision=(int)$f->pdo->query('SELECT current_revision_id FROM website_pages WHERE id='.$page)->fetchColumn();
            $json=$f->pdo->query('SELECT content_json FROM website_page_revisions WHERE id='.$revision)->fetchColumn();$schema=json_decode($json,true,32,JSON_THROW_ON_ERROR);
            $schema['page_access']=['mode'=>'members','offer_id'=>1,'offer_revision'=>1,'visitor_copy'=>'Ask to join.'];
            $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?')->execute([json_encode($schema,JSON_THROW_ON_ERROR),$revision]);$before=builder_sections_rows($f->pdo);
            $choices=$model->captureContext(1,10,1)['sourcePages'];$choice=array_values(array_filter($choices,static fn(array $row):bool=>(int)$row['id']===$page))[0];
            test_assert_same(false,$choice['eligible']);test_assert_true(!array_key_exists('content_json',$choice));
            test_assert_throws(fn()=>$model->captureContext(1,10,1,$page,0),BuilderSectionValidationException::class);
            test_assert_same(422,$f->dispatch('GET','/services/10/builder/sections/capture',[],['page'=>(string)$page,'position'=>'0'])['status']);test_assert_same($before,builder_sections_rows($f->pdo));
            $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?')->execute(['{"hero_heading":"Legacy only"}',$revision]);
            test_assert_throws(fn()=>$model->captureContext(1,10,1,$page,0),BuilderSectionValidationException::class);
            $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?')->execute(['{broken',$revision]);
            test_assert_same(503,$f->dispatch('GET','/services/10/builder/sections/capture',[],['page'=>(string)$page])['status']);
            $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?')->execute([$json,$revision]);
            $f->pdo->exec('UPDATE website_pages SET website_id=999 WHERE id='.$page);$before=builder_sections_rows($f->pdo);
            test_assert_throws(fn()=>$model->captureContext(1,10,1,$page,0),DomainException::class);test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Absolute platform photo references require this website ownership and currently available source bytes'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $revision=(int)$f->pdo->query('SELECT current_revision_id FROM website_pages WHERE id=1')->fetchColumn();
            $json=$f->pdo->query('SELECT content_json FROM website_page_revisions WHERE id='.$revision)->fetchColumn();$schema=json_decode($json,true,32,JSON_THROW_ON_ERROR);
            $schema['sections'][0]['items'][0]['image_url']='https://platform.example.test'.$f->photoUrl;
            $update=$f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');$update->execute([json_encode($schema,JSON_THROW_ON_ERROR),$revision]);
            $saved=builder_sections_capture($f,'Absolute owned image',builder_sections_key('absolute'))['receipt'];
            test_assert_same('https://platform.example.test'.$f->photoUrl,$model->load(1,10,1,$saved['sectionId'])['section']['block']['items'][0]['image_url']);
            unlink($f->photo);$before=builder_sections_rows($f->pdo);
            test_assert_throws(fn()=>$model->captureContext(1,10,1,1,0),BuilderSectionValidationException::class);
            test_assert_throws(fn()=>$model->load(1,10,1,$saved['sectionId']),BuilderSectionValidationException::class);test_assert_same($before,builder_sections_rows($f->pdo));
            $schema['sections'][0]['items'][0]['image_url']='https://platform.example.test/uploads/service-11/foreign.png';$update->execute([json_encode($schema,JSON_THROW_ON_ERROR),$revision]);$before=builder_sections_rows($f->pdo);
            test_assert_throws(fn()=>$model->captureContext(1,10,1,1,0),BuilderSectionValidationException::class);
            $response=$f->dispatch('GET','/services/10/builder/sections/capture',[],['page'=>'1','position'=>'0']);test_assert_same(422,$response['status']);test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Section library separates its public access notices from internal causes'=>static function():void {
        $cause = new DomainException('Internal authorization check did not complete.');
        $changed = BuilderSectionAccessChanged::libraryAccessChanged($cause);
        test_assert_same($cause, $changed->getPrevious());
        test_assert_same('Your library access changed.', $changed->customerMessage());
        test_assert_same('Your session needs refreshing. Keep your work and reopen My sections.',
            BuilderSectionAccessChanged::sessionRefreshRequired()->customerMessage());
    },
    'Section library requires current direct customer roles session and body-only CSRF mutation fields'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $input=builder_sections_input($f,'Guarded',builder_sections_key('guard'));$base='/services/10/builder/sections';$before=builder_sections_rows($f->pdo);
            $f->pdo->exec("INSERT INTO roles VALUES(3,'support'),(4,'support_agent')");
            foreach([2,3,4] as $role) {
                $f->pdo->exec('INSERT INTO user_roles VALUES(1,'.$role.')');
                try {
                    test_assert_throws(fn()=>$model->workspace(1,10,1),BuilderSectionAccessChanged::class);
                    $html = $f->dispatch('GET', $base);
                    test_assert_same(403, $html['status']);
                    test_assert_true(str_contains($html['body'], 'Use your direct customer account for My sections.'));
                    $json = $f->dispatch('GET', $base, [], ['format' => 'json']);
                    test_assert_same(403, $json['status']);
                    test_assert_same(['ok'=>false,'message'=>'Use your direct customer account for My sections.'],
                        json_decode($json['body'], true, 16, JSON_THROW_ON_ERROR));
                }
                finally {$f->pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id='.$role);}
            }
            $_SESSION[CustomerSupportGrants::SESSION_KEY]=null;
            try {test_assert_same(403,$f->dispatch('GET',$base)['status']);}finally {unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);}
            $f->pdo->exec('ALTER TABLE users ADD COLUMN support_mode TEXT');$f->pdo->exec("UPDATE users SET support_mode='admin_switch' WHERE id=1");
            try {test_assert_same(403,$f->dispatch('GET',$base)['status']);}finally {$f->pdo->exec('UPDATE users SET support_mode=NULL WHERE id=1');}
            $f->pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
            try {test_assert_throws(fn()=>$model->workspace(1,10,1),BuilderSectionAccessChanged::class);test_assert_same(302,$f->dispatch('POST',$base.'/capture',$input)['status']);}
            finally {$f->pdo->exec('UPDATE users SET is_active=1 WHERE id=1');}
            $body=$input;unset($body['name']);test_assert_same(422,$f->dispatch('POST',$base.'/capture',$body,['name'=>'Query cannot fill body'])['status']);
            $body=$input;unset($body['_csrf']);test_assert_same(403,$f->dispatch('POST',$base.'/capture',$body,['_csrf'=>'section-library-token'])['status']);
            test_assert_throws(fn()=>$model->capture(1,10,1,(int)$input['source_page'],(int)$input['source_revision'],0,$input['source_hash'],'Guarded',$input['operation_key'],true,static function():void {throw BuilderSectionAccessChanged::libraryAccessChanged();}),BuilderSectionAccessChanged::class);
            test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Section library audit and receipt insert faults roll back the entire capture and keep source bytes untouched'=>static function():void {
        builder_sections_unit(static function($f):void {
            foreach(['audit_logs','website_builder_section_operations'] as $table) {
                $before=builder_sections_rows($f->pdo);$f->pdo->exec('CREATE TRIGGER section_unit_failure BEFORE INSERT ON '.$table." BEGIN SELECT RAISE(ABORT,'Synthetic failure'); END");
                try {test_assert_throws(fn()=>builder_sections_capture($f,'No partial capture',builder_sections_key($table)),PDOException::class);}
                finally {$f->pdo->exec('DROP TRIGGER section_unit_failure');}
                test_assert_same($before,builder_sections_rows($f->pdo));
            }
        });
    },
    'Section library uncertain commit is recoverable by original receipt and same request without a duplicate'=>static function():void {
        builder_sections_unit(static function($f):void {
            $file=$f->pdo->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file'];$pdo=new BuilderSectionsUnitPdo('sqlite:'.$file);$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
            if($pdo instanceof Pdo\Sqlite)$pdo->createFunction('NOW',static fn():string=>'2026-12-04 00:00:00');else $pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-12-04 00:00:00');
            $app=new class($f->app->config(),$pdo) extends Application {
                public function __construct(array $config,private readonly PDO $pdo){parent::__construct($config);}
                public function db():Database{return new class($this->pdo) extends Database {public function __construct(private readonly PDO $pdo){parent::__construct([]);}public function pdo():PDO{return $this->pdo;}};}
            };
            $model=new BuilderSectionLibrary($app);
            foreach(['before','after'] as $fault) {
                $context=$model->captureContext(1,10,1,1,0);$key=builder_sections_key('commit-'.$fault);$before=builder_sections_rows($f->pdo);$pdo->commitFault=$fault;
                $save=static fn()=>$model->capture(1,10,1,1,$context['source']['currentRevisionId'],0,$context['candidate']['hash'],'Commit outcome',$key,true);
                test_assert_throws($save,RuntimeException::class);if($fault==='before')test_assert_same($before,builder_sections_rows($f->pdo));
                $retry=$save();test_assert_same($fault==='after',$retry['replayed']);test_assert_same($retry['receipt'],$model->operation(1,10,1,$key));
                $saved=builder_sections_rows($f->pdo);test_assert_same(true,$save()['replayed']);test_assert_same($saved,builder_sections_rows($f->pdo));
            }
        });
    },
    'Section library detects section and receipt corruption without returning authored payload or cacheable errors'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $key=builder_sections_key('integrity');$id=builder_sections_capture($f,'Private integrity fixture',$key)['receipt']['sectionId'];
            $before=builder_sections_rows($f->pdo);$f->pdo->exec("UPDATE website_builder_sections SET block_json='{}' WHERE id=".$id);
            foreach([['/services/10/builder/sections/'.$id,[]],['/services/10/builder/sections/'.$id,['format'=>'json','revision'=>'1']]] as [$path,$query]) {
                $response=$f->dispatch('GET',$path,[],$query);test_assert_same(503,$response['status']);test_assert_same('private, no-store, max-age=0',$response['headers']['Cache-Control']);
                test_assert_true(!str_contains($response['body'],'Authored planning details.'));
            }
            $f->pdo->prepare('UPDATE website_builder_sections SET block_json=? WHERE id=?')->execute([$before['website_builder_sections'][0]['block_json'],$id]);
            $f->pdo->exec("UPDATE website_builder_section_operations SET result_json='{}'");test_assert_throws(fn()=>$model->operation(1,10,1,$key),RuntimeException::class);
            $response=$f->dispatch('GET','/services/10/builder/sections/receipts/'.$key);test_assert_same(503,$response['status']);test_assert_true(!str_contains($response['body'],'Private integrity fixture'));
        });
    },
    'Section discovery searches visible labels only and keeps private cues out of editor responses'=>static function():void {
        builder_sections_unit(static function($f, $model): void {
            $base = '/services/10/builder/sections';
            $id = builder_sections_capture($f, 'Planning %_! <script>', builder_sections_key('label-search'))['receipt']['sectionId'];
            $form = builder_sections_capture($f, 'Questions', builder_sections_key('form-search'), 2)['receipt']['sectionId'];
            $before = $f->snapshot();
            test_assert_same([$form], array_column($model->workspace(1, 10, 1, 'Contact form')['sections'], 'id'));
            test_assert_same([$form, $id], array_column($model->workspace(1, 10, 1, 'Home')['sections'], 'id'));
            foreach (['OUR services', 'cards', '%_!'] as $query) {
                $workspace = $model->workspace(1, 10, 1, $query);
                test_assert_same([$id], array_column($workspace['sections'], 'id'));
                test_assert_same(['items' => 1, 'remoteImages' => false], $workspace['sectionCues'][$id]);
            }
            foreach (['Authored planning details.', $f->photoUrl, 'Get in touch', 'PRIVATE_LIBRARY_ALT'] as $private) {
                test_assert_same([], $model->workspace(1, 10, 1, $private)['sections']);
            }
            $data = json_decode($f->dispatch('GET', $base, [], ['format' => 'json'])['body'], true, 16, JSON_THROW_ON_ERROR);
            test_assert_true(!isset($data['sectionCues']) && !isset($data['sections'][0]['block']));
            test_assert_true(!isset($data['sections'][0]['cue']));
            $html = $f->dispatch('GET', $base)['body'];
            test_assert_true(str_contains($html, 'Planning %_! &lt;script&gt;'));
            test_assert_true(!str_contains($html, $f->photoUrl) && !str_contains($html, 'Authored planning details.'));
            test_assert_same($before, $f->snapshot());
            $f->pdo->prepare('UPDATE website_builder_sections SET block_json=? WHERE id=?')->execute(['{', $id]);
            test_assert_same([], $model->workspace(1, 10, 1, 'unrelated')['sections']);
            test_assert_throws(fn() => $model->workspace(1, 10, 1, 'Home'), RuntimeException::class);
            $f->pdo->prepare('UPDATE website_builder_sections SET block_json=? WHERE id=?')->execute([str_repeat(' ', 270000) . '{}', $id]);
            test_assert_same([$form], array_column($model->workspace(1, 10, 1, 'Contact form')['sections'], 'id'));
            test_assert_throws(fn() => $model->workspace(1, 10, 1), RuntimeException::class);
        });
    },
    'Section previews distinguish local gallery art from an external gallery reference'=>static function():void {
        builder_sections_unit(static function($f, $model): void {
            $local = '/assets/builder-demos/studio-hero.webp';
            $remote = 'https://images.example.test/portrait.jpg';
            $page = $f->source->source->homePageId;
            $f->app->builder()->saveDraft(1, 10, $page, [
                'title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([
                    ['type' => 'gallery', 'heading' => 'Studio', 'items' => [$local]],
                    ['type' => 'gallery', 'heading' => 'Team', 'items' => [$local, $remote]],
                ], JSON_THROW_ON_ERROR),
            ], 1);
            $candidate = $model->captureContext(1, 10, 1, $page, 1);
            test_assert_same([], $candidate['sourcePages']);
            test_assert_same(false, $candidate['blocks'][0]['cue']['remoteImages']);
            test_assert_same(true, $candidate['candidate']['cue']['remoteImages']);
            $one = builder_sections_capture($f, 'Interior', builder_sections_key('studio'))['receipt']['sectionId'];
            $two = builder_sections_capture($f, 'Team', builder_sections_key('team'), 1)['receipt']['sectionId'];
            $base = '/services/10/builder/sections';
            $listing = $f->dispatch('GET', $base)['body'];
            test_assert_same(1, substr_count($listing, 'data-section-peek='));
            test_assert_true(!str_contains($listing, $remote));
            test_assert_true(str_contains($f->dispatch('GET', $base . '/' . $one)['body'], 'title="Saved section preview"'));
            test_assert_true(!str_contains($f->dispatch('GET', $base . '/' . $two)['body'], '<iframe'));
        });
    },
    'Section reuse suggests only other same-site public pages with room for the chosen block'=>static function():void {
        builder_sections_unit(static function($f, $model): void {
            $card = builder_sections_capture($f, 'Services', builder_sections_key('reuse-card'))['receipt']['sectionId'];
            $form = builder_sections_capture($f, 'Enquiries', builder_sections_key('reuse-form'), 2)['receipt']['sectionId'];
            $suggestions = static fn(int $id): array => $model->manage(1, 10, 1, $id)['section']['recentPages'];
            $contact = $f->source->source->contactPageId;
            $expected = [['id' => $contact, 'title' => 'Contact']];
            test_assert_same($expected, $suggestions($card));
            test_assert_same($expected, $suggestions($form));
            $change = $f->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=(SELECT current_revision_id FROM website_pages WHERE id=?)');
            $existingForm = $model->load(1, 10, 1, $form)['section']['block'];
            $stack = ['version' => 2, 'sections' => [$existingForm]];
            $change->execute([json_encode($stack, JSON_THROW_ON_ERROR), $contact]);
            test_assert_same([], $suggestions($form));
            test_assert_same($expected, $suggestions($card));
            $stack['page_access'] = ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Ask.'];
            $full = ['version' => 2, 'sections' => array_fill(0, BuilderBlockStack::MAX_BLOCKS, ['type' => 'content', 'heading' => 'Full'])];
            foreach ([json_encode($stack, JSON_THROW_ON_ERROR), json_encode($full, JSON_THROW_ON_ERROR), '{'] as $unavailable) {
                $change->execute([$unavailable, $contact]);
                test_assert_same([], $suggestions($card));
            }
            unlink($f->photo);
            test_assert_same([], $suggestions($card));
            $unavailable = $f->dispatch('GET', '/services/10/builder/sections/' . $card)['body'];
            test_assert_true(!str_contains($unavailable, 'Choose a page in Builder'));
            test_assert_true(str_contains($unavailable, 'Rename this library entry'));
        });
    },
    'Section library bounded literal search pagination and maximum capacity do not silently truncate captures'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $id=builder_sections_capture($f,'Literal %_! needle',builder_sections_key('capacity-seed'))['receipt']['sectionId'];
            $copy=$f->pdo->prepare('INSERT INTO website_builder_sections(website_id,revision,name,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at) SELECT website_id,revision,?,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at FROM website_builder_sections WHERE id=?');
            for($i=1;$i<200;$i++)$copy->execute(['Section '.$i,$id]);
            test_assert_count(1,$model->workspace(1,10,1,'%_!')['sections']);$first=$model->workspace(1,10,1);test_assert_count(25,$first['sections']);
            $next=$model->workspace(1,10,1,'',$first['nextBefore']);test_assert_count(25,$next['sections']);test_assert_same([],array_intersect(array_column($first['sections'],'id'),array_column($next['sections'],'id')));
            $heading = $model->workspace(1, 10, 1, 'Our services', $first['nextBefore']);
            test_assert_same($next['sections'], $heading['sections']);
            $html = $f->dispatch('GET', '/services/10/builder/sections', [], ['q' => 'Our services', 'before' => $first['nextBefore']])['body'];
            test_assert_true(str_contains($html, '?q=Our+services">Newest sections'));
            test_assert_true(str_contains($html, '?q=Our+services&amp;before=' . $heading['nextBefore']));
            $before=builder_sections_rows($f->pdo);test_assert_throws(fn()=>builder_sections_capture($f,'201st',builder_sections_key('capacity-over')),BuilderSectionValidationException::class);test_assert_same($before,builder_sections_rows($f->pdo));
        });
    },
    'Section content follows legitimate website transfer while operation receipts stay with original customer and actor'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $key=builder_sections_key('transfer');$id=builder_sections_capture($f,'Inherited authored section',$key)['receipt']['sectionId'];$section=$model->load(1,10,1,$id)['section'];
            $f->pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');$f->identity->actor=2;
            test_assert_throws(fn()=>$model->workspace(1,10,1),DomainException::class);test_assert_same($section,$model->load(2,10,2,$id)['section']);
            test_assert_throws(fn()=>$model->operation(2,10,2,$key),DomainException::class);test_assert_same(404,$f->dispatch('GET','/services/10/builder/sections/receipts/'.$key)['status']);
            test_assert_same(200,$f->dispatch('GET','/services/10/builder/sections/'.$id)['status']);
        });
    },
    'Invalid capture and rename names remain correctable on their original native request without writes'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $base='/services/10/builder/sections';$input=builder_sections_input($f,str_repeat('😀',101),builder_sections_key('invalid-editable'));$before=builder_sections_rows($f->pdo);
            $response=$f->dispatch('POST',$base.'/capture',$input);test_assert_same(422,$response['status']);test_assert_same($before,builder_sections_rows($f->pdo));
            $form=builder_sections_native_form($response['body'],$base.'/capture');test_assert_true($form['nameEditable'],'Rejected capture name must be editable.');test_assert_same($input['name'],$form['values']['name']);
            foreach(['source_page','source_revision','position','source_hash','operation_key'] as $key)test_assert_same($input[$key],$form['values'][$key]);
            $form['values']['name']='Corrected reusable section 界';test_assert_same(303,$f->dispatch('POST',$base.'/capture',$form['values'])['status']);$section=$model->operation(1,10,1,$input['operation_key']);$id=$section['sectionId'];test_assert_same($form['values']['name'],$section['name']);
            $rename=['_csrf'=>'section-library-token','action'=>'rename','revision'=>'1','operation_key'=>builder_sections_key('invalid-rename'),'name'=>str_repeat('界',101)];$before=builder_sections_rows($f->pdo);
            $response=$f->dispatch('POST',$base.'/'.$id,$rename);test_assert_same(422,$response['status']);test_assert_same($before,builder_sections_rows($f->pdo));
            $form=builder_sections_native_form($response['body'],$base.'/'.$id,'rename');test_assert_true($form['nameEditable']);test_assert_same($rename['name'],$form['values']['name']);
            foreach(['action','revision','operation_key'] as $key)test_assert_same($rename[$key],$form['values'][$key]);
            $form['values']['name']='Corrected library name 😀';test_assert_same(303,$f->dispatch('POST',$base.'/'.$id,$form['values'])['status']);test_assert_same('2',$model->manage(1,10,1,$id)['section']['revision']);
            test_assert_same($form['values']['name'],$model->operation(1,10,1,$rename['operation_key'])['name']);
        });
    },
    'Name correction never substitutes a newer saved source or library revision'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $base='/services/10/builder/sections';$input=builder_sections_input($f,str_repeat('x',101),builder_sections_key('invalid-stale-source'));
            $raw=$f->pdo->query('SELECT content_json FROM website_page_revisions WHERE id='.(int)$input['source_revision'])->fetchColumn();$blocks=json_decode($raw,true,32,JSON_THROW_ON_ERROR)['sections'];$blocks[0]['heading']='New peer heading';
            $f->app->builder()->saveDraft(1,10,1,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],1);$before=builder_sections_rows($f->pdo);
            $response=$f->dispatch('POST',$base.'/capture',$input);test_assert_same(409,$response['status']);test_assert_same($before,builder_sections_rows($f->pdo));$form=builder_sections_native_form($response['body'],$base.'/capture');test_assert_same(false,$form['nameEditable']);
            foreach(['source_revision','source_hash','operation_key'] as $key)test_assert_same($input[$key],$form['values'][$key]);
            $id=builder_sections_capture($f,'Current entry',builder_sections_key('invalid-stale-entry'))['receipt']['sectionId'];$rename=['_csrf'=>'section-library-token','action'=>'rename','revision'=>'1','operation_key'=>builder_sections_key('invalid-stale-rename'),'name'=>str_repeat('x',101)];
            $model->rename(1,10,1,$id,1,'Peer renamed entry',builder_sections_key('invalid-peer-rename'));$before=builder_sections_rows($f->pdo);
            $response=$f->dispatch('POST',$base.'/'.$id,$rename);test_assert_same(409,$response['status']);test_assert_same($before,builder_sections_rows($f->pdo));$form=builder_sections_native_form($response['body'],$base.'/'.$id);test_assert_same(false,$form['nameEditable']);test_assert_same('1',$form['values']['revision']);test_assert_same($rename['operation_key'],$form['values']['operation_key']);
        });
    },
    'Private section reference download is complete deterministic scoped and read-only'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $base='/services/10/builder/sections';$index=$f->dispatch('GET',$base);
            test_assert_same(200,$index['status']);test_assert_true(str_contains($index['body'],'href="'.$base.'/download"'));
            $empty=$f->dispatch('GET',$base.'/download');
            test_assert_same(['schema'=>1,'kind'=>'sitecritter-section-reference','sections'=>[]],json_decode($empty['body'],true,32,JSON_THROW_ON_ERROR));
            builder_sections_capture($f,'First section',builder_sections_key('export-1'));
            builder_sections_capture($f,'Second section 界',builder_sections_key('export-2'),1);
            $before=builder_sections_rows($f->pdo);$result=$f->dispatch('GET',$base.'/download');test_assert_same(200,$result['status']);
            test_assert_same('application/json; charset=utf-8',$result['headers']['Content-Type']);
            test_assert_true(str_contains($result['headers']['Content-Disposition'],'attachment;'));
            $data=json_decode($result['body'],true,32,JSON_THROW_ON_ERROR);
            test_assert_same(['schema','kind','sections'],array_keys($data));test_assert_same(['First section','Second section 界'],array_column($data['sections'],'name'));
            test_assert_same(['name','block'],array_keys($data['sections'][0]));
            test_assert_true(str_contains($result['body'],'Authored planning details.'));
            test_assert_true(!str_contains($result['body'],'PRIVATE_LIBRARY_ALT'));
            test_assert_true(!str_contains($result['body'],'customerId')&&!str_contains($result['body'],'actorId')&&!str_contains($result['body'],'operation_key'));
            test_assert_same($result['body'],$f->dispatch('GET',$base.'/download')['body']);
            test_assert_same($before,builder_sections_rows($f->pdo));
            test_assert_same(404,$f->dispatch('GET','/services/11/builder/sections/download')['status']);
            $f->identity->actor=2;test_assert_same(404,$f->dispatch('GET',$base.'/download')['status']);
            $f->identity->actor=3;test_assert_same(403,$f->dispatch('GET',$base.'/download')['status']);
            $f->identity->actor=null;test_assert_same(302,$f->dispatch('GET',$base.'/download')['status']);
            $f->identity->actor=1;
            $f->pdo->exec("UPDATE website_builder_sections SET block_sha256='bad' WHERE name='Second section 界'");
            $failed=$f->dispatch('GET',$base.'/download');test_assert_true($failed['status']!==200);
            test_assert_true(!str_contains($failed['body'],'Authored planning details.'),'No partial section export is sent on a corrupt row.');
        });
    },
    'Section reference rejects oversized total without a partial document'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $id=builder_sections_capture($f,'Capacity seed',builder_sections_key('export-capacity'))['receipt']['sectionId'];
            $block=json_encode(['type'=>'content','heading'=>'Large authored section','body'=>str_repeat('x',40000)],JSON_THROW_ON_ERROR);
            $update=$f->pdo->prepare('UPDATE website_builder_sections SET block_json=?,block_sha256=? WHERE id=?');$update->execute([$block,hash('sha256',$block),$id]);
            $copy=$f->pdo->prepare('INSERT INTO website_builder_sections(website_id,revision,name,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at) SELECT website_id,revision,?,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at FROM website_builder_sections WHERE id=?');
            for($i=1;$i<200;$i++)$copy->execute(['Section '.$i,$id]);
            $before=builder_sections_rows($f->pdo);$response=$f->dispatch('GET','/services/10/builder/sections/download');
            test_assert_same(409,$response['status']);test_assert_true(!str_contains($response['body'],str_repeat('x',100)),'No partial JSON was returned.');
            test_assert_same($before,builder_sections_rows($f->pdo));
            $f->pdo->exec("UPDATE website_builder_sections SET block_sha256='invalid' WHERE id=(SELECT MAX(id) FROM website_builder_sections)");
            $before=$f->snapshot();
            test_assert_throws(static fn ()=>$model->download(1,10,1),BuilderSectionConflict::class,'exceeds 6 MiB');
            $overflow=$f->dispatch('GET','/services/10/builder/sections/download');
            test_assert_same(409,$overflow['status']);
            test_assert_true(!isset($overflow['headers']['Content-Disposition']));
            test_assert_true(!str_contains($overflow['body'],str_repeat('x',100)));
            test_assert_same($before,$f->snapshot());
        });
    },
    'Long Unicode headings suggest a valid name without changing authored source content'=>static function():void {
        builder_sections_unit(static function($f,$model):void {
            $heading=str_repeat('😀',20).str_repeat('界',50).str_repeat('x',50);$context=$model->captureContext(1,10,1,1,0);$raw=$f->pdo->query('SELECT content_json FROM website_page_revisions WHERE id='.(int)$context['source']['currentRevisionId'])->fetchColumn();$blocks=json_decode($raw,true,32,JSON_THROW_ON_ERROR)['sections'];$blocks[0]['heading']=$heading;
            $f->app->builder()->saveDraft(1,10,1,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],1);$before=builder_sections_rows($f->pdo);
            $response=$f->dispatch('GET','/services/10/builder/sections/capture',[],['page'=>'1','position'=>'0']);test_assert_same(200,$response['status']);$form=builder_sections_native_form($response['body'],'/services/10/builder/sections/capture');
            test_assert_same(mb_substr($heading,0,100,'UTF-8'),$form['values']['name']);test_assert_same(100,mb_strlen($form['values']['name'],'UTF-8'));test_assert_same($before,builder_sections_rows($f->pdo));
            $current=$model->captureContext(1,10,1,1,0);test_assert_same($heading,$current['candidate']['heading']);test_assert_same($heading,$current['candidate']['block']['heading']);
            $form['values']['confirm']='1';test_assert_same(303,$f->dispatch('POST','/services/10/builder/sections/capture',$form['values'])['status']);
        });
    },
];
