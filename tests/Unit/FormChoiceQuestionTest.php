<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

use App\Http\Request;
use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use App\Services\FormChoiceQuestion;
use App\Services\FormInboxDateRange;
use App\Services\FormService;
use App\Services\FormsDeliveryService;
use App\Services\FormsInboxCsv;

require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

return [
    'Choice questions are typed, bounded and recover editable text after a rejected save' => static function (): void {
        $block = ['type' => 'form', 'enabled' => true];
        $choice = ['label' => 'Which workshop?', 'options' => ['Repair', 'Build'], 'required' => false];
        $parse = static fn (mixed $value) => BuilderBlockStack::parse(
            json_encode([$block + ['choice' => $value]], JSON_THROW_ON_ERROR), [], ''
        )[0]['choice'];
        test_assert_same($choice, $parse($choice + ['ignored' => 'not stored']));
        test_assert_same($choice, $parse(['options' => [" Repair\u{00a0}", 'Build']] + $choice));
        $options = ['0', 'B', 'C', 'D', 'E', str_repeat('é', 60)];
        test_assert_same($options, $parse(['options' => $options] + $choice)['options']);
        foreach ([
            null, [], false, ['label' => "Line\nbreak"], ['label' => "\u{200b}"], ['label' => str_repeat('é', 101)],
            ['options' => ['one']], ['options' => [...$options, 'G']], ['options' => ['One', "\tTwo"]],
            ['options' => ['One', '  ONE ']], ['options' => ['Two words', 'two   Words']],
            ['options' => ['A', 'Skip this question']], ['options' => ['B', str_repeat('ü', 61)]],
            ['options' => [1, 'B']], ['options' => ['C', ['nested']]], ['required' => 1],
        ] as $bad) {
            $value = is_array($bad) && $bad ? $bad + $choice : $bad;
            test_assert_throws(static fn () => $parse($value), BuilderPageValidationException::class, 'block');
        }
        $invalid = ['options' => ['First', '', 'First']] + $choice;
        $recovered = BuilderBlockStack::recover(json_encode([$block + ['choice' => $invalid]], JSON_THROW_ON_ERROR));
        test_assert_same(['First', '', 'First'], $recovered[0]['choice']['options']);
        test_assert_same('Which workshop?', $recovered[0]['choice']['label']);
        test_assert_true(!isset(BuilderBlockStack::parse(json_encode([$block]), [], '')[0]['choice']));
    },
    'Only a posted answer from the current published list can be accepted' => static function (): void {
        $choice = ['label' => 'Which workshop?', 'options' => ['Repair', 'Build'], 'required' => true];
        $version = ['choice_version' => FormChoiceQuestion::fromSection(['choice' => $choice])->version()];
        $post = static fn (array $form, array $body, array $query = []) =>
            FormChoiceQuestion::response($form, new Request('POST', '/', $query, $body, '', []));
        $form = ['choice' => $choice];
        foreach ([null, '', 1, [], '01', '2', '-1', 'Repair', ' 0'] as $bad) {
            test_assert_throws(static fn () => $post($form, $version + ['choice_answer' => $bad]),
                RuntimeException::class, FormChoiceQuestion::INVALID_ANSWER);
        }
        $answer = ['choice_answer' => '0'];
        test_assert_throws(static fn () => $post($form, $version, $answer), RuntimeException::class, FormService::UNEXPECTED_FIELD_ERROR);
        test_assert_throws(static fn () => $post($form, $answer, $version), RuntimeException::class, FormService::UNEXPECTED_FIELD_ERROR);
        foreach ([[], ['choice' => ['label' => 'New question'] + $choice], ['choice' => ['options' => ['Build', 'Repair']] + $choice]] as $new) {
            test_assert_throws(static fn () => $post($new, $version + $answer), RuntimeException::class, FormService::TARGET_CHANGED_ERROR);
        }
        $choice['required'] = false;
        $optional = ['choice_version' => FormChoiceQuestion::fromSection(['choice' => $choice])->version()];
        $empty = ['choice_question' => null, 'choice_answer' => null];
        test_assert_same($empty, $post([], []));
        test_assert_same($empty, $post(['choice' => $choice], $optional));
        test_assert_same($empty, $post(['choice' => $choice], $optional + ['choice_answer' => '']));
        test_assert_same(['choice_question' => 'Which workshop?', 'choice_answer' => 'Repair'],
            $post(['choice' => $choice], $optional + $answer, ['choice_answer' => '1']));
    },
    'A choice survives later page edits, delivery failure, inbox search, and spreadsheet export' => static function (): void {
        [$fixture, $app, $pdo] = forms_delivery_fixture();
        try {
            $choice = ['label' => '=Which track?', 'options' => ['Basic', '+Advanced 100%'], 'required' => false];
            $revision = $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE page_id=?');
            $revision->execute([json_encode(['sections' => [['type' => 'form', 'enabled' => true, 'choice' => $choice]]]), $fixture->contactPageId]);
            $post = new Request('POST', '/', [], [
                'name' => 'Visitor', 'email' => 'sample@example.invalid', 'message' => 'Can we talk?',
                'choice_version' => FormChoiceQuestion::fromSection(['choice' => $choice])->version(), 'choice_answer' => '1',
            ], '', []);
            $job = forms_delivery_queued($app, $fixture, $post);
            test_assert_same(['intent_id' => 1], $job['payload']);
            $revision->execute(['{"sections":[{"type":"form","enabled":true}]}', $fixture->contactPageId]);
            $sent = [];
            $transport = \Tests\Support\SyntheticMail::forms(['transport' => 'mail', 'from_address' => 'sender@example.test'],
                static function ($to, $subject, $body, $headers) use (&$sent): bool {
                    $sent[] = [$subject, $body, $headers];
                    return false;
                });
            (new FormsDeliveryService($app, $transport))->handle($job);
            test_assert_count(1, $sent);
            test_assert_true(str_contains($sent[0][1], "=Which track?\n+Advanced 100%\n\nCan we talk?"));
            test_assert_true(!str_contains($sent[0][0] . $sent[0][2], 'Advanced'));
            $forms = $app->forms();
            $results = $forms->workspace(1, 10, messageSearch: 'Advanced 100%')['messages'];
            test_assert_count(1, $results);
            test_assert_true(!array_key_exists('choice_answer', $results[0]));
            test_assert_same([], $forms->workspace(1, 10, messageSearch: '100_')['messages']);
            $id = (int) $results[0]['id'];
            test_assert_throws(static fn () => $forms->workspace(2, 10, submissionId: $id), RuntimeException::class);
            $message = $forms->workspace(1, 10, submissionId: $id)['message'];
            test_assert_same('=Which track?', $message['choice_question']);
            test_assert_same('+Advanced 100%', $message['choice_answer']);
            test_assert_same('Can we talk?', $message['submitted_message']);
            $export = $forms->exportMessages(1, 10, false, false, 'Advanced', null, FormInboxDateRange::fromInput('', ''), '');
            $csv = FormsInboxCsv::render($export);
            test_assert_true(str_contains($csv, "Message,Question,Answer\r\n"));
            test_assert_true(str_contains($csv, "\"'=Which track?\",\"'+Advanced 100%\""));
            foreach (['audit_logs', 'service_events', 'jobs'] as $table) {
                $log = json_encode($pdo->query('SELECT * FROM ' . $table)->fetchAll(), JSON_THROW_ON_ERROR);
                test_assert_true(!str_contains($log, 'Advanced') && !str_contains($log, 'Which track?'));
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
