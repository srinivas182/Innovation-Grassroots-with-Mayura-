# UX revamp (S36–S41) and what follows (S42–S45)

Agreed with the product owner on 23 Dec 2026, from the phone and desktop previews of every role.

## The five rules every role's home follows

1. **Do this now**: one card at the top with the single most important action and a button that goes straight to it
   (`ActionInbox::first`).
2. **Journey tracker**: the role's steps, done ones ticked, the current one ringed (`components/ux/journey.tsx`).
3. **Pictures of progress**: bars, rings and number tiles instead of text blocks (`components/ux/charts.tsx`).
4. **One conversation per relationship**: application, questions, answers, plan, milestones and money as one
   chat-like thread (`components/ux/thread.tsx`).
5. **Five tabs, same order for everyone**: Home, Inbox, the role's main thing, Learn or Discover, Me
   (`primaryTabs` in `lib/role-navigation.ts`). On phones they are the bottom bar; on desktop the first menu group.
   The Inbox count is everything waiting for the person (`ActionInbox::count`).

## Sprints

| Sprint | Scope |
|---|---|
| S36 | Foundations: tabs, Inbox (`/inbox`), Me (`/me`), UI kit, Do this now on every home |
| S37 | Learner and mentor: homes, application conversation, "Your mentor" (list hidden, other applications closed), notify learners when a matching mentor is listed, notify mentors when they are listed, mentor counts, stuck mentor form alert |
| S38 | Founder and investor homes |
| S39 | Support organisation and HQ homes |
| S40 | Campus ambassador, service provider, idea buyer, municipality, parent/guardian homes |
| S41 | Every inner page: lists, forms, empty states, dark mode, accessibility, phone and laptop checks; ratings for all roles |
| S41a | Phones and accessibility: compact greeting, leaderboard as a list, WCAG 2.1 AA check (axe) on every page in light and dark |
| S41b | One team workspace: Overview, Plan, Sessions, Questions, Money, Files, Team (see below) |
| S41c | Plan templates and "Draft my plan" with AI, weekly check-in on the Plan tab, the five long forms step-by-step (quote, offer and terms, challenge judging, venture registration, investor onboarding), first-login welcome per role, Learning Academy restyle, guardian per-child journey, tap-count scripts, team test workbook |
| S41d | Conversations everywhere: investor questions, quotes, idea deals and milestone reviews as threads with the stage bar, each in the Inbox and "Do this now" (it was in the first S41b and moved here when the workspace took that slot) |
| — | Final ratings with proof: axe zero on every page, phone page-speed ≥ 90, main tasks ≤ 3 taps from Home, team test of 2–3 people per role |
| S42–S43 | Signed evidence pack: click-to-sign by both sides for acceptance, terms, profile, project plan, milestones, money paid and hours, collected into a Mentorship Record PDF with a QR check |
| S44–S45 | Funds: support organisations, departments and individuals funding mentors |

## Funds: who owns the stake (agreed)

The stake agreed between mentor and learner (for example 3% or 8%) is always in the name of **whoever's money it is**:

| Money from | Stake in the name of | Who sees the spending |
|---|---|---|
| A support organisation or government department funding its mentors | The organisation or department | The organisation: every rand by mentor, team, amount and purpose, with proof |
| A mentor's own money | The mentor | The mentor |
| One person funding a group of mentors | That person, not the mentors under them | That person, as an organisation would |

The platform never holds the money: funders pay suppliers or students directly once the mentor approves. Holding
stakes on others' behalf needs South African legal advice (FSCA / FAIS) before real money moves.

## S41 checks and ratings (23 Dec 2026)

- Phone sweep: 418 page views at 360px across all 13 demo accounts and guests: no sideways scrolling, no form fields
  under 16px.
- Laptop sweep: the same 418 page views at 1280px: no sideways scrolling.
- Contrast scan of the main pages for learner, mentor, investor, founder and HQ, light and dark: every text at
  4.5:1 or better (3:1 for large text). Pale panels and coloured text now carry dark-mode colours; the destructive
  red and some chart colours were darkened to carry white text.

| Role | Before | After S41 | What still holds it back |
|---|---|---|---|
| Learner | 4 | 8 | Learning Academy pages keep the older card style |
| Mentor | 5 | 8 | Offer and terms, and the investment ledger, are long forms |
| Founder | 5 | 7.5 | Venture sub-pages (pitch, data room, investors) are text-heavy; investor questions are not yet a conversation |
| Investor | 5 | 8 | Clubs and syndicates pages are dense |
| HQ | 6 | 8 | Some admin lists have no filters on phones |
| Support organisation | 5 | 7.5 | Cohort and programme pages are tables |
| Corporate / municipality | 5 | 7.5 | Challenge judging is long on phones |
| Campus ambassador | 5 | 7.5 | Leaderboard is a table on phones |
| Service provider | 5 | 7.5 | Writing a quote is a long form |
| Idea buyer | 5 | 7 | Deal pages are text-heavy |
| Parent / guardian | 5 | 7.5 | Per-child cards could show a journey |

## S41b The team workspace

Once a mentor accepts, everything the team and mentor do together is in one place, `/teams/{slug}/workspace`.
The old team page (`/teams/{slug}`) opens the workspace; before a mentor accepts it stays as it was.

| Tab | What it holds |
|---|---|
| Overview | Next session (Join), plan done %, health (on track, needs a look, behind), milestones done, sessions and hours, tasks done and late, questions, mentor time per month, money asked for / approved / received, Needs attention, latest session notes, the results the team reports (with the mentor's AI next steps), activity |
| Plan | Milestones holding tasks, as a Board (drag on laptops; column chips and "Move to" on phones), a Timeline (today line) or a List. Weekly check-in is reached from here |
| Sessions | Booking, session notes and AI summary (unchanged) |
| Questions, Files | Unchanged |
| Money | The money requests and mentor investment ledger |
| Team | Members, invite, applications and the results the team reports to its sponsors |

Rules of the plan (`TeamPlanBoard`):

- Members and the mentor change the plan; staff only look.
- Ticking the first task moves a milestone to Doing; ticking the last moves it to Needs review.
- Done only when the team has signed it as done and the mentor has approved and signed. The board cannot drag a card to Done.
- The mentor can send it back with "Needs changes" and a note: it returns to Doing and the team's signature is cleared.
- Both sides sign the plan. Adding, editing or removing a milestone raises its version and clears both signatures. A signed milestone cannot be removed.
- Comments take text, @mentions (which notify that person), photos, files and voice notes, stored as team documents.
- Every change goes into the activity feed.
- Inbox: the mentor sees milestones to approve and plans to sign; the team sees changes asked, milestones to sign, the plan to sign and their own late tasks.

Existing team goals and open session actions were copied in once as milestones and tasks (a goal already reached starts in Needs review, because it still needs both signatures).
Team goals stay too: they are the results reported to sponsors and cohorts.

## S41c Easier forms and first visit

- **Plan templates and "Draft my plan with AI"** on an empty Plan tab: four ready-made plans by stage (test the idea, first version, pilot, raise), suggested from the team's stage; or the AI drafts milestones and tasks from the team's own facts and their notes. An AI draft is never added by itself: the team or mentor ticks which milestones to keep, then adds them. A draft the app cannot read is dropped with a message.
- **Weekly check-in** on the Plan tab: members are asked once a week (what went well, what is in the way, what they need); the mentor sees the latest to read and confirm.
- **Step-by-step forms** (`components/ux/form-steps.tsx`): a progress bar with step names, Back and Next, a check-before-you-send summary, and a server error opens the step it belongs to.
  Quote (price, what it includes, valid until), mentor offer (how you work, help, what you ask, notes), challenge judging (one criterion at a time, then a comment), venture registration (what you register, name and problem, company details, stage and place), investor checks (you and your money, risk check, source of funds, conflicts, confirm).
- **First-login welcome**: three screens per role on the home page, shown once per role (`users.welcomed_roles`). It sits on the page, not over it.
- **Learning Academy**: progress tiles, a Continue card with a ring, and courses as a compact list with rings on phones.
- **Guardians**: a journey per child (consent, first course, certificate, team, mentor, plan agreed).
- **Tap counts** (`scripts/qa/tap-count.mjs`, phone size, from Home): every main task of every role takes 1 or 2 taps (35 tasks checked; menu items count 2).
- **Team test workbook**: a Claude Sheet with 5 tasks for each of 11 roles, three testers each, and a summary per role.

## S41d Conversations everywhere

`App\Modules\Platform\Support\Conversations` turns each back-and-forth into the same shape as a mentor application: a stage bar and a chat (yours on the right, theirs on the left, events in the middle, what waits for you outlined). The page component is `Conversation` in `components/ux/thread.tsx`.

| Where | Stages | Who sees it |
|---|---|---|
| Quotes | Asked → Quoted → Agreed → Done (with the review) | Founder (My quotes), provider (leads) |
| Investor questions | Asked → Answered | Investor (deal page, own questions and shared answers), founder (each question; investors stay anonymous) |
| Idea deals | Offers → Agreed → Signed → Paid | Buyer and inventor |
| Milestone reviews | Due → Evidence → Mentor → Decision → Released | Founder, mentor, staff |

Inbox and "Do this now" also now carry: an answer from founders (investor, for a week), a buyer's offer waiting for the inventor, and links straight to the deal page.

## Proof and ratings after S41a–S41d (23 Dec 2026)

| Check | Goal | Result |
|---|---|---|
| Accessibility (axe, WCAG 2.1 AA), every page of every demo role, phone width, light | 0 problems | 423 page views, 0 problems |
| The same in dark | 0 problems | 3 pages had contrast problems (home page CTA and preview, HQ cases list); fixed and rechecked clean |
| Taps from Home to each main task, phone (`scripts/qa/tap-count.mjs`) | 3 or fewer | 35 tasks, all 1 or 2 |
| Phone page speed (`scripts/qa/page-speed.mjs`, Lighthouse mobile) | 90 or more | 84–92 on this test machine (login 91, Inbox 92; homes and workspace 84–89). Accessibility 98–100 |
| Team test (workbook: 11 roles × 5 tasks, 3 testers) | All finished alone | Waiting for the team |

Speed: the main code is React, Inertia and axios (about 120 KB compressed) and every page is drawn in the browser.
The next step to 90+ everywhere is server-side rendering (Inertia SSR is configured but no SSR process runs in Docker):
a separate, tested change to the Docker setup.

| Role | After S41 | Now | What still holds it back |
|---|---|---|---|
| Learner | 8 | 9* | – |
| Mentor | 8 | 9* | – |
| Founder | 7.5 | 9* | Venture sub-pages (data room, pitch) are still long |
| Service provider | 7.5 | 9* | – |
| Parent / guardian | 7.5 | 9* | – |
| Investor | 8 | 8.5 | Clubs and syndicates pages are dense |
| HQ | 8 | 8.5 | Some admin lists have no filters on phones |
| Corporate / municipality | 7.5 | 8.5 | Pilots and suppliers pages are plain lists |
| Campus ambassador | 7.5 | 8.5 | Rewards page is a table |
| Idea buyer | 7 | 8.5 | Idea Bank browsing has few filters |
| Support organisation | 7.5 | 8 | Cohort and programme pages are tables |

\* Confirmed only once the team test shows every task of that role finished without help.
## S42–S43 Signed evidence pack (Mentorship Record)

A **Record** tab in the team workspace lists everything the mentorship can prove, grouped as Agreement, Project plan, Milestones, Money and Hours, with who signed each and when.

- **Click-to-sign** (both sides, with "I have read this and it is correct"): the mentorship agreement (accepted application, the terms both saw, both profiles) and one hours statement a month (each finished session and its length). The words signed are kept with their SHA-256 fingerprint; if the words change later (a session added to a signed month), the item shows "Changed since it was signed: sign again".
- **Already signed elsewhere** and gathered here: the project plan and each finished milestone (Plan tab), money the mentor marked paid and the team confirmed received, and what the mentor put in (with HQ's receipt check).
- **Mentorship Record PDF**: every item and signature, totals on the cover, and a QR code to `/records/{code}`, a public page that confirms the record is genuine with names, dates and counts only (no amounts, bank or contact details). Each download issues a new record with its own code; earlier ones stay checkable. Stored as a team document.
- Inbox: "Sign your mentorship record: N items" for the agreement and past months' hours.

## S44–S45 Funds that back mentors

`/funds` (menu: Mentor funds for organisation admins and sponsors; Funds for mentors).

- **A fund** is set up by an organisation admin (optionally for one department, such as Enterprise development) or by an individual, with a name, what it pays for and the amount set aside.
- **Mentors join by invitation** (by the email they use on the platform). They accept or decline in Inbox; a mentor is active in one fund at a time, so it is always clear whose name a stake goes under. Leaving makes later spending their own money.
- **Spending counts against the fund**: what a funded mentor puts into a team, and money requests they pay, are tagged with the fund unless the mentor ticks "my own money".
- **The funder sees** pledged, spent, left and what HQ checked against receipts; spend by team, by mentor and by purpose; and every spend with date, team, mentor and description. Never bank or contact details or demographics.
- **Stake (agreed rules)**, shown on the team's Money tab and written into the mentorship agreement in the Record:

| Who pays | Any stake under the agreed terms (e.g. 3% or 8%) is held by |
|---|---|
| A support organisation or department funds the mentor | The organisation (department), not the mentor |
| The mentor, with their own money | The mentor |
| An individual funds a group of mentors | That individual, not the mentors working under them |

- **Legal**: records only; money moves directly between funders, mentors and teams, never through the platform. Shares need FSCA/FAIS advice before real money moves. This note is on every funds page.

## S46–S48 From the 23 Dec 2026 minutes

### S46 Small items
- **Date of birth (and every date)**: type dd/mm/yyyy or tap the calendar button to pick it.
- **Duration of support** in the mentor's terms: "for N months" or "as long as the team needs". Shown on the offer card, in the terms a team accepts when applying, and in the agreement.
- **Add to calendar** on every booked session (workspace, session page, mentor's Sessions, Overview): Google Calendar, Outlook.com, Outlook (work or school), and an .ics file for phone and Apple calendars with a one-hour reminder. Two-way sync needs the client's own Google and Microsoft app keys (later add-on).
- **Criminal background check**: HQ can attach the evidence (provider report or clearance certificate) with the result, reference and remarks. A provider slot (`integrations.background`, driver `manual` until a screening company such as MIE is contracted) is ready for an API driver.

### S47 Certificates for every step
- New certificate types (each with a code checked at `/certificates/{code}`, and listed on Learn and the Record tab): **Profile completed**, **Mentorship accepted**, **Milestone completed**, **Prototype completed**, **Moved to Venture Builder**. Mentor onboarding keeps its course certificate.
- **Acceptance certificate (PDF)** made when the mentor accepts: learners, mentor, innovation, the terms the team accepted when applying (hours, duration, money, stake, other conditions), the date, and the stake holder; QR to the mentor's certificate code. Download it from the Record tab.
- **Both sides confirm**: milestones (team signs, mentor approves); prototype complete and the move to Venture Builder are click-to-sign on the Record tab once the facts exist (a working prototype at level 3 or more; a registered venture). When both have signed, every member and the mentor get the certificate.

### S48 Funding reports and mentor contribution
- **Funds** (funder's report): money **by month** (last 12) **and quarter** (last 4), **supplier payments** (supplier, team, amount, date, whether the team confirmed; no bank details), and **every spend as CSV**. Each mentor's name opens their contribution.
- **My contribution** (mentor menu) and `/mentors/{id}/contribution` for the mentor's organisation admins, the funder and staff: teams, sessions and hours, money put in, milestones done; team by team with plan progress; money by month and quarter; supplier payments; CSV of the money history. Organisation admins open it from Our mentors.
- CSV cells that start with =, +, - or @ are written as text, so spreadsheets do not run them as formulas.

## S49 Team test findings (24 Dec 2026)

Fixes from the "Grassroot issues" document:

| # | Finding | Fix |
|---|---|---|
| 1, 4 | Greeting below other cards on mentor and admin home | The greeting is first on every role's home, then the welcome, "Do this now" and the journey |
| 2 | Date needs slashes typed | Slashes appear as you type (22 → 22/); the calendar button sits inside the field |
| 3 | "Waiting for HQ" box misaligned in dark mode | Status boxes have dark colours everywhere (13 places) |
| 5 | Profile hard to find | "My profile" in the mentor's Main menu |
| 6 | Browser "site says" popup | One platform dialog for every confirmation (14 places) |
| 7 | No message after saving the profile | A short "Profile saved." message at the bottom after any save |
| 8 | Verified members showed 6/7 steps | The list loaded the person without their phone and email confirmation dates; now 7/7. Days waiting show only while HQ has to act |
| 9 | Create account did not show the problem field | Scrolls to the first field with a problem and puts the cursor there |
| 10 | Inbox blank until refresh | Happens when the site is redeployed while a page is open; it now reloads once by itself or shows a Reload button, never a blank page |
| 11 | Messages only behind the header icon | "Messages" in the side menu under Inbox, and at the top of the Inbox |
| 12 | Certificate showed the mentor's name | Record tab lists "Yours" first (in your name), then the team's and mentor's, each named |
| 13 | Who signs the plan first | Either side can sign the plan first; for a milestone the team marks it done and the mentor confirms |
| 14 | Full mentors still shown | Hidden from Mentors for you and the home page unless you applied; "Show them" brings them back |

## S50 Collaboration polish (27 Dec 2026)

Found while preparing the collaboration story for the client meeting:

- Finished milestones and an agreed plan are celebrated with a gold "Milestone done" or "The plan is agreed" message; signing, money approval, payment and confirmation each show a short confirmation.
- Funders and mentors see "Stakes agreed": each team's stake (for example 8% of the shares vesting over 24 months), whose name it is in, and when it applies.
- The signed agreement shows the terms as sentences instead of stored field names.
- The payment date error says "Enter the date you paid".
- Overview: the next-session date no longer squeezes on phones; Files show small files in KB.

## S51 Retest findings (28 Dec 2026)

From the "suggestion and issues" document:

| Finding | Fix |
|---|---|
| Success message should be at the top right, for every action | Messages show at the top right (top, full width on phones). Every action from a page now confirms: its own message where it has one, otherwise "Saved." or "Removed." Failed actions and background housekeeping stay quiet |
| Mentor: question details out of order, no labels | "Asked by … · time" first, then "Question:" and "Description:", then the answer box |
| Student: time above the question | Same layout for both sides; the answer shows "Answer from … · time" |
| Download the record did nothing | The button now opens the PDF (the redirect was being followed in the background) |

## S52 Optional automatic criminal record checks (HURU, 28 Dec 2026)

Off by default. Admin → Integrations → Background checks → HURU: API key, postback secret, "order checks by themselves" (yes/no), "check again every (months)" (12). **Test** registers the postback address `/webhooks/huru/<secret>` with HURU.

| Off (default) | On |
|---|---|
| HQ records the result by hand, with reference, remarks and evidence | The applicant gives permission and their SA ID number (encrypted, masked for staff, never shown to anyone else). People without an SA ID tick a box and HQ checks them by hand |
| | HURU is asked whether their fingerprints are on file; if not, the applicant is told to visit any PostNet or Jetline (free), and HURU tells the platform when they have been |
| | HQ taps **Run criminal check** (or it runs by itself when switched on). The result arrives by postback; a daily job collects late results |
| | **Clear**: the step passes, the report PDF is kept, the next check is set for 12 months |
| | **Record found**: nothing is rejected automatically. The application is held (an approved member takes no new teams) and HQ decides with a written reason: "It does not stand in the way" or "Reject / End their verification". The person is told they can explain first (POPIA s71) |
| | **Unreadable report**: goes to HQ to record by hand; nothing is decided on a guess |
| | **Yearly**: reminder 30 days before, then a new check from the fingerprints on file. The person can withdraw permission; HQ is told |

HQ can always record a result by hand, also when HURU is on; each result shows whether it came from HURU or was entered by hand.

HURU's detailed field names are only in its portal: every field the platform reads is in `HuruBackgroundCheck`, read leniently. Confirm them against the account's API documentation when the credentials arrive. Legal advice should confirm the rejection policy before go-live.

## S53 — Minutes of 28 Dec 2026

1. **Discussion on every goal and milestone.** Each goal on the workspace overview has a "Discussion (N)" button that opens one thread for the team and the mentor (both are told of a new comment, the mentor included). Milestone cards on the Plan tab always show "Discussion (N)"; the milestone page's thread is now "Discussion and files". Both use one shared `Discussion` component.
2. **Downloads on the Record tab.** "Download project documents": Project agreement (PDF with both signatures), Project plan (PDF: milestones, dates, status, owners, tasks, sign-off, comment counts) and Everything (ZIP: agreement, plan, session history CSV, signed records, acceptance certificate, team files, money invoices and proofs, and a read-me with certificate check links). Bank details are never exported. Only people who can open the workspace can download.
3. **Session history.** Team Sessions tab and the mentor's Sessions page show every past session (no 30-day cut-off) with filters All / Completed / Cancelled / Not marked done. Cancelling asks for an optional reason; the history shows who cancelled, when and why, and the other side's message includes the reason. New columns `meetings.cancelled_by`, `cancelled_at`, `cancel_reason`.

## S54 — From the Venture Builder certificate to the market (minutes 28 Dec 2026)

- **The gate.** Investors (pitch feed, dashboard, pitch page, data room, deal workspace) only see ventures of a team holding the Venture Builder certificate, ventures made by a certificate holder, or businesses HQ let in (`ventures.market_access_at`, set when HQ approves due diligence for a venture with no mentorship team). Idea buyers only see, unlock and make offers on ideas of certificate holders. A team without the certificate cannot submit its venture for listing or mark its pitch ready, and HQ cannot approve it. Switch: `VENTURE_BUILDER_GATE` (on by default; off in the older test suite, which has its own gate tests).
- **The certificate rule.** "Moved to Venture Builder" now follows the prototype sign-off by both sides: the mentor approved the prototype and it is ready for the market. Registering the company (CIPC) comes after, with a service provider; it is no longer a condition.
- **New workspace tab "Investors & buyers"** (team and mentor; investors never see the workspace): certificate badge or locked steps; 1 register the company and get help (service providers, quotes); 2 the pitch; 3 investors who fit (sector, stage, province, deal type, with reasons; anonymous until they say they are interested) with "Send pitch" and a note; 4 replies (interested investors to accept or decline with a reason, pass reasons without names, questions and meeting requests waiting); 5 idea buyers (which ideas buyers can see, offers and their status).
- **Investor side.** A pitch sent by a team shows "The team sent you this pitch" with the note, is marked opened, and shows the "Venture Builder certified" badge with its check link. Accept/decline notifies the investor.
- **Demo.** New certified team "EcoBricks" (Nomsa Dube, community innovator, `innovator@`), mentor Thandi Energy Mentor (`mentor2@`), investors `investor2@` (fits 4/4), `investor3@` Ubuntu Seed Fund (interested, waiting for Nomsa's answer, with a question) and `investor4@` (said no), and an open licence offer from Bongani (`buyer@`) on Nomsa's paver press idea. Lima Water and Kasi Solar are let in as existing businesses.
- New tables/columns: `pitch_introductions`; `ventures.market_access_at`, `market_access_note`.

## S55 — Idea marketplace (client brief 28 Dec 2026)

- **Pure ideas are for sale again.** The S54 certificate gate stays for investors only. Ideas and prototypes are open to every adult in the ecosystem (innovators, mentors, investors, organisations, philanthropists), with badges: Prototype, Checked by HQ, Venture Builder, Featured.
- **Public marketplace** at `/idea-market` (also in the public menu): search, Ideas / Prototypes shelf, colour-coded categories with counts, featured row, teaser pages with the problem it solves. Never the seller's name or the full idea.
- **Idea Bank for buyers**: For you (matched on sectors, ideas or prototypes, deal types and budget, with reasons), Featured, all ideas, search and categories. Unlock banner shows unlocks left and, when fees are on, buy an extra unlock.
- **Sellers list in 3 steps** (category and shelf → describe, now with "the problem it solves" → check the buyer's view and save), then on the idea page: who owns it, the declaration (stored with its hash, time and IP), proof for a prototype, and the listing fee or who covers it. Once listed: buy a featured spot (7 or 30 days; at most 3 per category, HQ-set).
- **Fees** (HQ switch, off by default; amounts shown as covered while off): listing an idea / a prototype, extra unlock, featured 7 / 30 days, plus the existing success commission. Paid by invoice with the usual payment options; a paid invoice lists the idea, starts the featured spot or adds unlocks (`InvoicePaid` event). HQ covers the listing fee for a first listing, sellers aged 35 and under, and certified sellers (each switchable).
- **HQ** (Idea deals): fee settings, prototypes waiting for a check (open the proof, Checked / Ask for better proof), feature an idea free for 30 days, fees log.
- **Demo**: 10 more ideas across retail, education, water, energy, agriculture, health, environment, beauty and tourism from Zanele, Thabo (`seller@`), Lebo and Nomsa; 2 featured; one prototype checked, one waiting; Bongani's preferences give him matches.
- New: `ideas.problem/ownership/declaration/proof_*/listing_fee/fee_note/featured_until/views`, `idea_buyer_profiles.kinds/deals/budget_max/extra_unlocks`, `idea_unlocks.used_credit`, table `idea_fees`.

## S56 — Anyone can buy ideas, with three guards

- **Who can buy:** any adult member (idea buyers, investors, mentors, innovators, organisations, philanthropists). Browsing teasers stays open.
- **Verified first:** unlocking an idea (NDA) and making an offer need a Verified member (checked ID). Unverified buyers see "Get verified" linking to the Verified member steps.
- **Mentor conflict:** a mentor (current or past) of a team the seller belongs to must tick "I mentor this innovator" on the offer. The declaration is stored on the offer (`mentor_declared_at`), HQ admins and moderators are notified, and both sides see it on the negotiation page.
- **Buying for an organisation:** the offer has an optional organisation name (pre-filled from the buyer's preferences). It is stored on the offer and used in the deal agreement; blank means the buyer acts in their own name.
- Test fix: `MentorsForYouTest` now runs at 10:00 SAST, because emails wait during quiet hours and the test failed when run at night.

## S57 — Issues of 29 Dec 2026

1. **Quiz "Try again"** clears the answers and the marking so the learner answers afresh (it resent the same answers and showed "Saved."). Lesson completion no longer shows a generic "Saved." toast.
2. **Back to academy** after finishing a course: the last lesson always shows "Course complete" with the certificate (if any) and Back to academy, not only right after the final click.
3. **Date of birth**: the calendar and typed dates cannot be in the future or more than 100 years ago, with a clear message; the server already refused them.
4. **Offers below the asking price**: the minimum offer and counter-offer is now R100 (was R1 000).
5. **Money on the offer page**: price (the seller receives it in full), commission (+, paid by the buyer), and what the buyer pays in total.
6. **Accepting an offer** opens the agreement to sign straight away; the other side's message goes straight to the agreement too. Offer actions say what happened ("Counter-offer sent. … was told.").
7. **Escrow status explained**: after signing, three steps with who does each (buyer pays → HQ confirms the money arrived, status becomes "Paid and transferred" → HQ pays the seller) and which step is now.
8. **Mentor directory**: a team with a mentor sees "Your mentor" on that card and no Apply buttons; applied mentors show "Applied: waiting for a reply".
9. **Provider quotes**: "Send quote" confirms "Quote sent to <name>", the date is really optional, the message carries the quote note, and "My quotes" appears in the menu for anyone who asked for a quote (mentors and learners too).

## S58 Issues of 30 Dec

1. **Prototype in the workspace.** Journey steps on the Record tab now have "Add your prototype" for team members (level 3–5, what was built, people who tried it, optional photo/video link). It needs no registered venture: `prototype_evidence.team_id` (venture_id now nullable). The mentor is told and both sides then sign "Prototype complete", then "Moved to Venture Builder". The Investors & buyers checklist starts with "The team adds its working prototype" and its button goes straight to `record#journey`.
2. **Offer tiles.** Four equal tiles (label, hint, figure on one baseline); Status is a tile like the others.
3. **Idea payments in admin Escrow.** New "Idea Bank sales" section: sales waiting for the buyer's money ("Mark money received" → Paid and transferred) and payouts to the seller ("Mark seller paid"). Same action as Idea deals, now with a clear toast.
4. **Buyer says they paid.** "I have paid" on the signed offer (optional reference) tells HQ and the seller; only HQ marks the money received. Steps on the offer page show what is done, by whom, and what is next, also after the transfer.
5. **Step forms no longer skip the last step.** `FormSteps`: the Next and submit buttons are separate elements, so the click on Next can no longer submit the form ("Stage and place" was skipped). Applies to every step form.
6. **B-BBEE.** Each figure is a share of the whole company (0–100); black women and black youth cannot exceed black ownership. Explained on the form and checked as you type.
7. **Uploads.** Checked before sending (type, size, empty) with the message under the folder; the server refuses empty files and the same file twice in one venture. Each folder says what belongs in it.
8. **Who reviews a venture.** Submitting a venture opens a round in HQ's Due diligence queue (`ReviewQueue::open`, shared with pitch submission) and notifies moderators and admins. The button says "Send to HQ for review"; the message names HQ's due diligence team and the 7-day target; status reads "In review by HQ".
9. **Mentor and the venture.** The team registers the venture; the mentor's Investors & buyers tab says so and shows the venture's status once registered.

## S59 Minutes of 30 Dec: idea deal paperwork and HQ document checks

1. **Seller bank details.** Listing an idea for sale asks where HQ should pay the seller (name, bank, account, branch code, type). Stored encrypted in `seller_bank_accounts`; next time the form is filled in, with the account number masked (leave it empty to keep it). Copied onto the deal at signing (`idea_offers.seller_bank`); a seller without one is asked on the deal page. HQ sees the full number only at the payout step in Escrow.
2. **Buyer proof of payment.** "Send proof of payment" (file required, note optional) replaces "I have paid"; HQ and the seller are told. Buyer and HQ can open it.
3. **Transaction completed.** HQ uploads its receipt and taps "Transaction completed" (was "Mark money received"), in Escrow or Idea deals (shared `IdeaDealAction`). The idea passes to the buyer, and an invoice number (`GE-IDEA-000123`) and a certificate code are issued.
4. **Payout slip.** HQ uploads the slip with "Mark seller paid"; the seller sees it, the buyer does not.
5. **Invoice and completion certificate.** Made from the deal (FPDF, `IdeaDealPaperwork`), the same for buyer, seller and HQ: price paid to the seller plus Grassroots Enterprise's commission (VAT on the commission only, if registered). The certificate has a QR code to `/idea-deals/verify/{code}` (public, no names).
6. **Deal page "Paperwork".** Invoice, certificate, HQ receipt, payout slip and your proof, each for the people who may see it (`/idea-offers/{id}/files/{kind}`).
7. **HQ document checks.** The Due diligence workspace shows the registration (name, CIPC, founder, date) and every document: Verified, or New file needed with a reason (the founder is told and sees it on the Documents step). Ventures sent before S58 got a review round by migration.

## S60 Minutes of 30 Dec, point 9: Grow (after registration)

A **Grow** tab on every venture with five stages, each ticking itself off from what the venture has done (`VentureGrowth`):

1. **Pitching** (always open): pitch written, checked by the mentor, sent to HQ, approved. Links to Pitch and Review.
2. **Market access**: investor introductions, corporate challenges and pilots, supplier pack. Links to the existing pages.
3. **Incubation** (new): incubators are organisations with their own logins (HQ's own incubation is one more organisation). They open intakes (`/organisations/{slug}/incubation`), read each application with the venture passport and accept or decline with a reason; an accepted team joins the intake's cohort if one is linked. Ventures apply from Grow.
4. **Commercialisation** (new): monthly customers, sales and jobs (`venture_traction`, one row per month, replaced if reported again) with a small bar chart. Funding applications open only when HQ has verified all company documents.
5. **Referral support** (new): the venture asks HQ for help (bank, lawyer, accountant, IP, DFI, SETA, buyer); HQ's desk (`/admin/venture-referrals`) refers it to a partner with a contact; the founder says whether it helped.

Pitching comes first; the other four open together once HQ approves the venture (status Live). Demo: incubator@ (Lerato, Ubuntu Incubation Hub, open intake); Lima Water has three months of sales and a referral asked. Also: S59 PDFs left-aligned and the "·" fixed.

## S61 Township jobs story: challenges, sponsors, ambassadors and mentor matching

Story in three chapters for the roles not yet covered: a municipality running a challenge, a sponsor with a campus ambassador, and a support organisation managing mentors.

1. **Prize sponsor on a challenge.** The challenge form has "Prize sponsor (optional)", chosen from organisations already sponsoring (chapter rewards or a sponsor profile). The public challenge says "Prize sponsored by …" (`challenges.sponsor_organisation_id`).
2. **Ambassador share links.** The chapter page lists open challenges under "Share a challenge" with a WhatsApp button. The link `/r/{code}/c/{slug}` remembers the ambassador for 30 days and opens the challenge. Each entry from someone the ambassador brought in earns 15 points (`ChapterStats::POINTS['entry']`); the leaderboard shows entries.
3. **Sponsor reach.** The sponsor portal's "Challenges you sponsor" shows totals only: entries, people, how many came through campus chapters, per-chapter counts (groups under 5 shown as "under 5"), the shortlist count and, after the announcement, the winners. No names or contact details.
4. **Finalists matched with mentors.** After winners are announced, a support organisation's "Our mentors" page lists shortlisted and winning teams with no mentor. The admin picks one of their active, listed mentors with room; the mentorship starts, open requests close, and the team and mentor are told.

Demo: "Township jobs challenge" by Demo City Enterprise Office (corporate@), sponsored by Demo Department of Economic Development (sponsor@), judged by mentor2@, with three entries brought in by ambassador@: palesa@ (Kasi Jobs Board), thabang@ (Spaza Delivery Crew), nandi@ (Township Tutors). mentor2@ and mentor3@ mentor for Big Bank (partner@).

## S63 Colourful public website

Brand colours on the public pages (CSS `--color-brand-green #0b5f46`, `--color-brand-leaf #1fa971`, `--color-sun #f7b32b`, `--color-sky #2f80ed`, `--color-berry #d6336c`, `--color-ink #10233a`), shared pieces in `components/public/brand.tsx`:

1. **Home hero.** Green gradient, "investment" in sun yellow, a sun-yellow main button, and an illustration of founders around a solar prototype (to be swapped for real founder photos when the client sends them). One card shows a sample mentor sign-off; the other shows the real amount raised on the platform.
2. **Pattern band.** A row of small coloured triangles under the hero, under each page header and above the footer, tying every page together.
3. **Numbers.** The live figures sit in tiles with a coloured top edge. No trend lines, because there is no monthly history to draw them from yet.
4. **Five steps.** A colour-coded card per step (yellow, berry, sky, green, ink), each naming who does it (You, You + mentor, Team + mentor, Mentor + HQ, Investors).
5. **Impact and Startups.** The same green page header with the band; startups get a coloured cover in a brand colour (always the same colour for a venture) with their initials.

Also: the sponsor card says "Finalists" (shortlisted and winners together) instead of "Shortlisted". Fixed: a month typed as "2026-11" on the 31st was read as 1 December, because the parser borrowed today's day (`createFromFormat('!Y-m')` now starts at the 1st).

## S64 Mohit's issues of 31 Dec

1. Match badges show a percentage everywhere ("Match 75%").
2. Idea wizard step 3: the card preview no longer stretches over the Back / Save and continue buttons (`self-start`).
3. Legends sit inside their box on every form (global `legend { float: left; width: 100% }`), so "Where should HQ pay you when it sells?" no longer overlaps the bank fields.
4. Every file picker shows a styled "Choose file" button (global `::file-selector-button` style).
5. Escrow "409 Conflict": after Transaction completed, the same form stayed on screen for Mark seller paid but still sent the first step. The form now sends the step it shows and remounts per step; a stale page gets a plain message instead of an error page. (The space in the reference was not the cause.)
6. Admin → Escrow has **Completed idea sales**: invoice number, buyer → seller, amount paid, commission, date, the partner reference and links to the buyer's proof, HQ receipt, payout slip, invoice and certificate. The seller sees the payout slip on the deal page and was notified.
7. Venture setup: Stage, Sector and Province are required (marked *, checked on the server).
8. Documents: Company, Financial, Legal and Intellectual property each need a document before "Send to HQ for review" (Team optional). Each folder shows Required or Done, and the button lists what is still needed.
9. The venture did reach HQ (it was waiting under Due diligence). Staff who open My ventures or Verifications now see how many ventures wait and a link to Due diligence.

## S65 Testers' accounts are never wiped

The S62 automatic demo reset ran `migrate:fresh`, which deleted every account on the test server, including the accounts the tester registered and verified. It is removed: nothing resets the server by itself. `docker.sh demo-refresh` re-runs the demo seeder only (missing demo people and data come back, nobody is deleted). `docker.sh demo-reset` still wipes everything but now asks the person to type WIPE, and never runs from cron. Live test runs leave their records (they use unique names) instead of being cleaned up with a wipe.

## S66 Desktop fixes from Mohit's second pass

1. The S64 global legend rule is removed: in forms that lay their options out in a grid (idea wizard step 1, "What are you selling?") the legend became a grid cell and pushed the cards apart. Only the payout box on the idea page changed: its heading is now a plain heading inside the box.
2. Verification upload tiles: a long file name is cut short instead of pushing into the selfie box (`min-w-0`).
3. Staff see "Waiting for HQ review" on their Ventures page: each waiting venture as a card that opens its review.

Process: live checks now run at laptop width (1366) and phone width, in dark mode, and cover every screen a shared style touches, not only the screen named in the issue.

## S67 Menus that fold, and search that finds pages by everyday words

**Menu groups.** Main stays open. Every other group folds with a tap on its name; the group holding the current page always opens; the choice is remembered per role in the browser. By default the role's own groups are open and the long lists (Explore, Platform pages, Content, Platform, Account) are folded. A folded group shows how many items it holds and the sum of its counters, so nothing waiting is hidden. With the sidebar shrunk to icons, everything shows.

**Search (Ctrl K, or /).**
- Pages of every role the person holds; a page of another role says "as Mentor (switches role)" and switches first.
- Everyday words: "money" finds Escrow and Idea deals, "verify" finds Verifications and Verified member, "bank" finds the idea payout account, "dark" finds Appearance. Word endings are forgiven (verify / verified / verifications).
- Settings and help pages, recently opened pages and items (kept in the browser), matched words underlined.
- Items: ventures, mentors, courses, challenges, events, Idea Bank ideas (as before), plus the person's own ideas and teams, and for staff: people, organisations and ventures waiting for HQ review.
- Full screen on phones; keyboard hints on laptops.

## S68 Mohit's issues of 2 Jan

1. **Approved venture still "In review by HQ" (blocker).** When HQ approves a registered business that owes the listing package, the venture waits for the payment before investors see it (S6-C2). The founder's pages still said "In review by HQ". Now the status reads "Approved by HQ · pay the listing package", with a Pay the listing package button on the venture card and at the top of the venture page.
2. **Grow would not open.** Grow now opens once HQ approves, also while the listing package is unpaid. The Pitching stage shows "Approved by HQ" done and "Listing package paid, then shown to matched investors" as the next step.
3. **Cohort mobile numbers.** A number that is not a South African mobile number (10 digits from 06/07/08, or +27) is refused with a clear message while typing and on the server; a person needs a mobile number or an email. CSV uploads list the rows with a bad number.

## S69 Mohit's second list of 2 Jan

1. **"Not able to pay the listing package."** No payment method was switched on for the test server, so checkout said "Payments are not switched on yet". Bank transfer (EFT) is now switched on there (Admin → Billing → Payment methods; EFT needs no set-up): the founder chooses EFT, gets an invoice, uploads proof of payment; HQ confirms the invoice and the venture goes live. Checkout now tells staff where to switch a method on (and that Admin → Deals can waive a listing package), and tells founders HQ can switch on EFT or waive the fee.
2. **"No option to score from the mentor side."** Judges score once entries close. The judging page now says the exact closing time, that the organiser can close entries early ("Close entries and start judging" on Manage entries), and that the judge is notified when scoring opens. A judging page left open before entries close checks every 30 seconds and shows the scoring as soon as judging starts.
3. Paying again for the same plan (same person, organisation or venture, and discount) reopens the unpaid invoice instead of creating a second one.
4. The judging page of a finished challenge says judging is finished and the winners are announced (it said "Scoring opens when entries close").
