<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 Team A: payment methods (configured in the back office), plans, subscriptions,
 * invoices, payments and coupons. Only platform fees are billed here, never investment money.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('label', 60);
            $table->boolean('enabled')->default(false);
            $table->string('mode', 10)->default('sandbox');
            $table->text('credentials')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 120);
            $table->string('audience', 20)->index();
            $table->string('interval', 10);
            $table->unsignedBigInteger('price_cents');
            $table->string('licence', 20)->nullable();
            $table->json('features')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description', 200)->nullable();
            $table->unsignedTinyInteger('percent_off')->nullable();
            $table->unsignedBigInteger('amount_off_cents')->nullable();
            $table->json('plan_keys')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redemptions')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 20)->default('pending')->index();
            $table->string('payment_method', 20)->nullable();
            $table->text('gateway_token')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable()->index();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->string('reference', 40)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10)->default('new');
            $table->string('description', 200);
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('subtotal_cents');
            $table->unsignedBigInteger('vat_cents')->default(0);
            $table->unsignedBigInteger('total_cents');
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->boolean('vat_registered')->default(false);
            $table->json('seller');
            $table->json('buyer');
            $table->string('status', 10)->default('open')->index();
            $table->string('payment_method', 20)->nullable();
            $table->foreignId('proof_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('payment_method', 20);
            $table->string('gateway_reference', 120)->nullable();
            $table->string('status', 10);
            $table->unsignedBigInteger('amount_cents');
            $table->string('message', 300)->nullable();
            $table->timestamps();

            $table->index(['payment_method', 'gateway_reference']);
        });

        $now = now();
        DB::table('payment_methods')->insert([
            ['key' => 'payfast', 'label' => 'PayFast (card, instant EFT, SnapScan)', 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'peach', 'label' => 'Peach Payments (card)', 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'paystack', 'label' => 'Paystack (card)', 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'ozow', 'label' => 'Ozow (instant EFT)', 'sort' => 4, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'eft', 'label' => 'Bank transfer (EFT)', 'sort' => 5, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $plans = [
            ['investor_monthly', 'Investor membership (monthly)', 'investor', 'month', 45000, null, ['Data rooms and NDA access', 'Due-diligence reports', 'Watchlist and alerts']],
            ['investor_yearly', 'Investor membership (yearly)', 'investor', 'year', 450000, null, ['Everything in monthly', 'Two months free']],
            ['organisation_starter', 'Organisation Starter licence', 'organisation', 'year', 2400000, 'starter', ['Branded page', '1 programme', '50 participants', 'Cohort goals and impact report']],
            ['organisation_growth', 'Organisation Growth licence', 'organisation', 'year', 6000000, 'growth', ['5 programmes', '500 participants', 'SETA, ESD and B-BBEE exports']],
            ['corporate_challenges', 'Corporate challenge licence', 'corporate', 'year', 3000000, null, ['Unlimited challenges', 'Judging panels', 'Pilots and supplier search', 'ESD and B-BBEE reports']],
            ['idea_buyer', 'Idea buyer membership', 'idea_buyer', 'month', 30000, null, ['Browse the Idea Bank', 'NDA-protected idea details']],
            ['service_provider', 'Service provider listing', 'provider', 'month', 25000, null, ['Listed in the provider marketplace', 'Leads from founders']],
            ['featured_listing', 'Featured venture listing (90 days)', 'listing', 'once', 150000, null, ['Top of the investor feed for 90 days']],
        ];
        foreach ($plans as $i => [$key, $name, $audience, $interval, $price, $licence, $features]) {
            DB::table('plans')->insert([
                'key' => $key, 'name' => $name, 'audience' => $audience, 'interval' => $interval, 'price_cents' => $price, 'licence' => $licence,
                'features' => json_encode($features), 'sort' => $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Prices set in Site settings during Sprints 2–3 carry over.
        $stored = DB::table('site_settings')->where('key', 'pricing')->value('value');
        $pricing = is_string($stored) ? (array) json_decode($stored, true) : [];
        foreach (['investor_monthly' => 'investor_monthly', 'investor_yearly' => 'investor_yearly', 'organisation_yearly' => 'organisation_starter', 'organisation_growth_yearly' => 'organisation_growth'] as $old => $key) {
            if (isset($pricing[$old]) && is_numeric($pricing[$old])) {
                DB::table('plans')->where('key', $key)->update(['price_cents' => (int) round((float) $pricing[$old] * 100)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('payment_methods');
    }
};
