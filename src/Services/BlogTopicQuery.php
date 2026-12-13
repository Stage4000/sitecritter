<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Navigation and bounded selections only; none of these values grants access. */
final readonly class BlogTopicQuery
{
    public const TOPIC_PAGE = 50;
    public const ARTICLE_PAGE = 25;
    public const BATCH_LIMIT = 20;

    private function __construct(
        public ?string $topic,
        public bool $unclassified,
        public string $title,
        public ?int $before,
        public ?string $topicAfter,
    ) {}

    /** @param array<mixed> $input */
    public static function fromInput(array $input): self
    {
        $topic = $input['topic'] ?? null;
        if ($topic === '') $topic = null;
        if ($topic !== null) $topic = self::savedLabel($topic);
        $unclassified = $input['unclassified'] ?? null;
        if (!in_array($unclassified, [null, '0', '1'], true)) {
            throw new BlogTopicRejected(BlogTopicRejection::NoTopicChoice);
        }
        if ($topic !== null && $unclassified === '1') {
            throw new BlogTopicRejected(BlogTopicRejection::ConflictingFilters);
        }
        $title = BlogService::titleSearch($input['q'] ?? '');
        if ($title === null) throw new BlogTopicRejected(BlogTopicRejection::TitleSearch);
        $before = $input['before'] ?? null;
        if ($before !== null) {
            $before = PlatformSuperAdmin::id($before);
            if ($before === null) throw new BlogTopicRejected(BlogTopicRejection::DraftPage);
        }
        $after = $input['topic_after'] ?? null;
        if ($after === '') $after = null;
        if ($after !== null) self::decodeTopicCursor($after);
        return new self($topic, $unclassified === '1', $title, $before, $after);
    }

    public static function label(mixed $value): string
    {
        if (!is_string($value) || $value === '' || $value !== trim($value) || strlen($value) > 80
            || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new BlogTopicRejected(BlogTopicRejection::TopicLabel);
        }
        return $value;
    }

    /** Existing BlogService drafts permit internal tab and newline bytes. Read-only
     * navigation must accept those saved labels, while new assignments remain strict.
     */
    public static function savedLabel(mixed $value): string
    {
        if (!is_string($value) || $value === '' || $value !== trim($value) || strlen($value) > 80
            || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new BlogTopicRejected(BlogTopicRejection::TopicPage);
        }
        return $value;
    }

    public static function destination(mixed $action, mixed $value): string
    {
        if ($action === 'clear') {
            if ($value !== null && $value !== '') {
                throw new BlogTopicRejected(BlogTopicRejection::ClearDestination);
            }
            return '';
        }
        if ($action !== 'assign') throw new BlogTopicRejected(BlogTopicRejection::TopicAction);
        return self::label($value);
    }

    /** @param array<mixed> $input
     * @return list<int> */
    public static function selection(array $input): array
    {
        if ($input === [] || count($input) > self::BATCH_LIMIT) {
            throw new BlogTopicRejected(BlogTopicRejection::BatchSize);
        }
        $ids = [];
        foreach ($input as $value) {
            $id = PlatformSuperAdmin::id($value);
            if ($id === null || in_array($id, $ids, true)) {
                throw new BlogTopicRejected(BlogTopicRejection::DuplicateSelection);
            }
            $ids[] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public static function topicCursor(string $label): string
    {
        return strtoupper(bin2hex(self::label($label)));
    }

    public static function decodeTopicCursor(mixed $cursor): string
    {
        if (!is_string($cursor) || preg_match('/\A(?:[0-9A-F]{2}){1,80}\z/D', $cursor) !== 1) {
            throw new BlogTopicRejected(BlogTopicRejection::TopicPage);
        }
        $label = hex2bin($cursor);
        if ($label === false) throw new BlogTopicRejected(BlogTopicRejection::TopicPage);
        try { self::savedLabel($label); }
        catch (DomainException) { throw new BlogTopicRejected(BlogTopicRejection::TopicPage); }
        return $label;
    }

    /** @param array<string,int|string|null> $changes
     * @return array<string,int|string> */
    public function values(array $changes = []): array
    {
        $values = ['topic'=>$this->topic, 'unclassified'=>$this->unclassified ? '1' : null,
            'q'=>$this->title, 'before'=>$this->before, 'topic_after'=>$this->topicAfter];
        foreach ($changes as $key=>$value) {
            if (!array_key_exists($key, $values)) throw new DomainException('Invalid topic navigation field.');
            $values[$key] = $value;
        }
        return array_filter($values, static fn($value): bool=>$value !== null && $value !== '');
    }

    /** @param array<string,int|string|null> $changes */
    public function url(int $service, array $changes = []): string
    {
        $query = http_build_query($this->values($changes), '', '&', PHP_QUERY_RFC3986);
        return '/services/' . $service . '/articles/topics' . ($query === '' ? '' : '?' . $query);
    }
}
