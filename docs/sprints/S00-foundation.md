# Sprint 0: Foundation

**Weeks 1–2** · Set up everything the build needs so four teams can work in parallel from Sprint 1.

Each sub-sprint is one pull request with one full CI run (see the delivery plan). Before a sub-sprint starts, its detailed specification and the market-leader recommendations below are approved.

## All teams

### S0.1 · Repository, CI and environments

**Tasks**

- [ ] Laravel (latest stable) + React with Inertia and TypeScript skeleton
- [ ] Efficient CI: lint and static analysis on draft PRs; full tests once when ready; superseded runs cancelled; docs-only changes skip tests
- [ ] Development, staging and production environments
- [ ] Coding standards, PR template, branch rules

**Done when**

- [ ] CI completes in under 10 minutes
- [ ] Fresh clone installs and runs with one command

**Market leaders: Back office, governance & billing**

| Leader | What they do | Where they fall short |
|---|---|---|
| Crowdfunding platforms | Internal compliance and moderation tools. | Wefunder was fined over how investor funds were handled, showing the cost of weak controls. |

*Parity (we match):* Admin, moderation, billing.

*Our improvements (fixing their weaknesses):*

- Queues with target times, safeguarding cases first
- Full audit trail and POPIA request handling
- Money never held by the platform; licensed partner and escrow in Phase 2

---

### S0.2 · Architecture and data model

**Tasks**

- [ ] Modular monolith: one domain module per area (Identity, Learning, Mentorship, Ventures, Investing, Ecosystem, Platform)
- [ ] Core schema v1 and migrations: users, roles, organisations, teams, ventures
- [ ] Queue, cache and file-storage services
- [ ] Feature flags per module

**Done when**

- [ ] Architecture decision records written
- [ ] Migrations run up and down cleanly

**Market leaders: Back office, governance & billing**

| Leader | What they do | Where they fall short |
|---|---|---|
| Crowdfunding platforms | Internal compliance and moderation tools. | Wefunder was fined over how investor funds were handled, showing the cost of weak controls. |

*Parity (we match):* Admin, moderation, billing.

*Our improvements (fixing their weaknesses):*

- Queues with target times, safeguarding cases first
- Full audit trail and POPIA request handling
- Money never held by the platform; licensed partner and escrow in Phase 2

---

### S0.3 · Design system and UI kit

**Tasks**

- [ ] Tokens from the approved mock-ups: colours, type (Inter, Space Grotesk), spacing, radius
- [ ] React components: buttons, inputs, cards, tables, badges, progress bars, tabs, empty states
- [ ] Responsive layouts: public page, app shell with sidebar, phone layout with bottom tabs

**Done when**

- [ ] Every component meets 4.5:1 contrast and 44px touch targets
- [ ] Storybook-style preview page

**Market leaders: Back office, governance & billing**

| Leader | What they do | Where they fall short |
|---|---|---|
| Crowdfunding platforms | Internal compliance and moderation tools. | Wefunder was fined over how investor funds were handled, showing the cost of weak controls. |

*Parity (we match):* Admin, moderation, billing.

*Our improvements (fixing their weaknesses):*

- Queues with target times, safeguarding cases first
- Full audit trail and POPIA request handling
- Money never held by the platform; licensed partner and escrow in Phase 2

---

### S0.4 · Integrations and AI groundwork

**Tasks**

- [ ] Apply for WhatsApp Business, KYC provider, payment gateway, e-signature and video accounts
- [ ] Adapters with test doubles so teams build before approvals arrive
- [ ] AI service wrapper with prompt logging and human-approval pattern

**Done when**

- [ ] Each integration works against its test double
- [ ] Status of each third-party approval tracked

**Market leaders: Back office, governance & billing**

| Leader | What they do | Where they fall short |
|---|---|---|
| Crowdfunding platforms | Internal compliance and moderation tools. | Wefunder was fined over how investor funds were handled, showing the cost of weak controls. |

*Parity (we match):* Admin, moderation, billing.

*Our improvements (fixing their weaknesses):*

- Queues with target times, safeguarding cases first
- Full audit trail and POPIA request handling
- Money never held by the platform; licensed partner and escrow in Phase 2

---
