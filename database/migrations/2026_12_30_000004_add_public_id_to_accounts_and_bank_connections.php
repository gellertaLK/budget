<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The default also fills the existing rows and covers inserts that skip model events. */
    public function up(): void
    {
        foreach (['accounts', 'bank_connections'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('public_id')->default(DB::raw('gen_random_uuid()'))->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['accounts', 'bank_connections'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('public_id');
            });
        }
    }
};
