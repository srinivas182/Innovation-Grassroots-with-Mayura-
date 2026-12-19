<?php

namespace Database\Seeders;

use App\Modules\Ecosystem\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Recommended default legal pages. Staff edit them under Staff › Pages.
 * Have them reviewed by a South African legal adviser before launch, and
 * replace the bracketed contact details.
 */
class LegalPagesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->pages() as $slug => [$title, $description, $body]) {
            Page::firstOrCreate(['slug' => $slug], [
                'title' => $title, 'seo_description' => $description, 'body' => trim($body), 'published_at' => now(),
            ]);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    private function pages(): array
    {
        return [
            'privacy' => ['Privacy notice', 'How Grassroots Enterprise collects, uses and protects personal information under POPIA.', <<<'MD'
This notice explains how Grassroots Enterprise ("we") processes personal information under the Protection of Personal Information Act, 2013 (POPIA).

## Who we are
Grassroots Enterprise is the responsible party for personal information processed on this platform. Our Information Officer can be contacted at [Information Officer email].

## What we collect
- **Account details:** name, email, mobile number, date of birth, roles and password (stored only as a secure hash).
- **Profile details:** headline, bio, province, languages, skills, interests and sectors.
- **Verification details** (mentors, investors and organisations only): an identity document, a selfie and, where relevant, company documents.
- **Activity:** courses, certificates, mentoring sessions, ventures, documents you upload, and a security log of sign-ins and important changes.
- **Guardian details** for learners under 18: the guardian's name, mobile number and consent.

## Why we use it
- To run your account and the services you choose (learning, mentoring, ventures, funding).
- To keep the platform safe: identity checks, guardian consent, background checks for mentors and fraud prevention.
- To send codes, reminders and updates by WhatsApp, SMS or email. Marketing messages are sent only if you agree, and you can stop them at any time.
- To publish anonymised impact figures. We never publish names or personal details in these figures.

## Who we share it with
- Service providers who help us run the platform (hosting, messaging, identity checks, e-signature, payments), under written agreements that protect your information.
- Investors, only when you choose to share your venture or profile with them.
- Authorities, when the law requires it.

We do not sell personal information.

## Where it is stored
Information is stored with our hosting provider in [hosting region]. If information is processed outside South Africa, we make sure it is protected to the standard POPIA requires.

## How long we keep it
We keep information only as long as needed for the purposes above or as the law requires. Identity documents are deleted [retention period] after the check is complete, unless the law requires us to keep them longer.

## Your rights
You may ask to see, correct or delete your information, object to its use, and withdraw consent. Download a copy of your data from **Settings › Privacy and data**, and manage consents in **Settings › Consent and conduct**. If you are not satisfied with how we handle a request, you may complain to the Information Regulator (inforegulator.org.za).

## Your permission
When you sign up we ask, separately from the terms of use, for your permission to hold and use your information as described in this notice. We record when you gave it and which version you agreed to, and ask again if this notice changes in a way that matters. You can withdraw it at any time in **Settings › Consent and conduct**. Because we cannot run an account without this information, withdrawing opens a request to close your account and delete your information within 30 days, apart from records the law requires us to keep. Until then you can change your mind.

## Children
Learners under 18 can use the platform only with a parent or guardian's consent. The guardian can see the learner's progress and withdraw consent at any time, which pauses the account.

## Changes
We will tell you about important changes to this notice before they take effect.
MD],
            'terms' => ['Terms of use', 'The rules for using Grassroots Enterprise.', <<<'MD'
By creating an account you agree to these terms.

## Your account
- Give accurate information and keep your password and codes private.
- One person, one account. You may hold several roles on one account.
- Learners under 18 need a parent or guardian's consent.

## Using the platform
- Learning, mentoring and team workspaces are free for students, teams and mentors.
- Investors and organisations may pay for membership plans. Prices are shown on the website before you subscribe.
- Follow the code of conduct for your role.

## Ventures and investment
- Founders are responsible for the accuracy of everything in their venture, pitch and data room.
- Teams can pitch to investors only after their mentor approves the project.
- The platform's readiness score, risk grade and investment thesis are information, not financial advice. Investors make their own decisions and should get independent advice.
- Investing in early-stage businesses is risky. You can lose all the money you invest.
- Platform fees are shown before any commitment is made.

## Content you upload
You keep ownership of your content. You give us permission to store and show it to the people you choose to share it with, so we can run the platform.

## What is not allowed
Fraud, false information, harassment, sharing other people's confidential information, uploading harmful files, and any use that breaks South African law.

## Ending your account
You may close your account at any time from Settings. We may suspend accounts that break these terms or put others at risk.

## Liability
We work hard to keep the platform available and accurate, but we cannot guarantee it will always be error-free. To the extent the law allows, we are not responsible for decisions you make based on information on the platform.

## Contact
Questions about these terms: [support email].
MD],
            'code-of-conduct' => ['Code of conduct', 'How everyone on Grassroots Enterprise is expected to behave.', <<<'MD'
Grassroots Enterprise works because people trust each other. Everyone agrees to this code; each role also accepts its own section.

## Everyone
- Be respectful, honest and inclusive. No harassment, hate speech or discrimination.
- Keep other people's ideas, documents and personal information confidential.
- Use the platform's messaging and workspaces, especially with learners under 18.
- Report anything that worries you using "Report a concern".

## Students and teams
- Show up to sessions you book, or reschedule early.
- Give credit to team members and keep your records honest.

## Mentors
- Communicate with learners only through the platform. Never meet a learner alone in private.
- Never ask learners for money, gifts or personal photos.
- Declare any conflict of interest, including plans to invest in a team you mentor.
- Approve a project to pitch only when you honestly believe it is ready.
- Report any safeguarding concern immediately. In an emergency, call the South African Police Service on 10111.

## Founders
- Make sure your pitch, numbers and documents are accurate and up to date.
- Disclose risks honestly to investors.

## Investors
- Respect NDAs and founders' confidential information.
- Never pressure founders or learners, and never contact learners under 18 directly.
- Make your own decisions and get independent advice where needed.

## Organisations, corporates and service providers
- Describe challenges, pilots and services accurately, and pay what you promise on time.

## If the code is broken
We may warn, suspend or remove accounts, and report matters to the authorities where the law requires.
MD],
        ];
    }
}
