<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('bank_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('identification_hash')->nullable()->unique();
            $table->string('provider_uid')->nullable();
            $table->string('iban')->nullable();
            $table->string('name');
            $table->char('currency', 3);
            $table->boolean('is_tracked')->default(true);
            $table->boolean('is_hidden')->default(false);
            $table->date('last_synced_on')->nullable();
            $table->date('history_cutoff_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
