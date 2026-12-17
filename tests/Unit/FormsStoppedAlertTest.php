<?php

declare(strict_types=1);

use App\Services\FormInboxDateRange;

require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

return [
    'An exact failed job moves an unclaimed queued alert into attention without changing the visitor receipt' => static function (): void {
        [$fixture,$app,$pdo,$request] = forms_delivery_fixture();
        try {
            $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);
            for ($i = 0; $i < 6; $i++) {
                $app->forms()->submit(20,$fixture->contactPageId,$request);
            }
            $intents = $pdo->query('SELECT id, submission_id, job_id FROM form_delivery_intents ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            [$stopped,$archive,$wrongType,$wrongPayload,$unproven,$waiting] = $intents;
            $pdo->prepare('UPDATE jobs SET available_at=? WHERE id=?')->execute([gmdate('Y-m-d H:i:s'),$waiting['job_id']]);
            $mark=$pdo->prepare("UPDATE jobs SET status='failed', last_error='fixture-private-worker-detail' WHERE id=?");
            foreach ([$stopped,$archive,$wrongType,$wrongPayload,$unproven] as $intent) {
                $mark->execute([$intent['job_id']]);
            }
            $pdo->prepare("UPDATE jobs SET type='fixture.other' WHERE id=?")->execute([$wrongType['job_id']]);
            $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([
                json_encode(['intent_id'=>(int)$stopped['id']], JSON_THROW_ON_ERROR),$wrongPayload['job_id'],
            ]);
            $pdo->prepare('UPDATE form_delivery_intents SET claim_token=? WHERE id=?')->execute([str_repeat('a',48),$unproven['id']]);
            $pdo->prepare("UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=?")->execute([$archive['submission_id']]);
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            $pdo->exec('PRAGMA query_only=ON');
            $read = static fn(array $intent): array => $app->forms()->workspace(1,10,submissionId:(int)$intent['submission_id'])['message'];
            $detail = $read($stopped);
            test_assert_same('queue_stopped',$detail['email_state']);
            test_assert_true(!(bool)$detail['email_can_retry']);
            test_assert_true(!str_contains(json_encode($detail, JSON_THROW_ON_ERROR),'fixture-private-worker-detail'));
            foreach ([$wrongType,$wrongPayload,$unproven,$waiting] as $intent) {
                test_assert_same('queued',$read($intent)['email_state']);
            }
            $attention = $app->forms()->workspace(1,10,alertAttention:true);
            test_assert_same(['inbox'=>1,'archive'=>1],$attention['alertAttentionCounts']);
            test_assert_same([(int)$stopped['submission_id']],array_column($attention['messages'],'id'));
            $dates = FormInboxDateRange::fromInput(null,null);
            test_assert_true($dates !== null);
            $export = $app->forms()->exportMessages(1,10,false,true,'',null,$dates,'');
            test_assert_same([(int)$stopped['submission_id']],array_column($export,'id'));
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(array_fill(0,6,'queued'),$pdo->query('SELECT state FROM form_delivery_intents ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            unset($pdo,$app);
            $fixture->cleanup();
        }
    },
    'An old exact reservation needs read-only review, but not a fresh reservation or an unproven hold' => static function (): void {
        [$fixture,$app,$pdo,$request] = forms_delivery_fixture();
        try {
            $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);
            for ($i = 0; $i < 5; $i++) {
                $app->forms()->submit(20,$fixture->contactPageId,$request);
            }
            [$old,$fresh,$bad,$claim,$waiting] = $pdo->query(
                'SELECT id,submission_id,job_id FROM form_delivery_intents ORDER BY id'
            )->fetchAll(PDO::FETCH_ASSOC);
            $reserve = $pdo->prepare("UPDATE jobs SET status='running', attempts=1, reserved_by='private-fixture-worker', reserved_at=? WHERE id=?");
            foreach ([$old,$bad,$claim] as $intent) {
                $reserve->execute(['2000-01-01 00:00:00',$intent['job_id']]);
            }
            $reserve->execute([gmdate('Y-m-d H:i:s'),$fresh['job_id']]);
            $pdo->prepare('UPDATE jobs SET available_at=? WHERE id=?')->execute([gmdate('Y-m-d H:i:s'),$waiting['job_id']]);
            $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([
                json_encode(['intent_id'=>(int)$old['id']], JSON_THROW_ON_ERROR),$bad['job_id'],
            ]);
            $pdo->prepare('UPDATE form_delivery_intents SET claim_token=? WHERE id=?')->execute([str_repeat('b',48),$claim['id']]);
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            $pdo->exec('PRAGMA query_only=ON');
            $read = static fn(array $intent): array => $app->forms()->workspace(1,10,submissionId:(int)$intent['submission_id'])['message'];
            $detail = $read($old);
            test_assert_same('queue_delayed',$detail['email_state']);
            test_assert_true(!(bool)$detail['email_can_retry']);
            test_assert_true(!str_contains(json_encode($detail, JSON_THROW_ON_ERROR),'private-fixture-worker'));
            foreach ([$fresh,$bad,$claim,$waiting] as $intent) {
                test_assert_same('queued',$read($intent)['email_state']);
            }
            $attention = $app->forms()->workspace(1,10,alertAttention:true);
            test_assert_same(['inbox'=>1,'archive'=>0],$attention['alertAttentionCounts']);
            test_assert_same([(int)$old['submission_id']],array_column($attention['messages'],'id'));
            $dates = FormInboxDateRange::fromInput(null,null);
            test_assert_true($dates !== null);
            $export = $app->forms()->exportMessages(1,10,false,true,'',null,$dates,'');
            test_assert_same([(int)$old['submission_id']],array_column($export,'id'));
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        } finally {
            unset($pdo,$app);
            $fixture->cleanup();
        }
    },
    'An overdue eligible queued alert needs read-only review, not a fresh or scheduled alert' => static function (): void {
        [$fixture,$app,$pdo,$request] = forms_delivery_fixture();
        try {
            $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);
            for ($i=0; $i<7; ++$i) {
                $app->forms()->submit(20,$fixture->contactPageId,$request);
            }
            [$old,$fresh,$future,$wrong,$claimed,$exhausted,$archived]=$pdo->query(
                'SELECT id,submission_id,job_id FROM form_delivery_intents ORDER BY id'
            )->fetchAll(PDO::FETCH_ASSOC);
            $setDue=$pdo->prepare('UPDATE jobs SET available_at=? WHERE id=?');
            foreach ([$old,$wrong,$claimed,$exhausted,$archived] as $intent) {
                $setDue->execute(['2000-01-01 00:00:00',$intent['job_id']]);
            }
            $setDue->execute([gmdate('Y-m-d H:i:s'),$fresh['job_id']]);
            $setDue->execute(['2099-01-01 00:00:00',$future['job_id']]);
            $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([
                json_encode(['intent_id'=>(int)$old['id']],JSON_THROW_ON_ERROR),$wrong['job_id'],
            ]);
            $pdo->prepare("UPDATE jobs SET reserved_by='private-queue-fixture' WHERE id=?")->execute([$claimed['job_id']]);
            $pdo->prepare('UPDATE jobs SET attempts=max_attempts WHERE id=?')->execute([$exhausted['job_id']]);
            $pdo->prepare('UPDATE website_form_submissions SET inbox_archived_at=NOW() WHERE id=?')->execute([$archived['submission_id']]);
            $writes=$pdo->query('SELECT total_changes()')->fetchColumn();
            $pdo->exec('PRAGMA query_only=ON');
            $read=static fn (array $intent): array => $app->forms()->workspace(1,10,submissionId:(int)$intent['submission_id'])['message'];
            $detail=$read($old);
            test_assert_same('queue_waiting',$detail['email_state']);
            test_assert_true(!(bool)$detail['email_can_retry']);
            foreach ([$fresh,$future,$wrong,$claimed,$exhausted] as $intent) {
                test_assert_same('queued',$read($intent)['email_state']);
            }
            $workspace=$app->forms()->workspace(1,10,alertAttention:true);
            test_assert_same(['inbox'=>1,'archive'=>1],$workspace['alertAttentionCounts']);
            test_assert_same([(int)$old['submission_id']],array_column($workspace['messages'],'id'));
            $dates=FormInboxDateRange::fromInput(null,null);
            test_assert_true($dates!==null);
            $export=$app->forms()->exportMessages(1,10,false,true,'',null,$dates,'');
            test_assert_same([(int)$old['submission_id']],array_column($export,'id'));
            test_assert_same($writes,$pdo->query('SELECT total_changes()')->fetchColumn());
        } finally {
            unset($pdo,$app);
            $fixture->cleanup();
        }
    },
];
