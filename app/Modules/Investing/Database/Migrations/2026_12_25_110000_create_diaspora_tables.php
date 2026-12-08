<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S9-C2 Diaspora investors: residence and currency, daily exchange rates, and staff-chosen showcases. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->string('residency', 20)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('tax_residence', 80)->nullable();
            $table->char('currency', 3)->default('ZAR');
            $table->timestamp('exchange_control_ack_at')->nullable();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('currency', 3);
            // Rand for one unit of the currency, e.g. 18.25 for USD.
            $table->decimal('zar_per_unit', 12, 4);
            $table->string('source', 20);
            $table->boolean('manual')->default(false);
            $table->date('as_of');
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['currency', 'id']);
        });

        Schema::table('pitches', function (Blueprint $table) {
            $table->timestamp('diaspora_showcase_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pitches', fn (Blueprint $table) => $table->dropColumn('diaspora_showcase_at'));
        Schema::dropIfExists('exchange_rates');
        Schema::table('investor_profiles', fn (Blueprint $table) => $table->dropColumn(['residency', 'country', 'tax_residence', 'currency', 'exchange_control_ack_at']));
    }
};
