<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('aspsp_name');
            $table->char('aspsp_country', 2);
            $table->string('session_id')->nullable();
            $table->timestampTz('valid_until')->nullable();
            $table->string('status')->default('active');
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('last_error', 64)->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampTz('reminded_10_at')->nullable();
            $table->timestampTz('reminded_3_at')->nullable();
            $table->timestampTz('expired_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'aspsp_name', 'aspsp_country']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_connections');
    }
};
