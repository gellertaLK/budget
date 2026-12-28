<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->date('booked_on');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->bigInteger('amount_huf_minor');
            $table->string('counterparty_name')->nullable();
            $table->string('counterparty_iban')->nullable();
            $table->text('description')->nullable();
            $table->string('merchant_category_code')->nullable();
            $table->string('entry_reference')->nullable();
            $table->string('dedup_key');
            $table->string('source');
            $table->timestampTz('imported_at');
            $table->timestampTz('visible_to_member_at');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'dedup_key']);
            $table->index('booked_on');
            $table->index('visible_to_member_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
