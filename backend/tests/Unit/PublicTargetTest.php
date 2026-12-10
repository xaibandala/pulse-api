<?php
namespace Tests\Unit;
use App\Services\PublicTarget;
use PHPUnit\Framework\TestCase;
class PublicTargetTest extends TestCase {
    public function test_only_global_unicast_addresses_are_public(): void {
        $policy=new PublicTarget;
        foreach (['8.8.8.8','1.1.1.1','2606:4700:4700::1111'] as $ip) $this->assertTrue($policy->isPublic($ip),$ip);
        foreach (['127.0.0.1','10.1.2.3','172.16.0.1','192.168.1.1','169.254.169.254','100.64.0.1','192.0.2.1','198.51.100.1','203.0.113.1','224.0.0.1','240.0.0.1','::1','fe80::1','fc00::1','::ffff:127.0.0.1','2001:db8::1','2002:7f00:1::'] as $ip) $this->assertFalse($policy->isPublic($ip),$ip);
    }
}
