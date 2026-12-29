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
        private readonly ?\Closure $mailSender = null,
        private readonly ?NativeMailAdmission $nativeAdmission = null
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
            $storagePath . '/transactional-email.log',
            nativeAdmission: new NativeMailAdmission((array) ($notificationsConfig['outbound'] ?? []))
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
            throw new NotificationTransportRefused(NotificationRefusalReason::InvalidRecipient);
        }

        if ($subject === '' || $message === '') {
            throw new NotificationTransportRefused(NotificationRefusalReason::MissingContent);
        }

        return match ($this->transport) {
            'mail' => $this->sendViaMail($toEmail, $subject, $message),
            'log', '' => $this->sendViaLog($toEmail, $subject, $message),
            default => throw new NotificationTransportRefused(NotificationRefusalReason::UnsupportedTransport),
        };
    }

    public function hasNativeSender(): bool
    {
        return $this->transport === 'mail' && $this->nativeAdmission?->configuredFor($this->fromAddress) === true;
    }

    /**
     * @return array<mixed>
     */
    private function sendViaMail(string $toEmail, string $subject, string $message): array
    {
        $headerSubject = self::mimeSubject($subject);
        $toEmail = self::printableRecipient($toEmail);
        // Allocate the opaque reference before submitting to avoid ambiguous delivery.
        $reference = 'mail-' . bin2hex(random_bytes(20));
        $headers = [
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'From' => $this->formatFromHeader(),
        ];

        if ($this->nativeAdmission?->allows($this->fromAddress) !== true) {
            throw new NotificationTransportRefused(NotificationRefusalReason::SenderDnsUnavailable);
        }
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
            throw new NotificationTransportRefused(NotificationRefusalReason::MailRefused);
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
            throw new NotificationTransportRefused(NotificationRefusalReason::LogUnavailable);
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

    /**
     * mail() receives a single, bounded ASCII header line. Encode each
     * UTF-8 word separately without splitting any multibyte character.
     */
    private static function mimeSubject(string $subject): string
    {
        if (strlen($subject) > 700 || preg_match('/[\x00-\x1f\x7f]/', $subject) !== 0
            || preg_match_all('/./us', $subject, $parts) === false) {
            throw new NotificationTransportRefused(NotificationRefusalReason::InvalidSubject);
        }
        $words = [];
        $chunk = '';
        foreach ($parts[0] as $character) {
            if (strlen($chunk) + strlen($character) > 45) {
                $words[] = self::mimeWord($chunk);
                $chunk = '';
            }
            $chunk .= $character;
        }
        if ($chunk !== '') {
            $words[] = self::mimeWord($chunk);
        }
        $header = implode(' ', $words);
        // RFC 5322's 998-byte line limit includes the "Subject: " prefix.
        if ($header === '' || strlen($header) > 989) {
            throw new NotificationTransportRefused(NotificationRefusalReason::LongSubject);
        }

        return $header;
    }

    private static function mimeWord(string $chunk): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=';
        return '=?UTF-8?B?' . self::rebuildAscii(base64_encode($chunk), $alphabet) . '?=';
    }

    /**
     * Rebuild the validated single mailbox using only printable ASCII. Do
     * not strip bytes or render a different mailbox than the one validated.
     */
    private static function printableRecipient(string $address): string
    {
        $alphabet = ' !"#$%&' . "'" . '()*+,-./0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\]^_'
            . chr(96) . 'abcdefghijklmnopqrstuvwxyz{|}~';
        return self::rebuildAscii($address, $alphabet);
    }

    private static function rebuildAscii(string $value, string $alphabet): string
    {
        $result = '';
        for ($i = 0, $length = strlen($value); $i < $length; $i++) {
            $position = strpos($alphabet, $value[$i]);
            if ($position === false) {
                throw new NotificationTransportRefused(NotificationRefusalReason::InvalidHeaderByte);
            }
            $result .= $alphabet[$position];
        }

        return $result;
    }

    private function formatFromHeader(): string
    {
        $address = filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL);
        $headerName = preg_replace('/[\x00-\x1f\x7f]/', '', $this->fromName);
        if (!is_string($address) || preg_match('/[\x00-\x1f\x7f]/', $address) !== 0
            || $headerName === null || $headerName !== $this->fromName) {
            throw new NotificationTransportRefused(NotificationRefusalReason::InvalidSender);
        }
        $name = addcslashes($headerName, '\"');

        return '"' . $name . '" <' . $address . '>';
    }
}
