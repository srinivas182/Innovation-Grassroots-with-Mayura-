# Sprint 9 specification: Investor growth and integration

**Weeks 19–20 · 4 PRs.** End-to-end journey tests, AI copilot polish, investment clubs and the diaspora investor track. Review approved 8 Dec 2026 with the recommendations (★) and these decisions:

1. **Journey list:** no screen-by-screen document is in the repository, so the journeys come from the screen codes in the sprint plans (one journey per role).
2. **Live AI:** the copilot is added to the mentor, investor, organisation and staff dashboards. It runs on the fake driver until an Anthropic API key is set (`INTEGRATION_AI_DRIVER=anthropic`, `ANTHROPIC_API_KEY`).
3. **Club voting:** a proposal passes with a simple majority of votes cast, provided at least half the members voted.
4. **Currencies:** USD, GBP, EUR and AUD beside the rand, from a daily rate that administrators can override. Exchange-control guidance is a draft for review by an authorised dealer.

---

## All teams

### S9.1 · End-to-end journeys
- [x] ★ Playwright journeys for every role (learner, founder, mentor, investor, organisation admin, staff, idea buyer) against seeded demo data
- **Done when:** every journey passes on a desktop and a phone screen size, in CI

### S9.2 · AI copilot extensions and polish
- [x] Copilot briefing on the mentor, investor, organisation and staff dashboards
- [x] ★ Prompt and output review: staff see and edit every AI instruction (versioned, marked reviewed) and review recent outputs with approval and edit rates
- **Done when:** every AI output is labelled and editable before it is used

## Team C · Ventures & Investment

### S9-C1 · Investment clubs and syndicates
- [x] Clubs: members, pledges (contributions recorded, no money moves), proposals to back a listed venture, voting (decision 3)
- [x] Syndicate set-up behind a switch that stays off (Phase 2)
- **Done when:** pooled money movement stays off until legal review

### S9-C2 · Diaspora investor track
- [x] Non-resident onboarding: country of residence, tax residence, currency
- [x] ★ Multi-currency display everywhere an investor sees an amount; daily rates with an administrator override
- [x] Exchange-control guidance page; diaspora showcases chosen by staff
- **Done when:** amounts show in the investor's currency and rand
