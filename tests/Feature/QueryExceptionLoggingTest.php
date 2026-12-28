<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use PDOException;
use Tests\TestCase;

class QueryExceptionLoggingTest extends TestCase
{
    public function test_reported_query_exception_logs_no_sql_or_bindings(): void
    {
        $logged = [];
        Log::listen(function ($event) use (&$logged): void {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        $pdo = new PDOException('SQLSTATE[23505]: Unique violation: duplicate key value (HU00SECRETIBAN)');
        $pdo->errorInfo = ['23505', 7, 'duplicate key'];
        $e = new QueryException('pgsql', 'insert into accounts (iban) values (?)', ['HU00SECRETIBAN'], $pdo);

        report($e);

        $this->assertCount(1, $logged);
        $this->assertStringContainsString('23505', $logged[0]);
        $this->assertStringNotContainsString('HU00SECRETIBAN', $logged[0]);
        $this->assertStringNotContainsString('insert into', $logged[0]);
    }
}
