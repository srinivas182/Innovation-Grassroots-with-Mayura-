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
- [ ] Meta WhatsApp Cloud API driver: template and text messages; webhook with the verify-token handshake and `X-Hub-Signature-256` check
- [ ] Incoming messages are matched to an account by verified mobile number; unknown numbers get a sign-up link
- [ ] Commands: `LEARN` (continue, or choose a course by number), `NEXT`, quiz answers by number, `PROGRESS`, `HELP`; anything else gets the menu
- [ ] ★ Lessons sent as text in parts of up to 1 000 characters (low data); video lessons send the summary and a link that says it uses data
- [ ] Quizzes one question at a time, with the explanation after each answer; 70% completes the lesson, exactly as on the web, and the last lesson issues the certificate
- [ ] Weekly check-in (Monday 10:00) to team members: the reply becomes the team's weekly update for that week
- [ ] Opportunity alerts (daily 10:00): new Funding Hub programmes and pilot briefs that match the person's sectors and province, to people who chose WhatsApp for funding alerts
- **Done when:** a learner finishes a lesson entirely on WhatsApp

### S6-A2 · Message templates and opt-outs
- [ ] Template register in the back office: name, Meta category, language, body, approval status (draft, submitted, approved, rejected, paused)
- [ ] With the Meta driver, messages we start use approved templates only; otherwise the message goes by SMS instead and the log says why
- [ ] ★ One guard on every WhatsApp and SMS send in the platform: opt-out check, template check and a delivery log
- [ ] Opt-out by replying `STOP` (also `UNSUBSCRIBE`, `OPT OUT`) on WhatsApp or SMS, and `START` to opt back in; a confirmation is sent once
- [ ] Email: an unsubscribe link in every notification email; settings show and change all three channels
- [ ] ★ Opt-out stops every message on that channel except a one-time code the person has just asked for; safeguarding alerts still reach them in the app and by email
- [ ] Delivery log: every message with its status (sent, delivered, read, failed, blocked) and reason; filters in the back office
- **Done when:** opt-out is respected on every channel

## Team B · Co-founders, jobs and learnerships (S6-B1 + S6-B2)

### S6-B1 · Co-founder matching
- [ ] "Looking for a co-founder" profile: the role I am looking for, skills I offer, commitment (full or part time), idea or venture, sectors, province
- [ ] ★ Suggestions scored by complementary skills, shared sectors and same province; filters by province and skills
- [ ] ★ Only people who opted in and verified their mobile number see each other; contact details are shared only after both accept an introduction, which opens a conversation
- **Done when:** suggestions filter by province and skills

### S6-B2 · Jobs and learnerships
- [ ] Ventures post internships, learnerships, part-time and full-time jobs: pay or stipend (required), province or remote, skills, closing date
- [ ] Applications with a CV and a short note; stages: applied, shortlisted, interview, offered, hired, not selected
- [ ] ★ A hire counts as a job created only when the venture and the person hired both confirm it; jobs created appear in impact figures and the cohort impact export
- **Done when:** hires count as jobs created

## Team C · Investor workspace, commitments and round close (S6-C1 + S6-C2)

### S6-C1 · Investor workspace and commitments
- [ ] Workspace per pitch for the investor: questions to the founders (private, or shared with all investors in the pitch), meeting requests with Jitsi links, private notes, and the decision log (interested, invest, pass)
- [ ] ★ Pass reasons reach the founders without the investor's name
- [ ] Founders' investor page: interest, questions to answer, meeting requests
- [ ] Commitments behind the switch (decision 1): amount, the commitment letter from the template, signed with a WhatsApp or SMS code; founders countersign; the investor can withdraw until the round closes; "Escrow: Phase 2" shown
- **Done when:** investor decisions (interested, invest, pass) are logged

### S6-C2 · Deal documents and round close
- [ ] Listing package checkout: the listing fee is paid before a checked venture goes live; team projects (students) are free and administrators can waive it
- [ ] Legal template library (decision 2) with versions and placeholders; documents generated per deal and signed in the app with a code
- [ ] Round close: founders enter shares before the round and the price per share; the summary shows total committed, investors and the new cap table
- [ ] ★ Staff check the close; a checked close records a verified result on the mentor's and investors' portfolios and in impact figures (ventures funded, money raised)
- **Done when:** closing a round records a verified result on mentor and investor portfolios

## Team D · Service providers and events (S6-D1 + S6-D2)

### S6-D1 · Service-provider marketplace
- [ ] Provider registration: services, ★ South African specialisms (CIPC, SARS, IP, B-BBEE, bookkeeping, legal), provinces, price guide, professional body and membership number, proof document
- [ ] Listing on the provider plan (billing); staff check credentials; the listing hides when the plan lapses
- [ ] Profile with perks for platform founders
- [ ] Two-tap quote request from a founder; provider leads inbox; quote with amount and validity; founder accepts
- [ ] ★ Reviews only from founders whose quote was accepted
- **Done when:** founders can request a quote in two taps

### S6-D2 · Events and demo days
- [ ] Events (demo day, workshop, webinar, meet-up) by staff and organisation admins: date, place or online, stream link, capacity, registration
- [ ] Reminders a day and an hour before; attendance list
- [ ] Demo days list the pitching ventures; after the event a recording link (decision 4) is attached
- **Done when:** the recording appears on the pitch page after the event
