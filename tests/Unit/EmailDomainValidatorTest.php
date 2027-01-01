<?php

namespace Tests\Unit;

use App\Services\Students\EmailDomainValidator;
use PHPUnit\Framework\TestCase;

class EmailDomainValidatorTest extends TestCase
{
    public function test_mail_dns_outcomes(): void
    {
        foreach ([[[['target' => 'mx.example.com']], false, true], [[['target' => '.']], true, false], [[], true, true], [[], false, false], [false, true, false]] as [$mx, $address, $expected]) {
            $validator = new class($mx, $address) extends EmailDomainValidator
            {
                public function __construct(private array|false $mx, private bool $address) {}

                protected function mailRecords(string $domain): array|false
                {
                    return $this->mx;
                }

                protected function hasAddress(string $domain): bool
                {
                    return $this->address;
                }
            };
            $this->assertSame($expected, $validator->accepts('example.com'));
        }
    }
}
