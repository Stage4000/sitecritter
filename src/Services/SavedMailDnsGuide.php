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
            if ($domain !== null) { $owned[$domain] = ['mx'=>0,'nullMx'=>0,'invalidMx'=>false,'spf'=>0,'dkim'=>0,'dkimDelegated'=>false,'dkimReview'=>false,'dmarc'=>0]; }
        }
        foreach (array_keys($records) as $index) {
            if (!is_array($records[$index])) { continue; }
            $row = $records[$index];
            $zone = self::domain($row['zone_name'] ?? null);
            if ($zone === null || !isset($owned[$zone]) || !is_string($row['type']??null) || !is_string($row['value']??null)) { continue; }
            $name = self::relative($row['host']??null,$zone);
            if ($name === null) { continue; }
            $value = trim($row['value']);
            if ($value === '') { continue; }
            $type = strtoupper($row['type']);
            if ($name === '@' && $type === 'MX') {
                $priority = self::mxPreference($row['priority'] ?? null);
                if ($value === '.') {
                    ++$owned[$zone]['nullMx'];
                    if ($priority !== 0) { $owned[$zone]['invalidMx'] = true; }
                } else {
                    ++$owned[$zone]['mx'];
                    if ($priority === null || !self::mxHostname($value)) { $owned[$zone]['invalidMx'] = true; }
                }
                continue;
            }

            $selector = preg_match('/\A[a-z0-9_-]+(?:\.[a-z0-9_-]+)*\._domainkey\z/D',$name) === 1;
            if ($selector && $type === 'CNAME') { $owned[$zone]['dkimDelegated'] = true; continue; }
            if ($type !== 'TXT') { continue; }
            if (str_starts_with($value,'"') && str_ends_with($value,'"')) { $value = trim(substr($value,1,-1)); }
            if ($name === '@' && preg_match('/\Av=spf1(?:[ \t]|$)/iD',$value) === 1) { ++$owned[$zone]['spf']; }
            if ($name === '_dmarc' && preg_match('/\Av=dmarc1(?:[\s;]|$)/iD',$value) === 1) { ++$owned[$zone]['dmarc']; }
            if ($selector) {
                $hasKey = preg_match('/(?:\A|;)[ \t]*p[ \t]*=[ \t]*([^;]*)/i',$value,$parts) === 1;
                $key = $hasKey ? strtolower(trim($parts[1])) : '';
                if ($key === '' || $key === 'replace-with-public-key') { $owned[$zone]['dkimReview'] = true; }
                else { ++$owned[$zone]['dkim']; }
            }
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
                'DKIM' => $counts['dkimReview'] ? 'Review an empty or sample key' : ($counts['dkim']>0 ? 'Saved' : ($counts['dkimDelegated'] ? 'Saved delegation, not checked' : 'Not listed here')),
                'DMARC' => $counts['dmarc']>1 ? 'Review multiple saved DMARC entries' : ($counts['dmarc']===1 ? 'Saved' : 'Not listed here'),
            ]];
        }
        return SavedDmarcPolicy::attach($result, $records);
    }

    private static function mxPreference(mixed $input): ?int
    {
        if ((!is_int($input) && !is_string($input)) || preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/D', (string) $input) !== 1) {
            return null;
        }
        $value = (int) $input;
        return $value <= 65535 ? $value : null;
    }

    private static function mxHostname(string $input): bool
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
