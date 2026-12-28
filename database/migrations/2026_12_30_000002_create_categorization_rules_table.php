<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorization_rules', function (Blueprint $table) {
            $table->id();
            $table->integer('sort');
            $table->string('field');
            $table->string('operator');
            $table->string('pattern', 100);
            $table->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('direction')->nullable();
            $table->bigInteger('amount_min_huf_minor')->nullable();
            $table->bigInteger('amount_max_huf_minor')->nullable();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('beneficiary')->nullable();
            $table->foreignId('beneficiary_user_id')->nullable()->constrained('users');
            $table->boolean('hides')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorization_rules');
    }
};
