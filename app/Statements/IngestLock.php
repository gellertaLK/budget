<?php

namespace App\Statements;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * The one lock under which transactions are inserted: the bank sync holds it for its whole run, a statement import
 * for its whole run, so neither sees the other's rows half-way (the sync's new-items push counts only bank items).
 */
final class IngestLock
{
    public const string NAME = 'budget:ingest';

    /** How long the lock lives, and how long the sync waits for it. */
    public const int SECONDS = 300;

    /** The lock, already held, or null when someone else holds it. The caller releases it. */
    public static function forImport(): ?Lock
    {
        $lock = Cache::lock(self::NAME, self::SECONDS);

        return $lock->get() ? $lock : null;
    }

    /** The lock, not yet taken: the sync runs inside `block(IngestLock::SECONDS, ...)`, waiting up to 300 s. */
    public static function forSync(): Lock
    {
        return Cache::lock(self::NAME, self::SECONDS);
    }
}
