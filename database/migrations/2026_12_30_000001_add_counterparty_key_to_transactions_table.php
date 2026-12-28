<?php

use App\Categorization\CounterpartyKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('counterparty_key', CounterpartyKey::MAX_LENGTH)->nullable();
            $table->index('counterparty_key');
        });

        DB::table('transactions')
            ->select(['id', 'counterparty_name', 'description'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $key = CounterpartyKey::from($row->counterparty_name, $row->description);

                    if ($key !== null) {
                        DB::table('transactions')->where('id', $row->id)->update(['counterparty_key' => $key]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['counterparty_key']);
            $table->dropColumn('counterparty_key');
        });
    }
};
