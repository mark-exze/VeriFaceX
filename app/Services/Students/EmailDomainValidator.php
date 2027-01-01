<?php

namespace App\Services\Students;

class EmailDomainValidator
{
    public function accepts(string $domain): bool
    {
        $records = $this->mailRecords(strtolower($domain));
        if ($records === false) {
            return false;
        }
        if ($records !== []) {
            foreach ($records as $record) {
                if (isset($record['target']) && rtrim($record['target'], '.') !== '') {
                    return true;
                }
            }

            return false; // Null MX: domain explicitly rejects email.
        }

        return $this->hasAddress($domain);
    }

    protected function mailRecords(string $domain): array|false
    {
        return @dns_get_record($domain, DNS_MX);
    }

    protected function hasAddress(string $domain): bool
    {
        return @checkdnsrr($domain, 'A') || @checkdnsrr($domain, 'AAAA');
    }
}
