<?php
declare(strict_types=1);
namespace App\Services;

use Closure;
use DomainException;

/** No visitor controlled headers. Invocation errors are always potentially handed off. */
class FormsDeliveryTransport
{
    /** @param array<mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly ?Closure $sender = null,
        private readonly ?NativeMailAdmission $nativeAdmission = null
    ) {}
    public static function validAddress(string $address): bool
    {
        return strlen($address) <= 254 && !str_contains($address,"\r") && !str_contains($address,"\n")
            && filter_var($address,FILTER_VALIDATE_EMAIL) !== false;
    }
    public function preflight(string $recipient): void
    {
        if (!self::validAddress($recipient) || !self::validAddress((string)($this->config['from_address'] ?? ''))
            || !in_array($this->config['transport'] ?? null,['log','mail'],true)) {
            throw new DomainException('Email sending configuration needs attention.');
        }
    }
    public function send(string $recipient,string $body): string
    {
        $this->preflight($recipient);
        if ($this->config['transport'] === 'log') { return 'recorded'; }
        $headers="MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: ".$this->config['from_address'];
        // Only here, after the claim transaction commits. Never wait for DNS under its locks.
        $admission = $this->nativeAdmission ?? new NativeMailAdmission((array) ($this->config['outbound'] ?? []));
        if (!$admission->allows((string) $this->config['from_address'])) {
            return 'failed_preflight';
        }
        if ($this->sender !== null) {
            $accepted = ($this->sender)($recipient, FormsAlertMessage::SUBJECT, $body, $headers);
        } else {
            $accepted = mail($recipient, FormsAlertMessage::SUBJECT, $body, $headers);
        }
        if ($accepted !== true) { throw new \RuntimeException('Mail handoff was not confirmed.'); }
        return 'accepted';
    }
}
