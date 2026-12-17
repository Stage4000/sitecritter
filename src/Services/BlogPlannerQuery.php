<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/** Validated, site-independent navigation state; it grants no article authority. */
final readonly class BlogPlannerQuery
{
    private function __construct(
        public string $month,
        public string $timezone,
        public string $view,
        public string $title,
        public ?string $topic,
        public bool $includeCancelled,
        public string $timing,
        public ?string $after,
        public ?int $draftBefore,
        public string $day,
        public string $today,
    ) {}

    /** @param array<mixed> $input */
    public static function fromInput(array $input, DateTimeImmutable $now): self
    {
        $timezone = $input['timezone'] ?? 'UTC';
        if (!is_string($timezone) || ($timezone !== 'UTC' && !str_contains($timezone, '/'))
            || !in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new DomainException('Choose UTC or a named timezone for the planner.');
        }
        $today = $now->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
        $month = $input['month'] ?? substr($today, 0, 7);
        if (!is_string($month) || !preg_match('/\A[2-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/D', $month)
            || $month > '9998-12') {
            throw new DomainException('Choose a real month between January 2000 and December 9998.');
        }
        $view = $input['view'] ?? 'agenda';
        if (!in_array($view, ['agenda', 'calendar'], true)) throw new DomainException('Choose the agenda or calendar view.');
        $title = BlogService::titleSearch($input['q'] ?? '');
        if ($title === null) throw new DomainException('Use a single-line title search of up to 80 characters.');
        $topic = $input['topic'] ?? null;
        if ($topic === '') $topic = null;
        if ($topic !== null && (!is_string($topic) || $topic !== trim($topic) || strlen($topic) > 80
            || preg_match('//u', $topic) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $topic))) {
            throw new DomainException('Use the exact saved topic, up to 80 bytes.');
        }
        $cancelled = $input['cancelled'] ?? null;
        if (!in_array($cancelled, [null, '0', '1'], true)) throw new DomainException('Choose whether to show cancelled plans.');
        $timing = $input['timing'] ?? '';
        if (!in_array($timing, ['', 'past', 'upcoming'], true)) throw new DomainException('Choose all, past or upcoming plan times.');
        $day = $input['day'] ?? $month . '-01';
        if (!is_string($day) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $day)
            || substr($day, 0, 7) !== $month || !self::realDate($day)) {
            throw new DomainException('Choose a day inside the displayed month.');
        }
        $after = $input['after'] ?? null;
        if ($after === '') $after = null;
        if ($after !== null && !is_string($after)) throw new DomainException('Reopen the first page of saved plans.');
        $draftBefore = $input['draft_before'] ?? null;
        if ($draftBefore !== null) {
            $draftBefore = PlatformSuperAdmin::id($draftBefore);
            if ($draftBefore === null) throw new DomainException('Reopen the first page of saved drafts.');
        }
        $query = new self($month, $timezone, $view, $title, $topic, $cancelled === '1', $timing, $after, $draftBefore, $day, $today);
        if ($after !== null) {
            [$utc] = self::decodeCursor($after);
            $range = $query->utcRange();
            if ($utc < $range['start'] || $utc >= $range['end']) throw new DomainException('This plan page belongs to another month or timezone. Reopen the first page.');
        }
        return $query;
    }

    /** @return array{start:string,end:string} */
    public function utcRange(): array
    {
        $start = new DateTimeImmutable($this->month . '-01T00:00:00', new DateTimeZone($this->timezone));
        $utc = new DateTimeZone('UTC');
        $nextMonth = (new DateTimeImmutable($this->month . '-01', $utc))->modify('+1 month')->format('Y-m');
        $end = new DateTimeImmutable($nextMonth . '-01T00:00:00', new DateTimeZone($this->timezone));
        return ['start'=>$start->setTimezone($utc)->format('Y-m-d H:i:s'), 'end'=>$end->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    /** @return list<array{date:string,day:int,weekday:int}> */
    public function days(): array
    {
        $first = new DateTimeImmutable($this->month . '-01', new DateTimeZone('UTC'));
        $days = [];
        for ($n = 1; $n <= (int)$first->format('t'); $n++) {
            $day = $first->setDate((int)$first->format('Y'), (int)$first->format('m'), $n);
            $days[] = ['date'=>$day->format('Y-m-d'), 'day'=>$n, 'weekday'=>(int)$day->format('N')];
        }
        return $days;
    }

    public function adjacentMonth(int $direction): ?string
    {
        if (!in_array($direction, [-1, 1], true)) throw new DomainException('Invalid planner direction.');
        $month = (new DateTimeImmutable($this->month . '-01', new DateTimeZone('UTC')))
            ->modify($direction === -1 ? '-1 month' : '+1 month')->format('Y-m');
        return $month < '2000-01' || $month > '9998-12' ? null : $month;
    }

    /** @param array<string,int|string|null> $changes */
    public function url(int $service, array $changes = []): string
    {
        $values = ['month'=>$this->month, 'timezone'=>$this->timezone, 'view'=>$this->view,
            'q'=>$this->title, 'topic'=>$this->topic, 'cancelled'=>$this->includeCancelled ? '1' : null,
            'timing'=>$this->timing, 'after'=>$this->after, 'draft_before'=>$this->draftBefore, 'day'=>$this->day];
        foreach ($changes as $key=>$value) {
            if (!array_key_exists($key, $values)) throw new DomainException('Invalid planner navigation field.');
            $values[$key] = $value;
        }
        return '/services/' . $service . '/articles/planner?' . http_build_query(
            array_filter($values, static fn($value): bool=>$value !== null && $value !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    public function todayUrl(int $service): ?string
    {
        if ($this->today < '2000-01-01' || $this->today > '9998-12-31' || !self::realDate($this->today)) {
            return null;
        }
        return $this->url($service, ['month'=>substr($this->today, 0, 7), 'day'=>$this->today,
            'after'=>null, 'draft_before'=>null]) . '#planner-day-' . $this->today;
    }

    /** @return array<string,string> */
    public function handoff(bool $includePaging = false): array
    {
        $values = ['planner_month'=>$this->month, 'planner_timezone'=>$this->timezone, 'planner_view'=>$this->view,
            'planner_q'=>$this->title, 'planner_day'=>$this->day, 'planner_cancelled'=>$this->includeCancelled ? '1' : '0'];
        if ($this->topic !== null) $values['planner_topic'] = $this->topic;
        if ($this->timing !== '') $values['planner_timing'] = $this->timing;
        if ($includePaging && $this->after !== null) $values['planner_after'] = $this->after;
        if ($includePaging && $this->draftBefore !== null) $values['planner_draft_before'] = (string) $this->draftBefore;
        return $values;
    }

    /** @param array<mixed> $input */
    public static function returnContext(array $input, DateTimeImmutable $now, bool $includePaging = false): ?self
    {
        if (!isset($input['planner_month'])) return null;
        try {
            return self::fromInput(['month'=>$input['planner_month'], 'timezone'=>$input['planner_timezone'] ?? '',
                'view'=>$input['planner_view'] ?? 'agenda', 'q'=>$input['planner_q'] ?? '', 'topic'=>$input['planner_topic'] ?? null,
                'day'=>$input['planner_day'] ?? null, 'cancelled'=>$input['planner_cancelled'] ?? null,
                'timing'=>$input['planner_timing'] ?? ''] + ($includePaging ? [
                    'after'=>$input['planner_after'] ?? null, 'draft_before'=>$input['planner_draft_before'] ?? null,
                ] : []), $now);
        } catch (DomainException) {
            return null;
        }
    }

    /** @param array<mixed> $input */
    public static function returnPath(int $service, array $input, DateTimeImmutable $now): ?string
    {
        return self::returnContext($input, $now)?->url($service);
    }

    public static function cursor(string $utc, int $article): string
    {
        return rtrim(strtr(base64_encode($utc . '|' . $article), '+/', '-_'), '=');
    }

    /** @return array{string,int} */
    public static function decodeCursor(string $cursor): array
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{28,64}\z/D', $cursor)) throw new DomainException('Reopen the first page of saved plans.');
        $value = base64_decode(strtr($cursor, '-_', '+/'), true);
        if (!is_string($value) || !preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2})\|([1-9][0-9]*)\z/D', $value, $parts)) {
            throw new DomainException('Reopen the first page of saved plans.');
        }
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parts[1], new DateTimeZone('UTC'));
        $id = PlatformSuperAdmin::id($parts[2]);
        if ($instant === false || $instant->format('Y-m-d H:i:s') !== $parts[1] || $id === null
            || self::cursor($parts[1], $id) !== $cursor) throw new DomainException('Reopen the first page of saved plans.');
        return [$parts[1], $id];
    }

    private static function realDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
