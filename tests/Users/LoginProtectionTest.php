<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/vtlib/Vtiger/LoginProtection.php';

class LoginProtectionDatabaseStub
{
    private $whitelist;
    private $hasRow;

    public function __construct($whitelist, $hasRow = true)
    {
        $this->whitelist = $whitelist;
        $this->hasRow = $hasRow;
    }

    public function pquery($query, $params)
    {
        return $this->hasRow ? new stdClass() : false;
    }

    public function num_rows($result)
    {
        return $this->hasRow ? 1 : 0;
    }

    public function query_result($result, $row, $column)
    {
        return $this->whitelist;
    }
}

final class LoginProtectionTest extends TestCase
{
    public function testWhitelistNormalizationSupportsIpAddressesAndNetworks(): void
    {
        $input = " 192.0.2.10 \r\n192.0.2.129/24\n2001:0db8::1\n2001:db8:1::abcd/48\n192.0.2.10\n";

        $this->assertSame(
            "192.0.2.10\n192.0.2.0/24\n2001:db8::1\n2001:db8:1::/48",
            Vtiger_LoginProtection::normalizeWhitelist($input)
        );
    }

    public function testInvalidEntryReportsItsOriginalLine(): void
    {
        try {
            Vtiger_LoginProtection::normalizeWhitelist("192.0.2.1\nnot-an-ip\n2001:db8::1");
            $this->fail('Expected invalid whitelist entry to be rejected');
        } catch (Vtiger_LoginProtection_InvalidEntryException $exception) {
            $this->assertSame(2, $exception->getEntryLine());
            $this->assertSame('not-an-ip', $exception->getEntryValue());
        }
    }

    /**
     * @dataProvider invalidEntryProvider
     */
    public function testInvalidAddressOrPrefixIsRejected($entry): void
    {
        $this->expectException(Vtiger_LoginProtection_InvalidEntryException::class);
        Vtiger_LoginProtection::normalizeWhitelist($entry);
    }

    public function invalidEntryProvider(): array
    {
        return array(
            'IPv4 prefix too large' => array('192.0.2.1/33'),
            'IPv6 prefix too large' => array('2001:db8::1/129'),
            'negative prefix' => array('192.0.2.1/-1'),
            'range syntax' => array('192.0.2.1-192.0.2.10'),
            'hostname' => array('office.example.test'),
        );
    }

    /**
     * @dataProvider matchingEntryProvider
     */
    public function testAddressMatching($address, $whitelist, $expected): void
    {
        $this->assertSame(
            $expected,
            Vtiger_LoginProtection::isAddressWhitelisted($address, $whitelist)
        );
    }

    public function matchingEntryProvider(): array
    {
        return array(
            'exact IPv4' => array('192.0.2.10', '192.0.2.10', true),
            'different IPv4' => array('192.0.2.11', '192.0.2.10', false),
            'IPv4 CIDR member' => array('198.51.100.255', '198.51.100.0/24', true),
            'IPv4 CIDR outside' => array('198.51.101.0', '198.51.100.0/24', false),
            'IPv4 all-network' => array('203.0.113.42', '0.0.0.0/0', true),
            'exact IPv6' => array('2001:db8::1', '2001:0db8::1', true),
            'IPv6 CIDR member' => array('2001:db8:ffff::1', '2001:db8::/32', true),
            'IPv6 CIDR outside' => array('2001:db9::1', '2001:db8::/32', false),
            'IPv6 host prefix member' => array('2001:db8::1', '2001:db8::1/128', true),
            'IPv6 host prefix outside' => array('2001:db8::2', '2001:db8::1/128', false),
            'IPv6 all-network' => array('2001:db9::1', '::/0', true),
            'address family mismatch' => array('192.0.2.1', '::/0', false),
            'invalid stored entry ignored' => array('192.0.2.1', "invalid\n192.0.2.1", true),
        );
    }

    public function testOnlyRemoteAddressDeterminesClientIp(): void
    {
        $server = array(
            'REMOTE_ADDR' => '192.0.2.20',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.10',
        );

        $this->assertSame('192.0.2.20', Vtiger_LoginProtection::getClientIp($server));
        $this->assertFalse(
            Vtiger_LoginProtection::isAddressWhitelisted(
                Vtiger_LoginProtection::getClientIp($server),
                '198.51.100.10'
            )
        );
    }

    public function testInvalidOrMissingRemoteAddressIsNotTrusted(): void
    {
        $this->assertNull(Vtiger_LoginProtection::getClientIp(array()));
        $this->assertNull(Vtiger_LoginProtection::getClientIp(array('REMOTE_ADDR' => 'invalid')));
    }

    public function testRequestWhitelistUsesStoredConfiguration(): void
    {
        $database = new LoginProtectionDatabaseStub("192.0.2.0/24\n2001:db8::/32");

        $this->assertTrue(Vtiger_LoginProtection::isRequestWhitelisted(
            $database,
            array('REMOTE_ADDR' => '192.0.2.55')
        ));
        $this->assertFalse(Vtiger_LoginProtection::isRequestWhitelisted(
            $database,
            array('REMOTE_ADDR' => '198.51.100.55')
        ));
    }

    public function testMissingConfigurationFailsClosed(): void
    {
        $database = new LoginProtectionDatabaseStub('', false);

        $this->assertFalse(Vtiger_LoginProtection::isRequestWhitelisted(
            $database,
            array(
                'REMOTE_ADDR' => '192.0.2.55',
                'HTTP_X_FORWARDED_FOR' => '192.0.2.1',
            )
        ));
    }
}
