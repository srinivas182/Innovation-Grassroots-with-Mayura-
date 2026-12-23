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
