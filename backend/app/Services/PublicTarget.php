<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

class PublicTarget
{
    public function resolve(string $url): array
    {
        $p = parse_url($url);
        if (! $p || ! in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || preg_match('/[\x00-\x20\\\\]/', $url)) {
            $this->deny();
        }
        $host = strtolower(trim($p['host'], '[]'));
        $port = $p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443], true) || ! preg_match('/^[a-z0-9.:-]+$/', $host)) {
            $this->deny();
        }
        $allow = config('monitoring.allowed_hosts', ['*']);
        if (! in_array('*', $allow, true) && ! in_array($host, $allow, true)) {
            $this->deny();
        }
        $platformHosts = app(PlatformSettings::class)->get()['allowed_hosts'];
        if (! in_array('*', $platformHosts, true) && ! in_array($host, $platformHosts, true)) {
            $this->deny();
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $ips = array_values(array_unique(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records ?: []))));
        }
        if (! $ips) {
            $this->deny();
        }
        foreach ($ips as $ip) {
            if (! $this->isPublic($ip)) {
                $this->deny();
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    public function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (str_contains($ip, ':')) {
            return IpUtils::checkIp($ip, '2000::/3') && ! IpUtils::checkIp($ip, ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20']);
        }

        return ! IpUtils::checkIp($ip, ['0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4']);
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['url' => 'Only permitted public HTTP(S) targets on ports 80/443 are allowed.']);
    }
}
