<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseTimezoneTest extends TestCase
{
    public function test_pgsql_sessions_are_pinned_to_utc(): void
    {
        // Timestamps are written without an offset into timestamptz columns, so the session zone must be UTC
        // whatever the server default is.
        $this->assertSame('UTC', config('database.connections.pgsql.timezone'));

        DB::purge('pgsql');
        $this->assertSame('UTC', DB::connection('pgsql')->selectOne('show timezone')->TimeZone);
    }
}
