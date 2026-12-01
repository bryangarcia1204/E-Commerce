<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_intent_id', 100)->nullable()->after('external_refs')->index();
        });

        // Backfill desde external_refs.payment.transaction_id (pedidos previos).
        DB::table('orders')->whereNotNull('external_refs')->orderBy('id')->each(function ($row) {
            $refs = json_decode($row->external_refs, true);
            $id = is_array($refs) ? ($refs['payment']['transaction_id'] ?? null) : null;

            if (is_string($id) && $id !== '') {
                DB::table('orders')->where('id', $row->id)->update(['payment_intent_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_intent_id']);
            $table->dropColumn('payment_intent_id');
        });
    }
};
