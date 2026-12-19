<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** S24 The privacy notice explains the separate POPIA permission and what withdrawing it does (pages already seeded keep their edits). */
return new class extends Migration
{
    private const SECTION = <<<'MD'
## Your permission
When you sign up we ask, separately from the terms of use, for your permission to hold and use your information as described in this notice. We record when you gave it and which version you agreed to, and ask again if this notice changes in a way that matters. You can withdraw it at any time in **Settings › Consent and conduct**. Because we cannot run an account without this information, withdrawing opens a request to close your account and delete your information within 30 days, apart from records the law requires us to keep. Until then you can change your mind.
MD;

    public function up(): void
    {
        $page = DB::table('pages')->where('slug', 'privacy')->first(['id', 'body']);
        if ($page === null || str_contains((string) $page->body, '## Your permission')) {
            return;
        }
        $body = (string) $page->body;
        $at = strpos($body, '## Children');
        $body = $at === false ? $body."\n\n".self::SECTION : substr($body, 0, $at).self::SECTION."\n\n".substr($body, $at);
        DB::table('pages')->where('id', $page->id)->update(['body' => $body, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Copy only; staff can edit it under Staff › Pages.
    }
};
