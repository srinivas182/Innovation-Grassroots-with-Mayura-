<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S25 Part A The industries people choose from are run by HQ. The 14 sector slugs already stored keep their slugs, so
 * old records still read correctly; the rest are common South African industries.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string}> */
    public const SEED = [
        ['agriculture', 'Agriculture and farming'], ['agro_processing', 'Agro-processing and food production'],
        ['automotive', 'Automotive'], ['beauty', 'Beauty, hair and personal care'], ['construction', 'Construction and built environment'],
        ['creative', 'Creative industries, arts and media'], ['education', 'Education and training'], ['energy', 'Energy and renewables'],
        ['environment', 'Environment, recycling and waste'], ['fashion', 'Fashion, textiles and clothing'], ['finance', 'Finance and fintech'],
        ['fmcg', 'Food, beverages and consumer goods'], ['health', 'Health and medical'], ['hospitality', 'Hospitality and food services'],
        ['ict', 'Information and communication technology (ICT)'], ['insurance', 'Insurance'], ['legal', 'Legal services'],
        ['logistics', 'Logistics and supply chain'], ['manufacturing', 'Manufacturing'], ['marine', 'Ocean economy and marine'],
        ['mining', 'Mining and minerals'], ['professional_services', 'Professional and business services'],
        ['property', 'Property and real estate'], ['public_sector', 'Public sector and government services'],
        ['retail', 'Retail and township trade (spaza, informal)'], ['security', 'Safety and security'],
        ['social_enterprise', 'Social enterprise and community development'], ['sport', 'Sport and recreation'],
        ['technology', 'Technology and software'], ['tourism', 'Tourism and travel'], ['transport', 'Transport and mobility'],
        ['water_sanitation', 'Water and sanitation'], ['other', 'Other'],
    ];

    public function up(): void
    {
        Schema::create('industries', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('industries')->insert(array_map(fn (array $row, int $i): array => [
            'slug' => $row[0], 'name' => $row[1], 'active' => true, 'sort' => $row[0] === 'other' ? 999 : $i, 'created_at' => $now, 'updated_at' => $now,
        ], self::SEED, array_keys(self::SEED)));
    }

    public function down(): void
    {
        Schema::dropIfExists('industries');
    }
};
