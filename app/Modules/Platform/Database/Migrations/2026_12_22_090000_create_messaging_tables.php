<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** S6-A: WhatsApp templates, opt-outs, the delivery log, incoming messages and the learning bot's sessions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('category', 20);
            $table->string('language', 10)->default('en');
            $table->text('body');
            $table->json('params');
            $table->string('status', 20)->default('draft');
            $table->string('meta_id', 60)->nullable();
            $table->string('status_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);
            $table->string('to', 30)->index();
            $table->string('template', 60)->nullable();
            $table->text('body');
            $table->string('status', 12)->index();
            $table->string('reason', 255)->nullable();
            $table->string('provider_id', 120)->nullable()->index();
            $table->timestamp('created_at')->index();
            $table->timestamp('status_at')->nullable();
        });

        Schema::create('message_opt_outs', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);
            $table->string('address', 190);
            $table->string('source', 20);
            $table->timestamp('opted_out_at');

            $table->unique(['channel', 'address']);
        });

        Schema::create('inbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);
            $table->string('from', 30)->index();
            $table->text('body');
            $table->string('provider_id', 120)->nullable()->unique();
            $table->timestamp('created_at');
        });

        Schema::create('whatsapp_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 30)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 20)->default('menu');
            $table->json('data')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamps();
        });

        // The platform's templates. Bodies use {{1}}, {{2}}… in the order of "params", as Meta requires.
        $now = now();
        $templates = [
            ['one_time_code', 'authentication', 'Your Grassroots Enterprise code is {{1}}. It expires in 10 minutes. Do not share it.', ['code']],
            ['notification', 'utility', '{{1}} Open: {{2}}', ['title', 'link']],
            ['guardian_invitation', 'utility', '{{1}} has asked you to agree to their Grassroots Enterprise learning account. Open: {{2}}', ['learner', 'link']],
            ['cohort_invitation', 'utility', 'Hi {{1}}, you are invited to join {{2}} on Grassroots Enterprise. Join: {{3}}', ['name', 'programme', 'link']],
            ['funding_deadline', 'utility', '{{1}} closes on {{2}}. Finish your application: {{3}}', ['programme', 'deadline', 'link']],
            ['weekly_check_in', 'utility', 'Hi {{1}}, how did {{2}} do this week? Reply with one line about your progress. Reply STOP to stop messages.', ['name', 'team']],
            ['opportunity_alert', 'marketing', 'New opportunity: {{1}}. {{2}} See it: {{3}}. Reply STOP to stop messages.', ['title', 'detail', 'link']],
        ];
        foreach ($templates as [$name, $category, $body, $params]) {
            DB::table('message_templates')->insert([
                'name' => $name, 'category' => $category, 'language' => 'en', 'body' => $body, 'params' => json_encode($params),
                'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_sessions');
        Schema::dropIfExists('inbound_messages');
        Schema::dropIfExists('message_opt_outs');
        Schema::dropIfExists('outbound_messages');
        Schema::dropIfExists('message_templates');
    }
};
