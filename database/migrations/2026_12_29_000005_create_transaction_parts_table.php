<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_huf_minor');
            $table->foreignId('category_id')->nullable()->constrained();
            $table->foreignId('beneficiary_user_id')->nullable()->constrained('users');
            $table->string('categorized_by')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_parts');
    }
};
