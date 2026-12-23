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
