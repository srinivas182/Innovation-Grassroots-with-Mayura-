<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** QA GE-034 A plain guide for parents and guardians on how children are kept safe; staff can edit it under Staff › Pages. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('pages')->where('slug', 'child-safety')->exists()) {
            return;
        }
        DB::table('pages')->insert([
            'slug' => 'child-safety', 'title' => 'How we keep children safe',
            'seo_description' => 'How Grassroots Enterprise protects learners under 18: guardian consent, checked mentors, logged sessions and how to report a concern.',
            'body' => trim(<<<'MD'
Learners aged 13 to 17 can use Grassroots Enterprise to learn business skills, join a team and work with a mentor. These are the protections in place for them.

## Your consent comes first
- A learner under 18 adds a parent or guardian's mobile number when they sign up. Their account stays paused until the guardian agrees.
- You can see what your child is doing (courses, certificates and team) and withdraw consent at any time. Withdrawing pauses the account straight away.
- If a mentor's terms ask for a share of the business or of its revenue, they wait for your approval.

## Mentors are checked
- Every mentor's identity is checked, and their references and background check are reviewed by our team before they can mentor.
- Mentors accept a code of conduct.

## Sessions and messages are protected
- Mentoring sessions with under-18s are logged, and the guardian is informed.
- If a message in a conversation with an under-18 shares a phone number, an email address or a social media handle, it is flagged to our safeguarding team, so contact stays on the platform.

## If something worries you
Use **Report a problem** in the app, or the support page. Safeguarding reports go to the top of our team's list and are handled first.
MD),
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('pages')->where('slug', 'child-safety')->delete();
    }
};
