<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The default also fills the existing rows and covers inserts that skip model events (the ingestor). */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->uuid('public_id')->default(DB::raw('gen_random_uuid()'))->unique();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('public_id');
        });
    }
};
