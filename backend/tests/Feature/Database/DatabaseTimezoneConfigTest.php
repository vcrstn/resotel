<?php

namespace Tests\Feature\Database;

use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;

class DatabaseTimezoneConfigTest extends TestCase
{
    public function test_mysql_connection_defaults_to_plus_08_00_matching_asia_manila(): void
    {
        $mysqlTimezone = config('database.connections.mysql.timezone');

        $this->assertSame('+08:00', $mysqlTimezone);

        $manilaOffset = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('P');
        $this->assertSame($manilaOffset, $mysqlTimezone);
    }
}
