# Sprint 21: role home pages, app frame and integrations

Approved 14 December 2026 after the design previews (investor, founder and mentor homes, and Admin → Integrations).

## Why

Testers said every role's dashboard looked plain: a heading, white cards and a form. Leaders' products feel like a
cockpit for the job each person does. Sprint 21 gives every role that, using one frame and one home layout.

## What the leaders do, and where they fall short

| Area | Leaders | What we adopt | Where they fall short (our fix) |
|---|---|---|---|
| Investors | OurCrowd, AngelList, Republic | Portfolio value chart, deal cards with cover, tags and progress, filter chips | Cluttered; no mentor or prototype evidence on the card (we show the approving mentor and the passport line) |
| Founders | Gust, Carta | Raise summary, next steps | Built for accountants; beginners get lost (we show a 7-step journey from idea to funded and one next step) |
| Mentors | MentorCruise, ADPList | Week's sessions, requests, ratings | No outcomes (we show prototypes, pilots and money raised by the mentor's teams) |
| Learners | Coursera, Duolingo | Streak, continue where you left off, progress rings | Learning stops at the certificate (we show the path learner → idea → team → mentor → venture) |
| Organisations, corporates | F6S, Salesforce-style | Figure tiles, charts, exports | Heavy set-up, generic screens (we show only what each organisation runs: cohorts or challenges, pilots and ESD) |
| Staff | Stripe, Linear | Dense calm layout, command bar, status colours | — (queue in order: safeguarding first) |

## S21.1 App frame (every role)

- **Sidebar:** grouped by role ("Invest", "Invest together", "Account"; "Mentoring", "My practice"…), icons, red counters
  for things waiting (mentor requests, commitments to sign, your turn on an idea deal, provider leads, staff queues),
  then an "Explore" group for the rest of the platform. Module switches still hide items.
- **Viewing as:** a role switcher at the top of the sidebar for people with several roles (saves `active_role`), with
  "Add a role".
- **Top bar:** search (Ctrl K / ⌘K) over menu pages instantly, then ventures, mentors, courses, challenges, events and
  Idea Bank teasers from `GET /search`. Only things the person may open: listed pitches for investors, own ventures
  for everyone, never the full text of an idea.
- **Phones:** the tab bar shows the first five items of the role's menu.
- Server: `NavContext` (shared as `nav`) gives the role, the roles held, counters, and the venture, organisation or
  chapter the links point to. It never breaks a page: errors are reported and the menu shows without counters.

## S21.2 and S21.3 Home pages

`/dashboard` shows the home for the role being viewed. One layout, filled by the server (`App\Modules\Identity\Home`):

- a dark hero with a greeting (or the venture/organisation), badges and actions, and the **one next step**;
- four figure tiles with trend lines, progress or a status chip;
- rows of panels: area chart, donut, deal cards, journey, raise ring, funnel, task list, sessions week,
  requests with match score, team health table, impact stats, course progress, leaderboard, lists;
- "Needs your attention" and "Recent activity" (the person's notifications).

Account steps come first: until the profile is complete or the identity check is done, the next step says so.

| Role | Figures | Panels |
|---|---|---|
| Investor | Portfolio value, invested this year vs goal, deals followed, founder updates on time | Portfolio value over time; where the money is (with a hint when focus sectors have no money yet); matching deals; commitments to sign, new updates, answered questions |
| Founder | Revenue with change, customers, jobs, cash | 7-step journey; raise ring; investor interest funnel; getting investor-ready tasks; support team (mentor, providers, pilots) |
| Mentor | Teams vs capacity, hours this quarter, rating, pitches to approve | This week; requests with match score; team health; impact |
| Learner | Streak, lessons this week, courses in progress, certificates | Learner → founder path; my courses and suggestions; challenges and events |
| Idea buyer | Unlocks left, NDAs, negotiations, ideas acquired | Ideas in your sectors; my deals; open challenges |
| Support organisation | Participants vs licence, teams with a mentor, certified, mentors (with 21-day alert) | People joined; participants by status; cohorts; events |
| Corporate / municipality | ESD spend, open challenges, pilots running, pilots completed | ESD spend over time and by element; challenges; pilots and milestones to sign off |
| Service provider | New leads, work won, win rate, rating | Work won over time; pipeline; leads; reviews |
| Parent / guardian | Children linked, lessons, certificates, mentoring | Each child: consent, courses, certificates, team |
| Campus ambassador | Points, sign-ups, courses, events | Chapter leaderboard (you highlighted); chapter events; copy my link |
| Admin / moderator | People, listed ventures, raised, open items | People over time; people by role; queues; the queue in order |

Charts are plain SVG (no chart library), light and dark mode use tone variables, every progress bar has a name for
screen readers, and every home passes the axe WCAG 2.1 AA checks on desktop and phone with no sideways scroll.

## Demo data

`DemoShowcaseSeeder::homeDemo()` adds history so the homes tell a story without changing what the role test packs
start from: monthly updates for Lima Water and Kasi Solar, past and booked mentoring sessions, ratings and goals, a
learning streak, an answered investor question and a few notifications.

## S21.4 Admin → Integrations

Separate PR: configure, test and switch Brevo email, payment gateways, AI and messaging from the back office.

## Tests

`tests/Feature/Identity/RoleHomeTest.php`: every role gets a home with no data; a stale saved role falls back to one
the person holds; demo homes for investor, mentor, founder and admin; switching role changes the home; search returns
only what the person may open. E2E journeys run the axe checks on the new home.

## S21.4 Admin → Integrations

One page at `/admin/integrations` (Platform menu) to set up, switch on and test every outside service:

| Group | Services | Test |
|---|---|---|
| Email | Brevo (API), SMTP | Checks the key, then sends one real email |
| Payments | PayFast, Peach, Paystack, Ozow, EFT (existing billing methods, sandbox or live) | PayFast ping, Paystack balance, others on first sandbox payment |
| AI | Anthropic Claude (key, model, monthly cap) | One short message |
| Messaging | WhatsApp Cloud API | `hello_world` template to the admin's mobile |
| Sign-in | Google, Facebook | Checks the ID and secret are present |
| Video | Jitsi | Server answers |

- Keys are stored with Laravel encryption (`integration_settings.credentials`) and never sent back to the browser: the form shows `••••1234`, and leaving it untouched keeps the saved key.
- Saved settings override `.env` at boot (`Overrides::apply`, cached until the next save). Nothing saved means the server's settings file still applies, so the test server keeps its fake drivers.
- Every test is logged (`integration_tests`) and shown in the health log; failures are explained in plain words (bad key, refused, unreachable, provider down).
- The Domain tab checks SPF, DKIM and DMARC for the sender domain.
- The AI monthly cap stops new AI calls once the month's count is reached.
- Audit entries record which integration changed and whether it is on, never the keys.
