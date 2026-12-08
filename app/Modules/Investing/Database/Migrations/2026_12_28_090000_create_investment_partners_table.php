<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S12.1 Licensed partners administrators configure: escrow, intermediary, nominee or SPV, custody and
 * investor FICA. The five suggested partners are seeded switched off; the client adopts the ones it signs with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_partners', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 120);
            $table->string('driver', 20)->default('manual');
            $table->json('roles');
            $table->boolean('enabled')->default(false);
            $table->string('mode', 10)->default('sandbox');
            $table->text('credentials')->nullable();
            $table->decimal('fee_percent', 6, 3)->nullable();
            $table->unsignedInteger('fee_minimum')->nullable();
            $table->string('fee_note', 300)->nullable();
            $table->string('regulator', 160)->nullable();
            $table->string('licence_number', 80)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('contact_email', 160)->nullable();
            $table->text('payment_instructions')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();
        $partners = [
            ['tradesafe', 'TradeSafe', 'tradesafe', ['escrow'], 'Payments Association of South Africa (PASA), third-party payment provider', 'https://www.tradesafe.co.za', 'Digital escrow with a GraphQL API; Standard Bank backed. Holds investors\' money until the round is verified.'],
            ['uprise', 'Uprise.Africa', 'manual', ['intermediary'], 'Financial Sector Conduct Authority (FSCA)', 'https://www.uprise.africa', 'Equity crowdfunding platform; licensed intermediary for offers to the public.'],
            ['gogetta', 'GoGetta (Grovest)', 'manual', ['intermediary', 'nominee'], 'Financial Sector Conduct Authority (FSCA)', 'https://www.gogetta.co.za', 'Equity crowdfunding administered by Grovest; nominee and SPV administration for syndicates and pooled clubs.'],
            ['easyequities', 'EasyEquities', 'manual', ['custody', 'fica'], 'Financial Sector Conduct Authority (FSCA), authorised financial services provider', 'https://www.easyequities.co.za', 'Retail investment platform with FICA-checked investor accounts and custody.'],
            ['escrow_com', 'Escrow.com', 'manual', ['escrow'], 'Licensed escrow agent (United States)', 'https://www.escrow.com', 'International escrow for investors paying from abroad.'],
        ];
        foreach ($partners as $i => [$key, $name, $driver, $roles, $regulator, $website, $notes]) {
            DB::table('investment_partners')->insert([
                'key' => $key, 'name' => $name, 'driver' => $driver, 'roles' => json_encode($roles), 'regulator' => $regulator,
                'website' => $website, 'notes' => $notes, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_partners');
    }
};
