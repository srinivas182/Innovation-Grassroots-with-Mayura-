# Sprint 20: UI quality standard (sign-in, sign-up, landing page)

Requested 14 Dec 2026 after the first test deployment. The plain boxed login, code and sign-up screens and the box-grid landing page looked "built by a student". From now on, every project follows the same UI quality standard.

## Market leaders

| Leader | What they do well | Where they fall short |
| --- | --- | --- |
| Stripe, Linear | Split screen: the brand and product on one side, a short form on the other. Large inputs, one action per screen, quiet motion | Sign-up assumes a business; nothing for students or first-time founders |
| Revolut, Wise | Six separate code boxes, paste and SMS autofill, resend countdown, show-password eye | Phone-only flows; little explanation of why a code is needed |
| OurCrowd, Republic, Wefunder | Landing pages sell with real deal cards, big figures, press logos and stories | Ask for investor checks before you see anything; generic, stock-photo heavy, nothing local |
| YC Startup School, Notion | Short stepped onboarding: choose who you are with large cards, then only the questions for that role | No low-data or WhatsApp thinking; no guardian path for minors |

## What we build (★ = better than the leaders)

### S20.1 Sign-in screens (#100)
- [x] Branded split layout for login, forgot/reset/confirm password, verify email, welcome, two-step and mobile verification. The navy brand panel shows a sample venture passport; phones get a compact brand bar.
- [x] Eye toggle and a Caps Lock warning on every password field (`PasswordInput`), including settings and delete-account.
- [x] Six code boxes: auto-advance, Backspace, paste, `one-time-code` SMS autofill and auto-submit (guarded against double submission).
- [x] 60-second resend countdown. ★ Switch to WhatsApp or SMS from the code screen.
- [x] Password strength meter on reset, welcome and sign-up.
- [x] Sign in with Google and Facebook (laravel/socialite, `social_accounts`).
  - Linked accounts sign straight in, and two-step still applies by role.
  - ★ An email that already has an account is never linked automatically, which prevents account takeover. The person signs in with their password, then connects the provider in Settings → Security.
  - New emails continue to sign-up with the name and email filled in, and are linked once the account exists. A Google-verified email is marked verified.
  - Connect and disconnect from Settings → Security.
  - Buttons appear only once keys are set (`GOOGLE_*`, `FACEBOOK_*`).
- [x] Fix: "Remember me" on the login page was not wired to the form.

### S20.2 Sign-up onboarding (#101)
- [x] Three steps plus phone verification, with a progress bar.
- [x] Step 1: visual role cards (Student/Innovator, Mentor and Investor large; organisations and partners below), multi-select, with university details inline.
- [x] ★ The brand panel changes with the chosen role to show what they get.
- [x] Step 2: a 🇿🇦 +27 mobile field, under-18 guardian note, passwords with eye and strength meter, Google/Facebook sign-up.
- [x] Step 3: WhatsApp or SMS, referral code, a summary and terms.
- [x] ★ Progress is kept on the device (never the password). Server errors return to the step that holds the field.

### S20.3 Landing page (#102)
- [x] Hero: the founder dashboard as a product window with a floating venture passport and mentor sign-off. ★ The rising journey line (Idea registered → Funded), from the logo's rising path, is drawn once on load and respects reduced motion.
- [x] Live impact figures that count up when scrolled into view.
- [x] A numbered five-step path (it is a real sequence).
- [x] "Who it is for" tabs, with a product screen per audience: courses, mentor offer, investor portfolio and organisation mentor community.
- [x] A feature grid led by the venture passport timeline, replacing rows of equal boxes.
- [x] Stories show real published stories only, and the section is hidden when there are none.
- [x] Restyled pricing, two-column questions, a closing call to action, and a mobile menu in the public header.

## Decisions
- Google and Facebook sign-in is included now, with linking from settings.
- Images are product screenshots and simple drawings. There are no stock photos of people until real photos of founders and mentors exist, and every mock is labelled "Sample data".
- The same standard applies to every project (recorded in the project's working preferences).

## Verification
- **CI:** green on #100, #101 and #102 (php-quick, frontend, php-tests, e2e, docker-stack).
- **Tests:**
  - `SocialSignInTest` (7): keys hide the providers; a linked account signs in; two-step still applies; an existing email is never auto-linked; a new email goes to sign-up and is linked after; connect and disconnect; an account linked to someone else is refused.
  - `PublicSiteTest`: only published stories appear on the landing page.
- **e2e:** the sign-in setup now relies on the code boxes submitting themselves, and all 7 roles sign in. The public journey passes axe (WCAG 2.1 AA) on the new landing page after contrast fixes. Login, sign-up and forgot-password also passed axe in a local run.
- **Screenshots:** checked on desktop (1440) and phone (390) for login, the code screen, the three sign-up steps and the landing page.
