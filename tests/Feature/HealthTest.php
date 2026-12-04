<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_the_health_page_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_tests_run_on_the_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('upandabove_test', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('select 1 as ok')->ok);
    }
}
