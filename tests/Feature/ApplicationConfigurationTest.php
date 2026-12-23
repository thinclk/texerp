<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApplicationConfigurationTest extends TestCase
{
    public function test_application_defaults(): void
    {
        $this->assertSame('Tex', config('app.name'));
        $this->assertSame('Asia/Colombo', config('app.timezone'));
        $this->assertSame('en', config('app.locale'));
        $this->assertSame('Bluetex Private Limited', config('tex.company.name'));
        $this->assertSame('BPL', config('tex.company.abbreviation'));
        $this->assertSame('LKR', config('tex.currency.code'));
        $this->assertSame(4, config('tex.financial_year.start_month'));
        $this->assertSame(1, config('tex.financial_year.start_day'));
    }

    public function test_mysql_connection_uses_innodb_and_utf8mb4(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('utf8mb4', config('database.connections.mysql.charset'));
    }
}
