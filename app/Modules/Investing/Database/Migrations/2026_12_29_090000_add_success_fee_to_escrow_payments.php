<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S13.1 The platform's success fee on each escrow payment, fixed when the payment is set up. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->decimal('success_fee_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('success_fee')->default(0);
            $table->foreignId('success_fee_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('success_fee_invoice_id');
            $table->dropColumn(['success_fee_percent', 'success_fee']);
        });
    }
};
