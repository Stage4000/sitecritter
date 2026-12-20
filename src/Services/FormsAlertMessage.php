<?php
declare(strict_types=1);

namespace App\Services;

/** Plain-text message shared by the delivery adapter and the synthetic preview. */
final class FormsAlertMessage
{
    public const SUBJECT = 'New website contact message';

    public static function body(
        string $name,
        string $email,
        string $phone,
        string $message,
        ?string $question = null,
        ?string $answer = null,
    ): string {
        $choice = $question !== null && $answer !== null ? "\n\n" . $question . "\n" . $answer : '';
        return "A visitor submitted a website contact form.\n\nName: " . $name
            . "\nEmail: " . $email . "\nPhone: " . $phone . $choice . "\n\n" . $message;
    }

    public static function sampleBody(): string
    {
        return self::body(
            'Sample visitor',
            'visitor@example.invalid',
            '503-555-0147',
            'Could you tell me when you are open this weekend?'
        );
    }
}
