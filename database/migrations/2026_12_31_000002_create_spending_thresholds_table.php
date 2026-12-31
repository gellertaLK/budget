<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spending_thresholds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('scope');
            $table->bigInteger('amount_huf_minor');
            $table->timestamps();

            $table->unique(['user_id', 'category_id', 'scope']);
        });

        Schema::create('threshold_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spending_threshold_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('kind');
            $table->timestamp('created_at')->nullable();

            $table->unique(['spending_threshold_id', 'month', 'kind']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('threshold_warning_percent')->nullable()->default(80);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('threshold_warning_percent');
        });

        Schema::dropIfExists('threshold_notifications');
        Schema::dropIfExists('spending_thresholds');
    }
};
