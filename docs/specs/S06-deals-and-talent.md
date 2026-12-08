# Sprint 6 specification: Deals and talent

**Weeks 13–14 · 8 sub-sprints · 4 PRs (one per team).** Review approved 8 Dec 2026 with the recommendations (★) and these decisions:

1. **Commitments stay behind a switch, off by default.** Before investors can commit, a South African securities lawyer must confirm that commitments stay within the Companies Act rules for offers that are not made to the public. An administrator turns the switch on in the back office and records who gave the legal sign-off and when; the change is audited.
2. **Legal templates:** we write plain-English starting versions of the NDA, mentorship agreement, term sheet, shareholder agreement, IP assignment and commitment letter. Each is marked "Have a lawyer review this before use" until an administrator records a review. Administrators edit them in the back office; every change makes a new version, and signed documents keep the version they were signed on.
3. **WhatsApp connection:** directly to Meta's WhatsApp Cloud API. Meta must verify the business and approve each message template; the back office tracks each template's approval status. SMS stays on the test driver until an SMS provider is chosen.
4. **Event recordings:** links only (YouTube or Vimeo, unlisted). We do not host video.

Money never passes through the platform in Phase 1. Escrow with a licensed partner is Phase 2; the commitment screens show this.

---

## Team A · WhatsApp learning, templates and opt-outs (S6-A1 + S6-A2)

### S6-A1 · WhatsApp learning and mentor bot
- [x] Meta WhatsApp Cloud API driver: template and text messages; webhook with the verify-token handshake and `X-Hub-Signature-256` check
- [x] Incoming messages are matched to an account by verified mobile number; unknown numbers get a sign-up link
- [x] Commands: `LEARN` (continue, or choose a course by number), `NEXT`, quiz answers by number, `PROGRESS`, `HELP`; anything else gets the menu
- [x] ★ Lessons sent as text in parts of up to 1 000 characters (low data); video lessons send the summary and a link that says it uses data
- [x] Quizzes one question at a time, with the explanation after each answer; 70% completes the lesson, exactly as on the web, and the last lesson issues the certificate
- [x] Weekly check-in (Monday 10:00) to team members: the reply becomes the team's weekly update for that week
- [x] Opportunity alerts (daily 10:00): new Funding Hub programmes and pilot briefs that match the person's sectors and province, to people who chose WhatsApp for funding alerts
- **Done when:** a learner finishes a lesson entirely on WhatsApp

### S6-A2 · Message templates and opt-outs
- [x] Template register in the back office: name, Meta category, language, body, approval status (draft, submitted, approved, rejected, paused)
- [x] With the Meta driver, messages we start use approved templates only; otherwise the message goes by SMS instead and the log says why
- [x] ★ One guard on every WhatsApp and SMS send in the platform: opt-out check, template check and a delivery log
- [x] Opt-out by replying `STOP` (also `UNSUBSCRIBE`, `OPT OUT`) on WhatsApp or SMS, and `START` to opt back in; a confirmation is sent once
- [x] Email: an unsubscribe link in every notification email; settings show and change all three channels
- [x] ★ Opt-out stops every message on that channel except a one-time code the person has just asked for; safeguarding alerts still reach them in the app and by email
- [x] Delivery log: every message with its status (sent, delivered, read, failed, blocked) and reason; filters in the back office
- **Done when:** opt-out is respected on every channel

## Team B · Co-founders, jobs and learnerships (S6-B1 + S6-B2)

### S6-B1 · Co-founder matching
- [x] "Looking for a co-founder" profile: the role I am looking for, skills I offer, commitment (full or part time), idea or venture, sectors, province
- [x] ★ Suggestions scored by complementary skills, shared sectors and same province; filters by province and skills
- [x] ★ Only people who opted in and verified their mobile number see each other; contact details are shared only after both accept an introduction, which opens a conversation
- **Done when:** suggestions filter by province and skills

### S6-B2 · Jobs and learnerships
- [x] Ventures post internships, learnerships, part-time and full-time jobs: pay or stipend (required), province or remote, skills, closing date
- [x] Applications with a CV and a short note; stages: applied, shortlisted, interview, offered, hired, not selected
- [x] ★ A hire counts as a job created only when the venture and the person hired both confirm it; jobs created appear in impact figures and the cohort impact export
- **Done when:** hires count as jobs created

## Team C · Investor workspace, commitments and round close (S6-C1 + S6-C2)

### S6-C1 · Investor workspace and commitments
- [x] Workspace per pitch for the investor: questions to the founders (private, or shared with all investors in the pitch), meeting requests with Jitsi links, private notes, and the decision log (interested, invest, pass)
- [x] ★ Pass reasons reach the founders without the investor's name
- [x] Founders' investor page: interest, questions to answer, meeting requests
- [x] Commitments behind the switch (decision 1): amount, the commitment letter from the template, signed with a WhatsApp or SMS code; founders countersign; the investor can withdraw until the round closes; "Escrow: Phase 2" shown
- **Done when:** investor decisions (interested, invest, pass) are logged

### S6-C2 · Deal documents and round close
- [x] Listing package checkout: the listing fee is paid before a checked venture goes live; team projects (students) are free and administrators can waive it
- [x] Legal template library (decision 2) with versions and placeholders; documents generated per deal and signed in the app with a code
- [x] Round close: founders enter shares before the round and the price per share; the summary shows total committed, investors and the new cap table
- [x] ★ Staff check the close; a checked close records a verified result on the mentor's and investors' portfolios and in impact figures (ventures funded, money raised)
- **Done when:** closing a round records a verified result on mentor and investor portfolios

## Team D · Service providers and events (S6-D1 + S6-D2)

### S6-D1 · Service-provider marketplace
- [x] Provider registration: services, ★ South African specialisms (CIPC, SARS, IP, B-BBEE, bookkeeping, legal), provinces, price guide, professional body and membership number, proof document
- [x] Listing on the provider plan (billing); staff check credentials; the listing hides when the plan lapses
- [x] Profile with perks for platform founders
- [x] Two-tap quote request from a founder; provider leads inbox; quote with amount and validity; founder accepts
- [x] ★ Reviews only from founders whose quote was accepted
- **Done when:** founders can request a quote in two taps

### S6-D2 · Events and demo days
- [x] Events (demo day, workshop, webinar, meet-up) by staff and organisation admins: date, place or online, stream link, capacity, registration
- [x] Reminders a day and an hour before; attendance list
- [x] Demo days list the pitching ventures; after the event a recording link (decision 4) is attached
- **Done when:** the recording appears on the pitch page after the event

## Verification (9 Dec 2026)

Every item above was checked against the code on `main` (the sprint shipped without its ticks):

- S6-A: `LearningBot` (LEARN, NEXT, PROGRESS, HELP, quiz answers, parts of up to 1 000 characters, certificate on the last lesson), the Meta driver and `WebhookController` (verify-token handshake, `X-Hub-Signature-256`), unknown numbers get a sign-up link, Monday check-ins and daily opportunity alerts, the template register, approved templates or SMS, `GuardedMessaging` with opt-outs (STOP, UNSUBSCRIBE, OPT OUT, START), signed email unsubscribe links and the delivery log (`WhatsAppMessagingTest`).
- S6-B: co-founder profiles and suggestions by complementary skills, sector and province, contact only after an accepted introduction; jobs with required pay, applications and stages, and jobs created only when both sides confirm (`TalentTest`).
- S6-C: the investor workspace with questions, meetings, notes and the decision log, pass reasons without the investor's name, commitments behind the legal sign-off switch and signed by code, the versioned legal library, the listing fee (`ListingFee`, `DueDiligenceTest`), round close with the cap table and staff verification (`DealsTest`).
- S6-D: provider registration with South African specialisms and membership numbers, listings on the provider plan, two-tap quotes, reviews only after an accepted quote, events with capacity, reminders a day and an hour before, and recordings on the pitch page (`ProvidersAndEventsTest`).
