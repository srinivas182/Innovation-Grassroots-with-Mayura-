# Sprint 1 specification: First screens

**Weeks 3–4 · 8 sub-sprints · 4 PRs (one per team, each combining its two related sub-sprints)**

Every team ships its first working screens on the Sprint 0 foundation. Market-leader improvements approved on 7 Dec 2026 are marked ★.

---

## Team A · Identity (S1-A1 + S1-A2)

### S1-A1 · Sign-up, one-time codes and roles (SH-02, SH-03)

**Sign-up (SH-02)**
- Fields: full name, email, South African mobile number (accepts `082…`, `+27 82…`; stored as `+2782…`), date of birth, password (8+ characters), one or more roles, optional invitation code.
- Roles offered: the eight self-service roles (student, founder, mentor, investor, idea buyer, organisation, corporate/municipality, service provider). Staff and supporting roles are never self-selected.
- ★ Under-18s: the account is created with status `pending_guardian` and roles saved, but cannot use the platform until a guardian consents (guardian flow in S2-A2). The sign-up page tells them a guardian will be asked.
- Acceptance of terms and privacy notice is recorded (full POPIA consent screen comes in S2-A2).

**Verify mobile (SH-03)**
- ★ A six-digit code is sent by WhatsApp (default) or SMS (user's choice) through the S0.4 adapters.
- Codes are stored hashed, expire after 10 minutes, allow 5 attempts, and can be resent after 60 seconds.
- Until the mobile number is verified, the person only sees the verify screen.

**Two-step login**
- ★ Required for investors, mentors, organisation and corporate admins, moderators and admins: after the password, a code is sent to the verified mobile number.
- Other roles can switch it on in settings. (Authenticator-app support is a later addition.)

### S1-A2 · Profile wizard and account settings (SH-04, SH-09)

**Profile wizard (SH-04)**
- Step 1 (everyone): headline, short bio, province, languages.
- Step 2 (role-specific): students and founders: interests and skills; mentors: expertise and sectors; investors: sectors of interest (full preferences in S3-C1); organisations: organisation type and name (full set-up in S3-D1).
- Each step saves on its own; the wizard can be left and resumed. A progress bar shows steps done.

**Account settings (SH-09)**
- Role switcher: choose which role's dashboard to see; held roles only.
- Security: password (existing), two-step login on/off (locked on where required), signed-in devices with "sign out other devices".
- Privacy: download my data (JSON of the person's own records, POPIA right of access).
- Billing: placeholder until S5-A1.
- Every settings change is written to the audit log.

**Dashboard next step**: the dashboard shows one next-step card (verify mobile → complete profile → role's first action).

---

## Team B · Learning (S1-B1 + S1-B2)

### S1-B1 · Learning Academy catalogue and lesson player (ST-01, ST-02, ST-03)

- Data: courses (track `foundation` or `elective`, level, language, minutes, published), lessons (ordered; text, video or quiz), quiz questions (options, correct answer, explanation), enrolments, lesson progress.
- **Learner home (ST-01)**: next-step card ("Continue lesson 3 of Foundation"), course progress.
- **Catalogue (ST-02)**: foundation track first and marked "Required to apply to a mentor"; filters by level and language; low-data flag per course.
- **Lesson player (ST-03)**: text and video lessons; quizzes with instant feedback and explanation; mark complete; next lesson.
- ★ **Low-data mode** (user setting): video is replaced by its text summary and no video loads.
- **Course builder** (moderators and admins): create courses, add and order lessons, add quiz questions, publish.

### S1-B2 · Certificates and South African starter tracks (ST-04)

- Completing every lesson of a course issues a certificate with a unique verification code.
- **Certificate (ST-04)**: shown in the learner's profile; anyone can verify it at `/certificates/<code>` (name, course, date only).
- ★ Foundation track structure seeded: Starting a business in South Africa · Customers and pricing · Registering with CIPC and SARS · CSD and B-BBEE basics · Grants and funding · Pitching. Lesson text is placeholder marked for client content.
- ★ A helper (`hasFoundationCertificate`) is ready for the mentor application gate in S3-B2.

---

## Team C · Ventures (S1-C1 + S1-C2)

### S1-C1 · Venture model and founder registration (FO-01, FO-02)

- Venture gains: kind (`team_project` or `market_ready`), tagline, description, legal company name, CIPC registration number (format `YYYY/NNNNNN/NN`), founded date, website.
- Directors and shareholders: name, role, shareholding %, optional link to a platform user; shareholding may not exceed 100%.
- **Founder home (FO-01)**: the founder's ventures with status (draft, in review, live, closed).
- **Register venture (FO-02)**: three steps (company details, people, documents). Founders (role `founder`) can create market-ready ventures; a team lead can register a team project.
- Only the venture's founders can edit it (policy).

### S1-C2 · Secure document storage

- Files stored on a private disk under random names; database keeps owner, folder, original name, size, type and SHA-256 checksum.
- Allowed: PDF, Word, Excel, PowerPoint, PNG, JPG, up to 20 MB.
- Downloads only through the app after a permission check; links are signed and expire after 5 minutes.
- Watermarking hook (no-op now) for data-room downloads in S5-C2.
- Data-room folders created for every venture: Company, Financial, Legal, Intellectual property, Team.

---

## Team D · Public site (S1-D1 + S1-D2)

### S1-D1 · Public website (SH-01)

- Landing page built from the approved design: hero with workspace preview, impact strip, five steps, roles, investors, built for South Africa, pricing, sign-up call to action, footer; works from 360px.
- ★ SEO and answer-engine optimisation: page title and description, Open Graph tags, canonical URL, JSON-LD (`Organization`, `WebSite`, `FAQPage`), a visible FAQ written as direct answers, `robots.txt` and `sitemap.xml`.
- ★ Low-data: no large images on the landing page (illustrations are built in HTML/CSS), self-hosted fonts.

### S1-D2 · Public impact dashboard, first version (SH-10)

- `/impact`: vetted mentors, teams being guided, projects funded, investment raised (R), jobs created, exits.
- Filters by province and sector (applied to venture-based figures).
- ★ Totals only, never names or personal data; numbers cached for 10 minutes; zeros shown honestly at launch.
- The landing page impact strip uses the same figures.

---

## Market-leader improvements in this sprint (approved)

| ★ Improvement | Fixes |
|---|---|
| Verify identity only when a role needs it; learners start in minutes | OurCrowd's accredited-only gate |
| WhatsApp and SMS one-time codes | Desktop-first onboarding of US platforms |
| Guardian consent built into sign-up | No youth flows at Wefunder, Republic, MentorCruise |
| South African course tracks, low-data mode | YC Startup School's US-centric, data-heavy content |
| Certificate gates mentor applications | MicroMentor's inconsistent engagement |
| SEO + answer-engine pages, honest public totals | Lagging, opaque funding reports |

## Out of scope for Sprint 1

Identity document checks (S2-A1), full consent screen and guardian flow (S2-A2), photo uploads in profiles (after storage, S2), investor preferences (S3-C1), organisation set-up (S3-D1).
