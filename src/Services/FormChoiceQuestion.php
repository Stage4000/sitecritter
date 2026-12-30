<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request;
use RuntimeException;

/** One optional Builder component. The published revision supplies both strings on the receipt. */
final class FormChoiceQuestion
{
    public const MAX_OPTIONS = 6;
    public const LABEL_LIMIT = 100;
    public const OPTION_LIMIT = 60;
    public const SKIP = 'Skip this question';
    public const INVALID_ANSWER = 'Choose one of the listed answers.';

    /** @param list<string> $options */
    private function __construct(
        public readonly string $label,
        public readonly array $options,
        public readonly bool $required,
    ) {
    }

    /** @param array<mixed> $data
     * @param list<int>|null $answerIssues Indexes of invalid answers, including both sides of a duplicate.
     * @param-out list<int> $answerIssues
     * @return self|string A valid question or a plain, author-facing correction. */
    public static function validate(array $data, ?array &$answerIssues = null): self|string
    {
        $answerIssues = [];
        $label = self::line($data['label'] ?? null, self::LABEL_LIMIT);
        if ($label === null) {
            return 'Enter a question on one line using up to ' . self::LABEL_LIMIT . ' characters.';
        }
        $values = $data['options'] ?? null;
        if (!is_array($values) || !array_is_list($values) || count($values) < 2 || count($values) > self::MAX_OPTIONS) {
            return 'Give the question between 2 and ' . self::MAX_OPTIONS . ' answers.';
        }
        if (!is_bool($data['required'] ?? null)) {
            return 'Choose whether visitors have to answer the question.';
        }
        $options = [];
        $seen = [mb_strtolower(self::SKIP, 'UTF-8') => -1];
        foreach (array_keys($values) as $index) {
            $option = self::line($values[$index], self::OPTION_LIMIT);
            if ($option === null) {
                $answerIssues = [$index];
                return 'Enter answer ' . ($index + 1) . ' on one line using up to ' . self::OPTION_LIMIT . ' characters.';
            }
            $key = mb_strtolower($option, 'UTF-8');
            if (isset($seen[$key])) {
                $answerIssues = $seen[$key] === -1 ? [$index] : [$index, $seen[$key]];
                return 'Give answer ' . ($index + 1) . ' a different name. Each answer must be distinct from the others and “' . self::SKIP . '”.';
            }
            $seen[$key] = $index;
            $options[] = $option;
        }
        return new self($label, $options, $data['required']);
    }

    private static function line(mixed $value, int $max): ?string
    {
        if (is_string($value) && mb_check_encoding($value, 'UTF-8') && !preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $value)) {
            $value = trim(preg_replace('/\p{Zs}+/u', ' ', $value) ?? '');
            if (preg_match('/[^\s\p{Cf}]/u', $value) && mb_strlen($value, 'UTF-8') <= $max) {
                return $value;
            }
        }
        return null;
    }

    /** @return array{label:string,options:list<string>,required:bool} */
    public function schema(): array
    {
        return ['label' => $this->label, 'options' => $this->options, 'required' => $this->required];
    }

    /** @param array<mixed> $section */
    public static function fromSection(array $section): ?self
    {
        if (!array_key_exists('choice', $section)) {
            return null;
        }
        $choice = self::validate(is_array($section['choice']) ? $section['choice'] : []);
        if (is_string($choice)) {
            throw new RuntimeException('This form is not available.');
        }
        return $choice;
    }

    // A stale tab must never silently select an option at the same position in a newer question.
    public function version(): string
    {
        return hash('sha256', json_encode($this->schema(), JSON_THROW_ON_ERROR));
    }

    /** @param array<mixed> $section
     * @return array{choice_question:?string,choice_answer:?string} */
    public static function response(array $section, Request $request): array
    {
        $question = self::fromSection($section);
        $version = $request->bodyInput('choice_version');
        /** @var mixed $answer */
        $answer = $request->bodyInput('choice_answer');
        $blank = ['choice_question' => null, 'choice_answer' => null];
        if (($answer === null && $request->input('choice_answer') !== null)
            || ($version === null && $request->input('choice_version') !== null)) {
            throw new RuntimeException(FormService::UNEXPECTED_FIELD_ERROR);
        }
        if ($question === null) {
            if ($version !== null || $answer !== null) {
                throw new RuntimeException(FormService::TARGET_CHANGED_ERROR);
            }
            return $blank;
        }
        if (!is_string($version) || !hash_equals($question->version(), $version)) {
            throw new RuntimeException(FormService::TARGET_CHANGED_ERROR);
        }
        if (!$question->required && ($answer === null || $answer === '')) {
            return $blank;
        }
        foreach ($question->options as $index => $option) {
            if ($answer === (string) $index) {
                return ['choice_question' => $question->label, 'choice_answer' => $option];
            }
        }
        throw new RuntimeException(self::INVALID_ANSWER);
    }
}
