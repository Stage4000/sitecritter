<?php
declare(strict_types=1);

namespace App\Services;

/** Read-only DMARC presentation for the already scoped saved DNS checklist. */
final class SavedDmarcPolicy
{
    /**
     * @param list<array{domain:string,entries:array<string,string>}> $guides
     * @param array<mixed> $records
     * @return list<array{domain:string,entries:array<string,string>}>
     */
    public static function attach(array $guides, array $records): array
    {
        $byZone = array_fill_keys(array_column($guides, 'domain'), []);
        foreach (array_keys($records) as $index) {
            if (!is_array($records[$index])) { continue; }
            $row = $records[$index];
            if (!is_string($row['zone_name'] ?? null) || !is_string($row['host'] ?? null)
                || !is_string($row['type'] ?? null) || strtoupper($row['type']) !== 'TXT'
                || !is_string($row['value'] ?? null)) {
                continue;
            }
            $zone = strtolower(rtrim(trim($row['zone_name']), '.'));
            if (!isset($byZone[$zone])) { continue; }
            $host = strtolower(trim($row['host']));
            if (!in_array($host, ['_dmarc', '_dmarc.' . $zone, '_dmarc.' . $zone . '.'], true)) {
                continue;
            }
            $value = trim($row['value']);
            if (str_starts_with($value,'"') && str_ends_with($value,'"')) { $value = trim(substr($value,1,-1)); }
            if (preg_match('/\Av[ \t]*=[ \t]*dmarc1(?:[ \t;]|$)/iD', $value) === 1) {
                // Only distinguish one from more than one; do not keep an unbounded history.
                if (count($byZone[$zone]) < 2) { $byZone[$zone][] = self::dmarcPolicyLabel($value); }
            }
        }
        foreach ($guides as $index=>$guide) {
            $labels = $byZone[$guide['domain']];
            if ($labels !== []) {
                $guides[$index]['entries']['DMARC'] = count($labels)>1 ? 'Review multiple saved DMARC entries' : $labels[0];
            }
        }
        return $guides;
    }

    /** Read only the saved preference; never infer what a receiving server applies. */
    private static function dmarcPolicyLabel(string $value): string
    {
        $review = 'Review the saved DMARC policy or testing setting';
        if (strlen($value) > 4096) {
            return $review;
        }
        $parts = explode(';', $value, 65);
        if (count($parts) > 64 || preg_match('/\A[vV][ \t]*=[ \t]*DMARC1[ \t]*\z/D', $parts[0]) !== 1) {
            return $review;
        }
        $policy = null;
        $test = null;
        foreach (array_slice($parts,1) as $index => $part) {
            $part = trim($part, " \t");
            if ($part === '' && $index === count($parts)-2) { continue; }
            if (preg_match('/\A([a-z]+)[ \t]*=[ \t]*([\x20-\x7e]+)\z/iD', $part, $tags) !== 1) {
                return $review;
            }
            $tag = strtolower($tags[1]);
            $setting = strtolower(trim($tags[2], " \t"));
            if ($tag === 'v') { return $review; }
            if ($tag === 'p') {
                if ($policy !== null || !in_array($setting, ['none','quarantine','reject'], true)) { return $review; }
                $policy = $setting;
            } elseif ($tag === 't') {
                if ($test !== null || !in_array($setting, ['y','n'], true)) { return $review; }
                $test = $setting;
            }
        }
        $label = match ($policy) {
            'reject' => 'Saved policy: reject requested',
            'quarantine' => 'Saved policy: quarantine requested',
            'none' => 'Saved policy: no action requested',
            default => 'No explicit policy saved (defaults to none)',
        };
        return $test === 'y' ? $label . '; testing mode requested' : $label;
    }
}
