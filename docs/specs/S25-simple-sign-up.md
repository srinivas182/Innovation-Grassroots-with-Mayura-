# S25 Simple sign-up, industries, matched mentors and mentor approval

Client feedback of 21 December 2026: sign-up is hard to follow, roles feel unrelated, mentors and investors cannot say
which industries they cover, HQ needs gender and address figures, students should see matching mentors at once, and
a new mentor did not appear in HQ's approval queue.

Decision from the client: "keep the journey super simple and easy". Where a choice was open, the simplest option won.

## Part A — Industries run by HQ

- New `industries` table: `slug` (unique, stable), `name`, `active`, `sort`. Seeded with 32 common South African
  industries. The 14 existing sector slugs keep their slugs, so stored data still reads correctly.
- Staff › Industries (`/admin/industries`): add, rename, hide/show, reorder. Slugs never change once created; hidden
  industries stay readable on old records but are not offered for new choices.
- `Industries::slugs()` (active, cached) replaces the hard-coded `ProfileWizardController::SECTORS` everywhere it is
  used for choices and validation. `Industries::label()` and a shared `industryLabels` prop make every screen show the
  HQ name.
- `IndustryPicker` component: type to search, tick several, chips to remove, "popular" first. Used in sign-up, the
  mentor application, mentor profile and investor profile.

## Part B — Two-path sign-up

Step 1 asks one question: **Join as a person** or **Register an organisation**, then one role card.

| Path | Roles | Role step asks |
|---|---|---|
| Person | Student / Innovator | Student or community innovator (+ university), industries, help wanted from a mentor, idea in a sentence, optional organisation to join |
| Person | Mentor | Industries, how they can help, years of experience, optional organisation or service provider to join |
| Person | Investor | Industries, ticket size |
| Person | Idea buyer | Industries |
| Organisation | Support organisation, Corporate / Municipality, Service provider | Organisation name |

- One main role at sign-up; more roles can be added later in Settings (existing role request flow).
- Help wanted / help offered list (`Assistance::OPTIONS`): product testing, product building / prototyping, business
  development, market research, business model and planning, funding and investor readiness, marketing and sales,
  legal and compliance, finance and bookkeeping, technical / engineering, design and branding, operations and supply
  chain, leadership and personal growth.
- **About you** step: gender (Woman, Man, Non-binary, Another identity, Prefer not to say) and address.
  - Country: South Africa only, except investors, who may pick another country (S28; mentors were allowed abroad until then).
  - South Africa: province, then a searchable municipality list (all 213 metro and local municipalities, from the
    Municipal Demarcation Board codes); district and metro are filled in from the code. Street, suburb/town and postal
    code are typed. Other countries: region/state, city, postal code, street.
  - Mobile: South African numbers as before; investors outside South Africa may give an international
    number.
- Stored on `profiles`: `gender`, `country`, `province`, `municipality_code`, `district_code`, `city`, `suburb`,
  `street`, `postal_code`, `assistance_needed`, `idea_summary`. Gender also fills the demographics form.
- The profile wizard skips anything already answered at sign-up.
- HQ demographics report: gender falls back to the sign-up answer; new dimensions Country, Municipality (top 20,
  groups under 5 hidden) and two new groups, Investors and All members.
- Linking to an organisation: mentors pick from verified support organisations and service providers (a `requested`
  membership in `organisation_mentors`); students pick their university, college, incubator or hub (new
  `organisation_members`, status requested/active/declined). The organisation's admins get a notification and approve
  or decline under **Join requests** on the organisation's Mentors page.

## Part C — Matched mentors for students

- A student/innovator gets a solo team for their idea at sign-up ("<idea> team"), with their first industry and
  province, so one student has one idea.
- After sign-up (and on the dashboard), **Mentors for you** lists listed mentors ranked by the existing match score
  plus overlap between help wanted and help offered. Each card shows why it matches and an **Apply** button.
- One-click apply: the application text is written from the idea and the help wanted; the student can edit it.
- Up to 3 open applications. When one mentor accepts, the other applications close and those mentors are told
  (existing behaviour, kept). A student with a mentor sees no Apply buttons.
- The Foundation certificate no longer blocks applying: mentors see whether the applicant has it.

## Part D — Mentor approval

- A new mentor lands on **Finish your mentor application** after verifying their phone, with industries, help offered
  and experience already filled in from sign-up. The dashboard keeps a "finish your application" task until sent.
- HQ › Mentors shows two lists: **Waiting for review** (sent applications, as before) and **Signed up, not applied
  yet** (mentor accounts with no application, with the date they joined) so nobody is lost. Staff can send a reminder.

## Not changed

POPIA consent at sign-up, guardian consent for under-18s, race and disability (still optional, separate consent).
