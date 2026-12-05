<?php
declare(strict_types=1);

use App\Services\FormsAlertMessage;

return [
    'Forms alert keeps its subject and exact plain-text body with absent optional fields' => static function (): void {
        test_assert_same('New website contact message', FormsAlertMessage::SUBJECT);
        test_assert_same(
            "A visitor submitted a website contact form.\n\nName: Zoë <example>\nEmail: zoe@example.invalid\nPhone: \n\nFirst line\nSecond line",
            FormsAlertMessage::body('Zoë <example>', 'zoe@example.invalid', '', "First line\nSecond line")
        );
    },
    'Sample alert is a fixed synthetic message using the same formatter as delivery' => static function (): void {
        test_assert_same(
            FormsAlertMessage::body('Sample visitor', 'visitor@example.invalid', '503-555-0147', 'Could you tell me when you are open this weekend?'),
            FormsAlertMessage::sampleBody()
        );
    },
];
