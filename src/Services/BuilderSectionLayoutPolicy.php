<?php

declare(strict_types=1);

namespace App\Services;

class BuilderSectionLayoutPolicy
{
    /**
     * @return list<string>
     */
    public function allowedSectionTypes(): array
    {
        return ['hero', 'content', 'features', 'gallery', 'form'];
    }

    /**
     * @param list<string> $types
     * @return list<string>
     */
    public function normalizeOrder(array $types): array
    {
        $allowed = $this->allowedSectionTypes();
        $normalized = [];

        foreach ($types as $type) {
            $type = strtolower(trim($type));

            if ($type === '' || !in_array($type, $allowed, true) || in_array($type, $normalized, true)) {
                continue;
            }

            $normalized[] = $type;
        }

        foreach ($allowed as $type) {
            if (!in_array($type, $normalized, true)) {
                $normalized[] = $type;
            }
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    public function orderFromInput(?string $input): array
    {
        $tokens = preg_split('/[\s,]+/', strtolower(trim((string) $input))) ?: [];

        return $this->normalizeOrder(array_values(array_filter(array_map(
            static fn (string $token): string => trim($token),
            $tokens
        ))));
    }

    /**
     * @param array<mixed> $sections
     * @return list<string>
     */
    public function orderFromSchema(array $sections): array
    {
        $types = [];

        foreach ($sections as $section) {
            if (!is_array($section)) {
                continue;
            }

            $type = strtolower(trim((string) ($section['type'] ?? '')));
            if ($type === '') {
                continue;
            }

            $types[] = $type;
        }

        return $this->normalizeOrder($types);
    }

    /**
     * @param array<mixed> $sections
     * @param list<string> $order
     * @return array<mixed>
     */
    public function applyOrder(array $sections, array $order): array
    {
        $byType = [];

        foreach ($sections as $section) {
            if (!is_array($section)) {
                continue;
            }

            $type = strtolower(trim((string) ($section['type'] ?? '')));
            if ($type === '' || array_key_exists($type, $byType)) {
                continue;
            }

            $byType[$type] = $section;
        }

        $normalizedOrder = $this->normalizeOrder($order);
        $ordered = [];

        foreach ($normalizedOrder as $type) {
            if (!array_key_exists($type, $byType)) {
                continue;
            }

            $ordered[] = $byType[$type];
        }

        foreach ($byType as $type => $section) {
            if (in_array($type, $normalizedOrder, true)) {
                continue;
            }

            $ordered[] = $section;
        }

        return $ordered;
    }
}
