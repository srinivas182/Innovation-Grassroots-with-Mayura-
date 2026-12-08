# Sprint 7 specification: Portfolios and operations

**Weeks 15–16 · 8 sub-sprints · 4 PRs (one per team).** Milestone M2: the full investment flow works end to end. Review approved 8 Dec 2026 with the recommendations (★) and these decisions:

1. **Back-office design:** no separate design was supplied, so the operations dashboard uses the platform's current design system (tokens, cards, badges, tables).
2. **Referral rewards:** leaderboard points and badges only; no cash or airtime.
3. **Paid funding report:** R2 500 per quarterly edition, through billing; it goes on sale once the platform has at least 30 verified round closes. The free summary is always available.
4. **Gap alerts:** investors and the mentor are alerted when an actual result is more than 25% behind plan.

---

## Team A · Operations, moderation, settings, audit and POPIA (S7-A1 + S7-A2)

### S7-A1 · Operations dashboard and moderation
- [ ] Staff dashboard: key figures (people by role, new this week, listed ventures, money raised, revenue this month), pipeline (ventures by status, reviews by stage)
- [ ] ★ One "needs attention" list across every queue, overdue first and safeguarding before everything else
- [ ] Queues with targets: count, oldest item, target, overdue (cases, due diligence, identity checks, provider checks, round checks, payment proofs, moderation)
- [ ] Content moderation queue: people report reviews, questions, job posts, events, co-founder profiles and mentor outcomes; staff dismiss or remove; the owner is told
- **Done when:** the dashboard follows the platform design system (decision 1)

### S7-A2 · Settings, audit and POPIA requests
- [ ] Module switches (learning, mentorship, investing, challenges, pilots, jobs, co-founders, providers, events, WhatsApp bot): a switched-off module is hidden and its pages say so
- [ ] Links to the template registers (WhatsApp, legal)
- [ ] ★ Audit log: searchable and exportable; entries cannot be changed or deleted
- [ ] POPIA requests: access, correction and deletion, each with a 30-day deadline; ★ administrators alerted 3 days before; closing records what was done
- **Done when:** every request is closed within its legal deadline (the dashboard shows the on-time rate)

## Team B · Campus chapters, hubs and advisor agreements (S7-B1 + S7-B2)

### S7-B1 · Campus chapters
- [ ] Chapters as a partner type: chapter admin, ambassadors, chapter events
- [ ] Referral links per ambassador; sign-ups through a link are credited to the ambassador and the chapter
- [ ] Leaderboard with points and badges (decision 2): verified sign-ups, courses completed, event attendance
- **Done when:** the institution sees a participation report (page and CSV)

### S7-B2 · Community hubs and advisor agreements
- [ ] Hubs as a partner type; hub staff start an assisted sign-up (name, mobile, province, role)
- [ ] ★ The person sets their own password from a WhatsApp or SMS link that expires in 72 hours
- [ ] Optional advisor agreement between a mentor and a venture, signed in the app; advisory shares create a conflict declaration, so that mentor cannot approve that venture's pitch
- **Done when:** hub staff never see or store passwords

## Team C · Portfolio and post-investment (S7-C1 + S7-C2)

### S7-C1 · Portfolio, monthly updates, cap table and plan versus actual
- [ ] Monthly update for funded ventures: revenue, customers, jobs, cash, highlights and asks; ★ due by the 10th; streaks; reminders, then late alerts to investors and the mentor
- [ ] Portfolio page per investment for the investor: updates, plan versus actual, documents, cap-table position
- [ ] Cap table page for founders, from the closed rounds
- [ ] Plan after funding per month and metric; actuals from monthly updates
- **Done when:** gaps of more than 25% between plan and actual alert investors and the mentor (decision 4)

### S7-C2 · Investor goals, public portfolio and exits
- [ ] Investor goals: investments per year, amount, focus sectors, with progress
- [ ] Public portfolio: projects always shown when public; amounts and stake sizes only if the investor chooses
- [ ] Exits: founders record the exit; staff check it; checked exits show on portfolios
- [ ] ★ Alumni invitation: founders of exited ventures are invited to mentor and to invest
- **Done when:** projects invested in are public; amounts only if the investor chooses

## Team D · Founder stories and the SA Startup Funding Report (S7-D1 + S7-D2)

### S7-D1 · Founder stories and content hub
- [ ] Stories, podcast episodes and articles, written in the back office and linked to ventures and people
- [ ] ★ Public venture page for live ventures (no confidential pitch content)
- [ ] SEO and answer-engine optimisation: Article or PodcastEpisode and FAQ structured data, sitemap
- **Done when:** each story links to the live venture page

### S7-D2 · SA Startup Funding Report
- [ ] Report builder per quarter from anonymised platform data: rounds, money raised, by province, sector and stage; jobs and pilots
- [ ] ★ No group smaller than 5 ventures in any chart; smaller groups are merged into "Other"
- [ ] Free public summary; premium edition with every breakdown and a CSV (decision 3)
- **Done when:** no personal data in any chart
