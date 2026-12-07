# Sprint 4 specification: Workspaces and checks

**Weeks 9–10 · 8 sub-sprints · 4 PRs (one per team).** Review approved 7 Dec 2026 with the recommendations (★) and three decisions:

1. **AI:** Claude via the Anthropic API behind the existing `AiDriver` contract; tests use the fake driver; a live key is needed before launch. Every AI output stays a draft until a person edits or confirms it.
2. **Meetings:** mentors paste their own Google Meet, Zoom or Teams link; if they don't, a free Jitsi link is created.
3. **Challenge prizes** are paid by the corporate directly. The platform never holds money.

---

## Team A · Governance (S4-A1 + S4-A2)

### S4-A1 · Governance and conflict engine (PT-07)
- Conflict-of-interest declarations for mentors and staff: a venture, team, organisation or person, the relationship (family, financial interest, employment, mentor, other) and details. People can add and withdraw declarations; history is kept.
- `ConflictCheck` service used by reviews: a person is conflicted with a venture if they declared it or its team, are a team member, created it, or mentor the team.
- One case queue for staff: safeguarding cases, disputes and POPIA requests.
  - Anyone can raise a dispute (mentor conduct, team disagreement, investor, payment, other) and see its status.
  - ★ Target times: safeguarding 24 hours, POPIA 30 days, disputes 72 hours. Overdue cases are flagged.
  - Staff can assign a case to themselves, add notes, escalate (administrators are alerted urgently), resolve or dismiss.
  - **Safeguarding cases always appear first**, under-18 cases first among them.
  - ★ An hourly job escalates overdue cases once and alerts administrators.
- ★ POPIA requests: a person asks for a copy of their data or for deletion. A copy is prepared as a downloadable file when staff complete the request; deletion anonymises the account. Both are audited.

### S4-A2 · Users, roles and permissions (PT-08)
- Administrators search users by name, email or mobile; filter by role and status.
- Edit roles, suspend (with a reason) and restore. Administrators cannot suspend themselves or remove their own admin role.
- ★ Giving someone the administrator role needs a second administrator to approve.
- **Every change is written to the audit log**, with before and after values; a user's page shows their recent audit history.

## Team B · Team workspace (S4-B1 + S4-B2)

### S4-B1 · Workspace overview and meetings (ST-10, ST-12, ME-08, ME-09)
- Workspace for a team with an active mentorship, seen by members and the mentor.
- Overview: readiness score (from the team's venture), next meeting, engagement (sessions, questions answered and updates in the last 30 days), latest session summary, goals and open actions.
- Booking from the mentor's availability: the next 14 days of morning (09:00), afternoon (14:00) and evening (18:00) slots, minus booked times. 30, 45 or 60 minutes.
- Video link: the mentor's own link if given, otherwise a Jitsi link.
- Cancel and mark completed. Mentor calendar of all sessions.
- **WhatsApp reminders 24 hours and 1 hour before**, to the mentor and every team member (job every five minutes, each reminder sent once).

### S4-B2 · Session log, Q&A and feedback (ST-13–15, ME-10–12)
- Session log written by the mentor: notes, summary, and action items with owner and due date.
- ★ AI session summary draft from the notes; the mentor edits or confirms before it is saved.
- **Open actions from earlier sessions appear in the next session's agenda**, and stay until done.
- Questions and answers: team members ask; the mentor's queue shows unanswered questions from all their teams, oldest first.
- Feedback on files and goals; private file library (PDF, images, office documents, up to 10 MB).
- ★ Weekly update (wins, blockers, asks) from the team, confirmed by the mentor.
- ★ Goal templates per venture stage (idea, prototype, pilot, raise); at most three open goals per team.
- ★ When a goal turns "at risk", the team gets one WhatsApp nudge (daily job).

## Team C · Due diligence and AI copilot (S4-C1 + S4-C2)

### S4-C1 · Due-diligence queue and workspace (PT-04, PT-05)
- A founder submits a ready pitch for review. The venture moves to "In review".
- Queue for staff: waiting time, assignee, ★ 7-day target with a daily alert for late reviews.
- Workspace: checklist by area (company and legal, team, market, product, traction, financials, deal terms, risk and compliance); each item pass, concern or fail with a note. Risk grade A–E. Investment thesis editor.
- ★ AI first draft of the thesis from the pitch; the reviewer edits or confirms.
- Decisions: approve and list (venture goes live), return with feedback, reject (with reason).
- ★ Returns need at least one item marked concern or fail; the founder sees item-by-item feedback and the team's mentor is told.
- **A conflicted moderator cannot approve** (or decide at all) and sees why.

### S4-C2 · AI copilot and review status (FO-05, FO-07, FO-08)
- AI copilot for founders: draft any pitch section, a one-page business plan, or a simple 12-month forecast (the numbers are calculated; the AI writes the explanation).
- **AI output always needs a human edit or confirm**: drafts sit in a list; the founder edits, then accepts (applied to the pitch section) or discards.
- Review status: timeline from draft to decision, item feedback, and questions to the reviewer.
- Live listing preview: the pitch as investors will see it.
- Anthropic driver for `AiDriver` (Messages API), selected with `INTEGRATION_AI_DRIVER=anthropic` and `ANTHROPIC_API_KEY`.

## Team D · Corporate and municipal challenges (S4-D1 + S4-D2)

### S4-D1 · Corporate challenges (CO-01–03)
- Corporates and municipalities register as organisations (S3-D1) and get a Challenges section.
- Challenge brief: title, summary, full brief, sector, prize (description and value, paid by the corporate), judging criteria with weights, open and close dates, optional NDA, winner pathways.
- **Challenge publishes to the public site** (`/challenges`, `/challenges/{slug}`) with SEO/AEO metadata and in the sitemap, once the organisation is verified.

### S4-D2 · Judging and winners (CO-04, CO-05)
- Students and teams submit while the challenge is open. ★ Each submission is time-stamped with a fingerprint (SHA-256) of its content.
- ★ If the challenge has an NDA, judges and organisation admins accept it before seeing submissions.
- Judging panel added by email; each judge scores each criterion 1–10 with a comment. ★ Judges don't see each other's scores.
- **Scores from several judges are averaged (weighted by criteria) and visible to the corporate**, with the number of judges.
- Shortlist and winners. ★ Each winner is routed to a pathway: mentoring, pilot, investor showroom or Idea Bank, and told the next step.
- ★ CSV export of submissions and results for ESD and B-BBEE reporting.
