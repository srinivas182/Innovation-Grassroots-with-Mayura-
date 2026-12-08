<?php

/*
 * S11.1 User acceptance testing. The "Report a problem" button and the test scripts appear only
 * when UAT_ENABLED=true (staging). Each script follows the end-to-end journeys for one role; the
 * client's tester ticks every step, and staff sign the role off when all steps pass and no
 * blocker or major problem is open.
 */
return [
    'enabled' => (bool) env('UAT_ENABLED', false),

    'scripts' => [
        'student' => ['label' => 'Learner', 'steps' => [
            'register' => ['Register as a learner and confirm your mobile number with the code', '/register'],
            'course' => ['Open the Learning Academy, start a course and finish one lesson', '/learn/courses'],
            'quiz' => ['Take a quiz; check your score and certificate', '/learn'],
            'idea' => ['Record an idea in My ideas and see its time-stamped fingerprint', '/ideas'],
            'mentor' => ['Find a mentor and ask a question', '/mentors'],
            'privacy' => ['Change who can see your profile, then download your data', '/settings/privacy'],
        ]],
        'founder' => ['label' => 'Founder', 'steps' => [
            'venture' => ['Create a venture and invite a team member', '/ventures/create'],
            'goals' => ['Set a quarterly goal and post a weekly update', '/teams'],
            'pitch' => ['Prepare the pitch and send it for mentor approval', '/ventures'],
            'data_room' => ['Upload a document to the data room', '/ventures'],
            'update' => ['Send a monthly update to investors', '/ventures'],
            'funding' => ['Find a funding programme and save its deadline', '/funding'],
        ]],
        'mentor' => ['label' => 'Mentor', 'steps' => [
            'apply' => ['Apply as a mentor and finish the onboarding course', '/mentor/apply'],
            'inbox' => ['Answer a request in the mentor inbox', '/mentor/inbox'],
            'session' => ['Book a session, hold it and log the notes', '/mentor/sessions'],
            'briefing' => ['Ask for the AI briefing, edit it and keep it', '/mentor/dashboard'],
            'approve' => ['Approve or return a pitch', '/mentor/dashboard'],
        ]],
        'investor' => ['label' => 'Investor', 'steps' => [
            'verify' => ['Verify your identity and choose your country and currency', '/investor/residency'],
            'pitches' => ['Filter the pitch feed and watch a venture', '/investor/pitches'],
            'nda' => ['Sign an NDA with the code and open the data room', '/investor/pitches'],
            'questions' => ['Ask a question and book a meeting in the workspace', '/investor'],
            'portfolio' => ['Open My portfolio and an investment page', '/investor/portfolio'],
            'club' => ['Join a club, make a pledge and vote on a proposal', '/investor/clubs'],
        ]],
        'idea_buyer' => ['label' => 'Idea buyer', 'steps' => [
            'profile' => ['Complete the buyer profile and verification', '/idea-bank/profile'],
            'browse' => ['Browse the Idea Bank and read a teaser', '/idea-bank'],
            'unlock' => ['Sign the NDA to unlock an idea', '/idea-bank'],
            'offer' => ['Make an offer and negotiate', '/idea-bank/deals'],
        ]],
        'organisation_admin' => ['label' => 'Support organisation', 'steps' => [
            'profile' => ['Set up the organisation profile and invite a colleague', '/organisations'],
            'cohort' => ['Create a programme and a cohort; invite participants', '/organisations'],
            'goals' => ['Check cohort goals rolling up from team goals', '/organisations'],
            'report' => ['Export the outcomes report to Excel', '/organisations'],
        ]],
        'corporate_admin' => ['label' => 'Corporate or municipality', 'steps' => [
            'challenge' => ['Post a challenge and judge the entries', '/challenges'],
            'pilot' => ['Run a pilot from brief to signed-off result', '/pilots'],
            'suppliers' => ['Search supplier-ready ventures', '/organisations'],
            'esd' => ['Record ESD support and export the B-BBEE report', '/organisations'],
        ]],
        'service_provider' => ['label' => 'Service provider', 'steps' => [
            'profile' => ['Create the provider profile and upload credentials', '/provider'],
            'quote' => ['Answer a quote request', '/quotes'],
            'review' => ['See a verified review on the profile', '/providers'],
        ]],
        'guardian' => ['label' => 'Parent or guardian', 'steps' => [
            'consent' => ['Open the consent link, give consent and see the child\'s account start working', '/guardian-consent-pending'],
            'withdraw' => ['Withdraw consent and check the account stops', '/settings'],
        ]],
        'staff' => ['label' => 'Platform staff', 'steps' => [
            'operations' => ['Work through the needs-attention list, safeguarding first', '/admin'],
            'moderation' => ['Decide a content report', '/admin/moderation'],
            'popia' => ['Answer a POPIA request inside 30 days', '/admin/cases'],
            'billing' => ['Confirm an EFT payment and void an invoice', '/admin/billing'],
            'ai' => ['Review an AI instruction', '/admin/ai'],
            'analytics' => ['Export the analytics to Excel', '/admin/analytics'],
        ]],
    ],
];
