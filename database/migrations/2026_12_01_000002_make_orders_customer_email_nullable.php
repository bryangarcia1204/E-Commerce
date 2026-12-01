<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AccountDeletionService anonimiza los pedidos poniendo customer_email a NULL
 * (derecho al olvido, RGPD), pero la columna era NOT NULL: el borrado de
 * cuenta fallaba para cualquier usuario con pedidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_email')->nullable(false)->change();
        });
    }
};
