<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class TransactionalEmailService
{
    public function __construct(
        private readonly string $transport,
        private readonly string $fromAddress,
        private readonly string $fromName,
        private readonly string $logPath,
        private readonly ?\Closure $mailSender = null
    ) {
    }

    /**
     * @param array<mixed> $notificationsConfig
     * @param array<mixed> $pathsConfig
     */
    public static function fromConfig(array $notificationsConfig, array $pathsConfig): self
    {
        $storagePath = rtrim((string) ($pathsConfig['storage'] ?? ''), '/\\');
        if ($storagePath === '') {
            $storagePath = sys_get_temp_dir();
        }

        return new self(
            strtolower(trim((string) ($notificationsConfig['email_transport'] ?? 'log'))),
            trim((string) ($notificationsConfig['mail_from_address'] ?? 'no-reply@example.test')),
            trim((string) ($notificationsConfig['mail_from_name'] ?? 'Unified Hosting Platform')),
            $storagePath . '/transactional-email.log'
        );
    }

    /**
     * @return array<mixed>
     */
    public function send(string $toEmail, string $subject, string $message): array
    {
        $toEmail = filter_var(strtolower(trim($toEmail)), FILTER_VALIDATE_EMAIL);
        $subject = trim($subject);
        $message = trim($message);

        if (!is_string($toEmail)) {
            throw new NotificationTransportRefused('Transactional email requires a valid recipient address.');
        }

        if ($subject === '' || $message === '') {
            throw new NotificationTransportRefused('Transactional email requires a subject and message.');
        }

        return match ($this->transport) {
            'mail' => $this->sendViaMail($toEmail, $subject, $message),
            'log', '' => $this->sendViaLog($toEmail, $subject, $message),
            default => throw new NotificationTransportRefused('Unsupported notification email transport.'),
        };
    }

    /**
     * @return array<mixed>
     */
    private function sendViaMail(string $toEmail, string $subject, string $message): array
    {
        $headerSubject = preg_replace('/[\x00-\x1f\x7f]/', '', $subject);
        if ($headerSubject === null || $headerSubject !== $subject) {
            throw new NotificationTransportRefused('Transactional email requires a single-line subject.');
        }
        // Allocate the opaque reference before submitting to avoid ambiguous delivery.
        $reference = 'mail-' . bin2hex(random_bytes(20));
        $headers = [
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'From' => $this->formatFromHeader(),
        ];

        if ($this->mailSender !== null) {
            $lines = [];
            foreach ($headers as $name => $value) {
                $lines[] = $name . ': ' . $value;
            }
            $sent = (bool) ($this->mailSender)($toEmail, $headerSubject, $message, implode("\r\n", $lines));
        } else {
            $sent = mail($toEmail, $headerSubject, $message, $headers);
        }

        if (!$sent) {
            throw new NotificationTransportRefused('PHP mail transport failed to send transactional email.');
        }

        return [
            'provider' => 'php-mail',
            'reference' => $reference,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function sendViaLog(string $toEmail, string $subject, string $message): array
    {
        $directory = dirname($this->logPath);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new NotificationTransportRefused('Unable to create transactional email log directory.');
        }

        $entry = json_encode([
            'timestamp' => date('c'),
            'to' => $toEmail,
            'from' => $this->fromAddress,
            'subject' => $subject,
            'message' => $message,
        ], JSON_THROW_ON_ERROR);

        $line = $entry . PHP_EOL;
        if (file_put_contents($this->logPath, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new RuntimeException('The complete transactional email log write could not be confirmed.');
        }

        return [
            'provider' => 'log',
            'reference' => 'log-' . substr(hash('sha256', $entry), 0, 40),
        ];
    }

    private function formatFromHeader(): string
    {
        $address = filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL);
        $headerName = preg_replace('/[\x00-\x1f\x7f]/', '', $this->fromName);
        if (!is_string($address) || preg_match('/[\x00-\x1f\x7f]/', $address) !== 0
            || $headerName === null || $headerName !== $this->fromName) {
            throw new NotificationTransportRefused('Transactional email requires a valid single-line sender.');
        }
        $name = addcslashes($headerName, '\"');

        return '"' . $name . '" <' . $address . '>';
    }
}
