<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

/** @param array<string,mixed> $body */
function public_receipt_response(string|RuntimeException $outcome, array $body = ['message'=>'PRIVATE-USER-TEXT']): array
{
    $forms = new class($outcome) extends App\Services\FormService {
        public int $calls=0;
        public function __construct(private readonly string|RuntimeException $outcome) {}
        public function submit(int $websiteId,int $pageId,App\Http\Request $request): string {
            $this->calls++;test_assert_same(20,$websiteId);test_assert_same(30,$pageId);
            if($this->outcome instanceof RuntimeException) {throw $this->outcome;}
            return $this->outcome;
        }
    };
    $app=new class($forms) extends App\Application {
        public function __construct(private readonly App\Services\FormService $fake) {parent::__construct([]);}
        public function forms(): App\Services\FormService {return $this->fake;}
    };
    $response=(new App\Controllers\PublicFormController($app))->submit(new App\Http\Request('POST','/forms/submit/20/30',[],$body,'', ['HTTP_REFERER'=>'https://malicious.example'],[],['websiteId'=>'20','pageId'=>'30']));
    test_assert_same(1,$forms->calls);
    return ['status'=>(new ReflectionProperty($response,'status'))->getValue($response),'body'=>(new ReflectionProperty($response,'body'))->getValue($response),
        'headers'=>(new ReflectionProperty($response,'headers'))->getValue($response)];
}

return [
    'Every public form receipt refuses storage and suppresses referrer and indexing' => static function (): void {
        foreach (['Thanks.', new App\Services\FormRequestLimitReached(24),
            new RuntimeException(App\Services\FormService::ATTEMPT_COLLISION_ERROR),
            new RuntimeException(App\Services\FormService::TARGET_CHANGED_ERROR),
            new RuntimeException('Name, email, and message are required.'),
            new RuntimeException('SYNTHETIC_PRIVATE_PROVIDER_DETAIL')] as $outcome) {
            $response = public_receipt_response($outcome);
            test_assert_same('private, no-store', $response['headers']['Cache-Control']);
            test_assert_same('no-referrer', $response['headers']['Referrer-Policy']);
            test_assert_same('noindex, nofollow', $response['headers']['X-Robots-Tag']);
            test_assert_same('nosniff', $response['headers']['X-Content-Type-Options']);
            test_assert_true(!str_contains($response['body'], 'PRIVATE-USER-TEXT'));
        }
    },
    'A busy contact form returns a retry time and plain instructions' => static function (): void {
        $response = public_receipt_response(new App\Services\FormRequestLimitReached(24));
        test_assert_same(429, $response['status']);
        test_assert_same('24', $response['headers']['Retry-After']);
        test_assert_true(str_contains($response['body'], 'Wait up to a minute, then return to the form and try again.'));
    },
    'Public form receipt confirms stored message without claiming email delivery and escapes website note' => static function(): void {
        $response=public_receipt_response("Thank you <img src=x onerror=alert(1)>\nWe will review your inquiry.");$html=$response['body'];
        test_assert_same(200,$response['status']);test_assert_true(str_contains($html,'Message received') && str_contains($html,'saved for the website owner'));
        test_assert_true(!str_contains($html,'Message sent') && !str_contains($html,'<img src=x'));
        test_assert_true(str_contains($html,'&lt;img src=x onerror=alert(1)&gt;') && str_contains($html,'A note from the website'));
        test_assert_true(str_contains($html,'does not confirm an email notification'));
    },
    'Public form validation allows only known actionable correction messages' => static function(): void {
        foreach(['Name, email, and message are required.','Enter a valid email address.'] as $error) {
            $response=public_receipt_response(new RuntimeException($error));test_assert_same(422,$response['status']);
            test_assert_true(str_contains($response['body'],$error) && str_contains($response['body'],'Return to the form to make the correction'));
        }
    },
    'A required field receipt names only the missing fields and never repeats what the visitor wrote' => static function (): void {
        $required = new RuntimeException('Name, email, and message are required.');
        $valid = ['name' => 'PRIVATE-VISITOR', 'email' => 'private@example.invalid', 'message' => '<PRIVATE-MESSAGE>'];
        foreach ([
            [['name' => " \t"], ['Name']],
            [['email' => ''], ['Email']],
            [['message' => "\r\n "], ['Message']],
            [['email' => '', 'name' => null, 'message' => '  '], ['Name', 'Email', 'Message']],
        ] as [$changes, $fields]) {
            $response = public_receipt_response($required, $changes + $valid);
            test_assert_same(422, $response['status']);
            test_assert_same('private, no-store', $response['headers']['Cache-Control']);
            $html = $response['body'];
            test_assert_true(str_contains($html, 'What to fix'));
            preg_match_all('~<li><strong>([^<]+)</strong>~', $html, $labels);
            test_assert_same($fields, $labels[1]);
            test_assert_true(!str_contains($html, 'PRIVATE-VISITOR') && !str_contains($html, 'PRIVATE-MESSAGE')
                && !str_contains($html, 'private@example.invalid'));
        }
        foreach (['Thanks', new RuntimeException('Provider offline'), new App\Services\FormRequestLimitReached(7),
            new RuntimeException(App\Services\FormService::UNEXPECTED_FIELD_ERROR)] as $other) {
            $response = public_receipt_response($other, []);
            test_assert_true(!str_contains($response['body'], 'What to fix'));
        }
    },
    'A form replaced during submission reports the confirmed absence of a saved receipt' => static function (): void {
        $response = public_receipt_response(new RuntimeException(App\Services\FormService::TARGET_CHANGED_ERROR));
        test_assert_same(409, $response['status']);
        test_assert_true(str_contains($response['body'], 'Your message was not saved. Reopen the website'));
        test_assert_true(!str_contains($response['body'], 'PRIVATE-USER-TEXT'));
    },
    'Receipt headings distinguish saved, correctable, changed and unconfirmed outcomes' => static function (): void {
        $cases = [
            ['Thanks.', 200, 'receipt--saved', 'Saved response'],
            [new RuntimeException('Enter a valid email address.'), 422, 'receipt--correction', 'Needs correction'],
            [new RuntimeException(App\Services\FormService::ATTEMPT_COLLISION_ERROR), 409, 'receipt--collision', 'Changes not saved'],
            [new RuntimeException(App\Services\FormService::TARGET_CHANGED_ERROR), 409, 'receipt--changed', 'Not saved'],
            [new RuntimeException('SYNTHETIC_PRIVATE_PROVIDER_DETAIL'), 503, 'receipt--unconfirmed', 'Unconfirmed'],
        ];
        foreach ($cases as [$outcome, $status, $class, $label]) {
            $response = public_receipt_response($outcome);
            test_assert_same($status, $response['status']);
            test_assert_true(str_contains($response['body'], $class) && str_contains($response['body'], $label));
        }
    },
    'Operational receipt failures do not leak errors or claim no write occurred or encourage duplicate retry' => static function(): void {
        foreach([new PDOException('SQLSTATE PRIVATE-DB-CREDENTIAL'),new RuntimeException('Form target page was not found.'),new RuntimeException('audit failed after durable INSERT PRIVATE-AUDIT')] as $error) {
            $response=public_receipt_response($error);test_assert_same(503,$response['status']);$html=$response['body'];
            test_assert_true(str_contains($html,'may have been saved') && str_contains($html,'before sending it again'));
            test_assert_true(!str_contains($html,$error->getMessage()) && !str_contains($html,'PRIVATE-USER-TEXT'));
        }
    },
    'Atomic storage failure leaves no message and receives a conservative uncertainty response without retry' => static function(): void {
        $fixture=new Tests\Support\BuilderSocialLinksFixture();try {
            $app=$fixture->application();$pdo=$app->db()->pdo();
            $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT; ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT; ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT; ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT; DROP TABLE service_events;');
            // Model a legitimately published enabled contact form, including future receipt gates.
            $pdo->prepare('UPDATE website_page_revisions SET content_json=:content WHERE page_id=:page')->execute([
                'content'=>'{"sections":[{"type":"form","enabled":true}]}','page'=>$fixture->contactPageId,
            ]);
            $pdo->exec("UPDATE websites SET publish_status='published'; UPDATE website_pages SET is_published=1,published_revision_id=current_revision_id");
            $request=new App\Http\Request('POST','/forms/submit',[],['name'=>'Synthetic visitor','email'=>'visitor@example.test','message'=>'Synthetic message only'],'',[],[],['websiteId'=>'20','pageId'=>(string)$fixture->contactPageId]);
            $response=(new App\Controllers\PublicFormController($app))->submit($request);
            test_assert_same(503,(new ReflectionProperty($response,'status'))->getValue($response));
            $html=(new ReflectionProperty($response,'body'))->getValue($response);test_assert_true(str_contains($html,'may have been saved'));
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_true(!str_contains($html,'service_events') && !str_contains($html,'Synthetic message only'));
        }finally{$fixture->cleanup();}
    },
    'Receipt recovery is accessible and never trusts referrer or javascript URLs' => static function(): void {
        $html=public_receipt_response('')['body'];
        test_assert_true(str_contains($html,'type="button"') && str_contains($html,'id="return-button" disabled'));
        test_assert_true(str_contains($html,'window.history.length > 1') && str_contains($html,'window.history.back()'));
        test_assert_true(str_contains($html,'min-height: 44px') && str_contains($html,':focus-visible') && str_contains($html,'overflow-wrap: anywhere'));
        test_assert_true(str_contains($html,'Use your browser’s Back button'));
        test_assert_true(!str_contains($html,'javascript:') && !str_contains($html,'malicious.example') && !str_contains($html,'<form'));
    },
];
