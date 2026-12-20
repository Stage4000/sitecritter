<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Labels only the selected service's saved rows. No resolver, provider or mail connection is used.
 *
 * @psalm-api Called from the customer service-detail template.
 */
final class SavedMailDnsGuide
{
    /**
     * @param array<mixed> $domains
     * @param array<mixed> $records
     * @return list<array{domain:string, entries:array<string,string>}>
     */
    public static function summarize(array $domains, array $records): array
    {
        $owned = [];
        foreach (array_keys($domains) as $index) {
            if (!is_array($domains[$index])) { continue; }
            $domain = self::domain($domains[$index]['domain_name'] ?? null);
            if ($domain !== null) { $owned[$domain] = ['mx'=>0,'nullMx'=>0,'invalidMx'=>false,'spf'=>0,'selectors'=>[],'dmarc'=>0]; }
        }
        foreach (array_keys($records) as $index) {
            if (!is_array($records[$index])) { continue; }
            $row = $records[$index];
            $zone = self::domain($row['zone_name'] ?? null);
            if ($zone === null || !isset($owned[$zone]) || !is_string($row['type']??null) || !is_string($row['value']??null)) { continue; }
            $name = self::relative($row['host']??null,$zone);
            if ($name === null) { continue; }
            $value = trim($row['value']);
            $type = strtoupper($row['type']);
            $selector = preg_match('/\A[a-z0-9_-]+(?:\.[a-z0-9_-]+)*\._domainkey\z/D',$name) === 1;
            if ($name === '@' && $type === 'MX') {
                if ($value === '') {
                    // An incomplete saved row is not an exchanger or a no-mail record.
                    $owned[$zone]['invalidMx'] = true;
                    continue;
                }
                $priority = self::mxPreference($row['priority'] ?? null);
                if ($value === '.') {
                    ++$owned[$zone]['nullMx'];
                    if ($priority !== 0) { $owned[$zone]['invalidMx'] = true; }
                } else {
                    ++$owned[$zone]['mx'];
                    if ($priority === null || !self::targetHostname($value)) { $owned[$zone]['invalidMx'] = true; }
                }
                continue;
            }

            if ($value === '' && !($selector && ($type === 'CNAME' || $type === 'TXT'))) { continue; }
            if ($selector && ($type === 'CNAME' || $type === 'TXT')) {
                $counts = $owned[$zone]['selectors'][$name] ?? ['txt'=>0,'cname'=>0,'txtReview'=>false,'targetReview'=>false];
                if ($type === 'CNAME') {
                    ++$counts['cname'];
                    $counts['targetReview'] = $counts['targetReview'] || !self::targetHostname($value);
                } else {
                    ++$counts['txt'];
                    $key = self::dkimKey($value);
                    $counts['txtReview'] = $counts['txtReview'] || $key === '' || $key === 'replace-with-public-key';
                }
                $owned[$zone]['selectors'][$name] = $counts;
                continue;
            }
            if ($type !== 'TXT') { continue; }
            $value = self::unquote($value);
            if ($name === '@' && preg_match('/\Av=spf1(?:[ \t]|$)/iD',$value) === 1) { ++$owned[$zone]['spf']; }
            if ($name === '_dmarc' && preg_match('/\Av=dmarc1(?:[\s;]|$)/iD',$value) === 1) { ++$owned[$zone]['dmarc']; }
        }

        $result = [];
        foreach ($owned as $zone=>$counts) {
            $result[] = ['domain'=>$zone,'entries'=>[
                'MX' => match (true) {
                    $counts['nullMx'] > 0 && $counts['mx'] > 0 => 'Review conflicting saved MX entries: no-mail and mail servers are both listed',
                    $counts['nullMx'] > 1 => 'Review more than one saved no-mail MX entry',
                    $counts['invalidMx'] => 'Review the saved MX destination or priority',
                    $counts['nullMx'] === 1 => 'Review the saved no-mail MX entry',
                    $counts['mx'] > 0 => 'Saved',
                    default => 'Not listed here',
                },
                'SPF' => $counts['spf']>1 ? 'Review multiple saved SPF entries' : ($counts['spf']===1 ? 'Saved' : 'Not listed here'),
                'DKIM' => self::dkimState($counts['selectors']),
                'DMARC' => $counts['dmarc']>1 ? 'Review multiple saved DMARC entries' : ($counts['dmarc']===1 ? 'Saved' : 'Not listed here'),
            ]];
        }
        return SavedDmarcPolicy::attach($result, $records);
    }

    /** @param array<string,array{txt:int,cname:int,txtReview:bool,targetReview:bool}> $selectors */
    private static function dkimState(array $selectors): string
    {
        $conflicting = $duplicate = $keyReview = $targetReview = $hasKey = $hasDelegation = false;
        foreach ($selectors as $counts) {
            $conflicting = $conflicting || ($counts['txt'] > 0 && $counts['cname'] > 0);
            $duplicate = $duplicate || $counts['txt'] > 1 || $counts['cname'] > 1;
            $keyReview = $keyReview || $counts['txtReview'];
            $targetReview = $targetReview || $counts['targetReview'];
            $hasKey = $hasKey || $counts['txt'] > 0;
            $hasDelegation = $hasDelegation || $counts['cname'] > 0;
        }
        return match (true) {
            $conflicting => 'Review conflicting saved DKIM entries: a selector has both a key and a delegation',
            $duplicate => 'Review multiple saved DKIM records for one selector',
            $keyReview => 'Review an empty or sample key',
            $targetReview => 'Review the saved DKIM delegation destination',
            $hasKey => 'Saved',
            $hasDelegation => 'Saved delegation, not checked',
            default => 'Not listed here',
        };
    }

    private static function unquote(string $value): string
    {
        return str_starts_with($value,'"') && str_ends_with($value,'"') ? trim(substr($value,1,-1)) : $value;
    }

    private static function dkimKey(string $value): string
    {
        return preg_match('/(?:\A|;)[ \t]*p[ \t]*=[ \t]*([^;]*)/i',self::unquote($value),$parts) === 1
            ? strtolower(trim($parts[1])) : '';
    }

    private static function mxPreference(mixed $input): ?int
    {
        if ((!is_int($input) && !is_string($input)) || preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/D', (string) $input) !== 1) {
            return null;
        }
        $value = (int) $input;
        return $value <= 65535 ? $value : null;
    }

    private static function targetHostname(string $input): bool
    {
        $hostname = str_ends_with($input, '.') ? substr($input, 0, -1) : $input;
        return strlen($hostname) <= 253 && $hostname !== '' && !str_ends_with($hostname, '.')
            && filter_var($hostname, FILTER_VALIDATE_IP) === false
            && filter_var($hostname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private static function domain(mixed $input): ?string
    {
        if (!is_string($input) || strlen($input)>254) { return null; }
        $name = strtolower(rtrim(trim($input),'.'));
        return str_contains($name,'.') && filter_var($name,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false ? $name : null;
    }

    private static function relative(mixed $input,string $zone): ?string
    {
        if (!is_string($input) || $input==='' || strlen($input)>254) { return null; }
        $raw = strtolower(trim($input));
        $name = rtrim($raw,'.');
        if ($name==='@' || $name===$zone) { return '@'; }
        if (str_ends_with($name,'.'.$zone)) { return substr($name,0,-(strlen($zone)+1)); }
        if (str_ends_with($raw,'.')) { return null; }
        return $name;
    }
}
