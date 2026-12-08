# Sprint 8 specification: Ideas and growth

**Weeks 17–18 · 8 sub-sprints · 4 PRs (one per team).** The Idea Bank, referrals for everyone, the Angel Investor Academy and full impact reporting. Review approved 8 Dec 2026 with the recommendations (★) and these decisions:

1. **Idea Bank commission:** 10% of the deal value, paid by the buyer, shown before the buyer signs anything.
2. **Unlocking ideas:** the existing R300 a month idea-buyer membership includes 5 unlocks a calendar month.
3. **Referral rewards for everyone:** points and badges, plus a one-month 100% coupon for a paid plan once 5 people the user referred are verified. Rewards count only verified people; flagged referrals never count.
4. **Angel Investor Academy:** an optional certificate shown on the investor's profile and public portfolio, not a requirement to invest. The course text is a draft for review by a qualified adviser.
5. **ESD and B-BBEE export:** an Excel layout based on the Enterprise and Supplier Development element of the B-BBEE Codes until a corporate or verification agency supplies its own template. Recognised values are left to the verification agency.

---

## Team A · Platform goals, impact and analytics (S8-A1 + S8-A2)

### S8-A1 · Platform goals and full impact dashboard
- [ ] Targets by year or quarter, optionally by province or sector, for any impact figure; live progress
- [ ] Public dashboard settings: which goals are shown publicly
- [ ] ★ Checked results (round verified, exit confirmed, hire confirmed) clear the impact cache at once
- **Done when:** the public dashboard updates within an hour of a verified result

### S8-A2 · Analytics and reports
- [ ] Funnel: registered, mobile verified, course finished, in a team, venture submitted, listed, funded
- [ ] Engagement: weekly active people, sessions held, updates sent, messages; revenue by month and plan audience
- [ ] ★ Excel export built with the lightweight OpenSpout library (or an equivalent writer with no heavy dependency)
- **Done when:** reports export to Excel

## Team B · Angel Investor Academy and mentoring accessibility (S8-B1 + S8-B2)

### S8-B1 · Angel Investor Academy
- [ ] Angel-investing course (risk, diversification, deal terms, due diligence, SA rules and tax incentives), quiz and certificate
- **Done when:** the certificate shows on the investor profile and public portfolio (decision 4)

### S8-B2 · Mentor and learner polish
- [ ] ★ Automated accessibility checks on every mentoring screen, run in CI; fix what they find
- **Done when:** all mentoring screens pass the accessibility checks

## Team C · Idea Bank (S8-C1 + S8-C2)

### S8-C1 · Idea Bank for innovators
- [ ] ★ Time-stamped idea registration with a SHA-256 fingerprint of the full text, shown on a certificate of registration
- [ ] Public teaser; offers, negotiation (counter-offers and messages), contract signed in the app
- **Done when:** the full idea stays hidden until the buyer has signed the NDA

### S8-C2 · Idea Bank for buyers
- [ ] Buyer profile and interests; unlock plan (decision 2); browse with filters; unlock with NDA; offers; negotiation; deal; my deals
- **Done when:** the commission is shown before a buyer signs (decision 1)

## Team D · Referrals for everyone and ESD reports (S8-D1 + S8-D2)

### S8-D1 · Referral, rewards and alumni network
- [ ] Referral link for every user; points, badges and leaderboard; coupon reward (decision 3)
- [ ] ★ Fraud checks: self-referral by mobile or email, many sign-ups from one network address in a day; flagged referrals never count
- [ ] Alumni badge for founders of ventures with a confirmed exit, shown on their profiles
- **Done when:** rewards count only after the referred person is verified

### S8-D2 · ESD and B-BBEE reports
- [ ] Corporates and ESD programmes record contributions to ventures: type, category, amount, date, beneficiary B-BBEE details
- [ ] Outcome report per financial year: spend, beneficiaries, jobs and pilots at beneficiaries
- **Done when:** the report exports to Excel in the ESD layout (decision 5)
