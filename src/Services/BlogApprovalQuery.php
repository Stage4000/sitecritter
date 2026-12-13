<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final readonly class BlogApprovalQuery
{
    public const STATES = ['all','pending','needs_review','cancelled','selected','due'];

    private function __construct(public string $state, public string $title, public ?string $topic, public ?string $after) {}

    /** @param array<mixed> $input */
    public static function fromInput(array $input): self
    {
        $state = $input['state'] ?? 'all';
        if (!is_string($state) || !in_array($state, self::STATES, true)) throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::State);
        $title = BlogService::titleSearch($input['q'] ?? '');
        if ($title === null) throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::Title);
        $topic = $input['topic'] ?? null;
        if ($topic === '') $topic = null;
        if ($topic !== null && (!is_string($topic) || $topic !== trim($topic) || strlen($topic) > 80
            || preg_match('//u', $topic) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $topic))) {
            throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::Topic);
        }
        $after = $input['after'] ?? null;
        if ($after === '') $after = null;
        if ($after !== null) {
            if (!is_string($after)) throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::Cursor);
            self::decodeCursor($after);
        }
        return new self($state, $title, $topic, $after);
    }

    public static function cursor(string $utc, int $article): string
    {
        return rtrim(strtr(base64_encode($utc . '|' . $article), '+/', '-_'), '=');
    }

    /** @return array{string,int} */
    public static function decodeCursor(string $cursor): array
    {
        if (preg_match('/\A[A-Za-z0-9_-]{28,64}\z/D', $cursor) !== 1) throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::Cursor);
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        if (!is_string($decoded) || preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2})\|([1-9][0-9]*)\z/D', $decoded, $parts) !== 1) {
            throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::Cursor);
        }
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parts[1], new DateTimeZone('UTC'));
        $article = PlatformSuperAdmin::id($parts[2]);
        if ($instant === false || $instant->format('Y-m-d H:i:s') !== $parts[1] || $article === null
            || self::cursor($parts[1], $article) !== $cursor) throw new BlogApprovalQueryRejected(BlogApprovalQueryRejection::Cursor);
        return [$parts[1], $article];
    }

    /** @param array<string,string|null> $changes */
    public function url(int $service, array $changes = []): string
    {
        $values = ['state'=>$this->state, 'q'=>$this->title, 'topic'=>$this->topic, 'after'=>$this->after];
        foreach ($changes as $key=>$value) {
            if (!array_key_exists($key, $values)) throw new DomainException('Invalid approval navigation field.');
            $values[$key] = $value;
        }
        return '/services/' . $service . '/articles?' . http_build_query(['view'=>'approvals'] + 
            array_filter($values, static fn($value): bool=>$value !== null && $value !== ''), '', '&', PHP_QUERY_RFC3986);
    }
}
