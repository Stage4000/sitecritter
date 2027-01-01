<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

function published_form_fixture(): array
{
    $fixture=new Tests\Support\BuilderSocialLinksFixture();$app=$fixture->application();$pdo=$app->db()->pdo();
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT; ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT; ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT; ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;');
    $content=json_encode(['version'=>1,'sections'=>[['type'=>'form','enabled'=>true,'success_message'=>'Published thank-you']]],JSON_THROW_ON_ERROR);
    $pdo->prepare('UPDATE website_page_revisions SET content_json=:content WHERE page_id=:page')->execute(['content'=>$content,'page'=>$fixture->contactPageId]);
    $pdo->exec("UPDATE websites SET publish_status='published'; UPDATE website_pages SET is_published=1,published_revision_id=current_revision_id");
    $request=new App\Http\Request('POST','/forms/submit',[],['name'=>'Synthetic visitor','email'=>'visitor@example.test','message'=>'Synthetic message'],'',[]);
    return [$fixture,$app,$pdo,$request];
}

return [
    'Published phone policy governs recording and activity contains no contact fields' => static function (): void {
        [$fixture, $app, $pdo, $request] = published_form_fixture();
        try {
            $pageId = $fixture->contactPageId;
            $phoneRequest = new App\Http\Request('POST', '/forms/submit', [],
                array_replace($request->all(), ['phone' => '555-0101']), '', []);
            $app->builder()->saveDraft(1, 10, $pageId, [
                'title' => 'Contact', 'slug' => '/contact', 'form_enabled' => '1', 'form_phone' => 'hidden',
                'form_layout' => 'stacked', 'form_success_message' => 'New confirmation.',
                'hero_heading' => 'Contact the sample site',
                'hero_body' => 'Send your question to the website owner using the contact form below.',
                'form_heading' => 'Write a message', 'form_intro' => 'Tell us how we can help.',
            ], null);
            test_assert_same('Published thank-you', $app->forms()->submit(20, $pageId, $phoneRequest));
            $app->builder()->publishWebsite(1, 10, null);
            test_assert_same('New confirmation.', $app->forms()->submit(20, $pageId, $phoneRequest));
            test_assert_same(['555-0101', null], $pdo->query('SELECT submitted_phone FROM website_form_submissions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same(['New website message received.', 'New website message received.'],
                $pdo->query("SELECT message FROM service_events WHERE event_type='form_submission_received' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
            foreach ($pdo->query("SELECT context_json FROM audit_logs WHERE action='form.submitted' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $event) {
                test_assert_same(['website_id' => 20, 'page_id' => $pageId], json_decode((string) $event, true, 512, JSON_THROW_ON_ERROR));
            }
        } finally {
            unset($app, $pdo);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
    'Contact submissions share a request window for the same website and renew at the next minute' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE website_form_request_windows (website_id INTEGER PRIMARY KEY, minute_start INTEGER NOT NULL, attempts INTEGER NOT NULL)');
        App\Services\FormRequestLimit::reserve($pdo, 20, 2, 120);
        App\Services\FormRequestLimit::reserve($pdo, 20, 2, 121);
        App\Services\FormRequestLimit::reserve($pdo, 21, 2, 121);
        try {
            App\Services\FormRequestLimit::reserve($pdo, 20, 2, 150);
            throw new RuntimeException('Expected a busy response.');
        } catch (App\Services\FormRequestLimitReached $failure) {
            test_assert_same(30, $failure->retryAfterSeconds);
        }
        App\Services\FormRequestLimit::reserve($pdo, 20, 2, 180);
        test_assert_same(1, (int) $pdo->query('SELECT attempts FROM website_form_request_windows WHERE website_id=20')->fetchColumn());
        test_assert_throws(static fn () => App\Services\FormRequestLimit::reserve($pdo, 20, 2, 179), App\Services\FormRequestLimitReached::class);
        test_assert_same(180, (int) $pdo->query('SELECT minute_start FROM website_form_request_windows WHERE website_id=20')->fetchColumn());
    },
    'Contact form rejects malformed, oversized and filled hidden inputs before saving' => static function (): void {
        [$fixture, $app, $pdo, $request] = published_form_fixture();
        try {
            $cases = [
                ['name' => ['unexpected']],
                ['name' => "\xFF"],
                ['phone' => str_repeat('9', 101)],
                ['message' => str_repeat('é', 5001)],
                ['contact_extra' => 'filled'],
            ];
            foreach ($cases as $input) {
                $body = array_replace($request->all(), $input);
                $invalid = new App\Http\Request('POST', '/forms/submit', [], $body, '', [],
                    [], ['websiteId' => '20', 'pageId' => (string) $fixture->contactPageId]);
                $response = (new App\Controllers\PublicFormController($app))->submit($invalid);
                test_assert_same(422, (new ReflectionProperty($response, 'status'))->getValue($response));
            }
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='form_submission_received'")->fetchColumn());
        } finally {
            unset($pdo, $app);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
    'Multiline message length follows textarea line endings while replay compares exact stored text' => static function (): void {
        [$fixture, $app, $pdo, $request] = published_form_fixture();
        try {
            $submit = static function (array $fields) use ($fixture, $app, $request): string {
                $post = new App\Http\Request('POST', '/forms/submit', [], array_replace($request->all(), $fields), '', []);
                return $app->forms()->submit(20, $fixture->contactPageId, $post);
            };
            $atLimit = str_repeat("花\r\n", 2499) . '雪月';
            $token = str_repeat('a', 32);
            $input = ['message' => $atLimit, 'form_attempt' => $token];
            test_assert_same('Published thank-you', $submit($input));
            test_assert_same('Published thank-you', $submit($input));
            test_assert_throws(static fn () => $submit([
                'message' => str_replace("\r\n", "\n", $atLimit), 'form_attempt' => $token,
            ]), RuntimeException::class, App\Services\FormService::ATTEMPT_COLLISION_ERROR);
            foreach ([$atLimit . '星', str_repeat('x', 4999) . "\ry", str_repeat('x', 4999) . "\ny"] as $overLimit) {
                test_assert_throws(static fn () => $submit(['message' => $overLimit]),
                    RuntimeException::class, App\Services\FormService::INPUT_LENGTH_ERROR);
            }
            test_assert_throws(static fn () => $submit(['name' => str_repeat('a', 253) . "\r\nb"]),
                RuntimeException::class, App\Services\FormService::INPUT_LENGTH_ERROR);
            test_assert_same([$atLimit], $pdo->query('SELECT submitted_message FROM website_form_submissions')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='form_submission_received'")->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='form.submitted'")->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM form_delivery_intents')->fetchColumn());
        } finally {
            $fixture->cleanup();
        }
    },
    'New messages store contact details without retaining network metadata' => static function (): void {
        [$fixture, $app, $pdo, $request] = published_form_fixture();
        try {
            $body = array_replace($request->all(), ['_ip_address' => '192.0.2.1', 'message' => str_repeat('é', 5000)]);
            $requestWithMetadata = new App\Http\Request('POST', '/forms/submit', [], $body, '',
                ['REMOTE_ADDR' => '192.0.2.2', 'HTTP_USER_AGENT' => 'Synthetic browser']);
            $app->forms()->submit(20, $fixture->contactPageId, $requestWithMetadata);
            $stored = $pdo->query('SELECT submitted_message, ip_address, user_agent FROM website_form_submissions')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(['submitted_message' => $body['message'], 'ip_address' => null, 'user_agent' => null], $stored);
        } finally {
            unset($pdo, $app);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
    'Public submission accepts only published enabled form content and records once without requiring builder enrollment' => static function(): void {
        [$fixture,$app,$pdo,$request]=published_form_fixture();try {
            $pdo->exec("UPDATE websites SET builder_enrolled=0; UPDATE services SET status='suspended'");
            test_assert_same('Published thank-you',$app->forms()->submit(20,$fixture->contactPageId,$request));
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='form_submission_received'")->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Unpublished missing orphaned and foreign-revision targets reject before any database write' => static function(): void {
        foreach(['website-draft','page-draft','missing-revision','foreign-revision','missing-website','missing-service','wrong-website'] as $case) {
            [$fixture,$app,$pdo,$request]=published_form_fixture();try {
                if($case==='website-draft') {$pdo->exec("UPDATE websites SET publish_status='draft'");}
                elseif($case==='page-draft') {$pdo->exec('UPDATE website_pages SET is_published=0');}
                elseif($case==='missing-revision') {$pdo->exec('UPDATE website_pages SET published_revision_id=NULL');}
                elseif($case==='foreign-revision') {$pdo->prepare('UPDATE website_page_revisions SET page_id=:foreign WHERE page_id=:page')->execute(['foreign'=>$fixture->homePageId,'page'=>$fixture->contactPageId]);}
                elseif($case==='missing-website') {$pdo->exec('DELETE FROM websites');}
                elseif($case==='missing-service') {$pdo->exec('DELETE FROM services');}
                $before=$pdo->query('SELECT total_changes()')->fetchColumn();
                test_assert_throws(static fn()=>$app->forms()->submit($case==='wrong-website'?99:20,$fixture->contactPageId,$request),RuntimeException::class);
                test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            }finally{$fixture->cleanup();}
        }
    },
    'Malformed published JSON sections absent forms and disabled forms reject quietly before writes' => static function(): void {
        foreach(['{broken','null','42','[]','{"sections":null}','{"sections":"bad"}','{"sections":["bad"]}','{"sections":{"one":{"type":"form","enabled":true}}}','{"sections":[{"type":"content"}]}','{"sections":[{"type":"form","enabled":false}]}','{"sections":[{"type":"form","enabled":"0"}]}','{"sections":[{"type":"form","enabled":true},false]}','{"sections":[{"type":"form","enabled":false},{"type":"form","enabled":true}]}'] as $raw) {
            [$fixture,$app,$pdo,$request]=published_form_fixture();try {
                $pdo->prepare('UPDATE website_page_revisions SET content_json=:raw WHERE page_id=:page')->execute(['raw'=>$raw,'page'=>$fixture->contactPageId]);
                $before=$pdo->query('SELECT total_changes()')->fetchColumn();
                set_error_handler(static function(int $severity,string $message): never {throw new ErrorException($message,0,$severity);});
                try {test_assert_throws(static fn()=>$app->forms()->submit(20,$fixture->contactPageId,$request),RuntimeException::class);}finally{restore_error_handler();}
                test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            }finally{$fixture->cleanup();}
        }
    },
    'Published form availability and thank-you never fall back to newer disabled current drafts' => static function(): void {
        [$fixture,$app,$pdo,$request]=published_form_fixture();try {
            $pdo->prepare('INSERT INTO website_page_revisions(page_id,revision_number,content_json) VALUES(:page,2,:raw)')->execute(['page'=>$fixture->contactPageId,'raw'=>'{"sections":[{"type":"form","enabled":false,"success_message":"Draft only"}]}']);
            $draft=(int)$pdo->lastInsertId();$pdo->prepare('UPDATE website_pages SET current_revision_id=:draft WHERE id=:page')->execute(['draft'=>$draft,'page'=>$fixture->contactPageId]);
            test_assert_same('Published thank-you',$app->forms()->submit(20,$fixture->contactPageId,$request));
            $pdo->prepare('UPDATE website_pages SET published_revision_id=:draft WHERE id=:page')->execute(['draft'=>$draft,'page'=>$fixture->contactPageId]);
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();test_assert_throws(static fn()=>$app->forms()->submit(20,$fixture->contactPageId,$request),RuntimeException::class);test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Published enabled values preserve existing renderer nonempty semantics' => static function(): void {
        foreach([true,1,'1','yes'] as $enabled) {
            [$fixture,$app,$pdo,$request]=published_form_fixture();try {
                $pdo->prepare('UPDATE website_page_revisions SET content_json=:raw WHERE page_id=:page')->execute(['raw'=>json_encode(['sections'=>[['type'=>'form','enabled'=>$enabled]]],JSON_THROW_ON_ERROR),'page'=>$fixture->contactPageId]);
                $app->forms()->submit(20,$fixture->contactPageId,$request);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            }finally{$fixture->cleanup();}
        }
    },
];
