# Staging and prospect demos

A staging server runs the real platform with test drivers: no WhatsApp, SMS or email reaches anyone and no money moves. Use it for client testing (UAT) and for showing the platform to prospects.

## Stand it up (about 30 minutes)

Any Ubuntu 24.04 VPS with 2 vCPU and 4 GB is enough. Point a sub-domain (for example `staging.grassrootsenterprise.co.za`, or one of ours for a prospect) at it, then:

```bash
scp -r scripts/deploy root@<ip>:/root/deploy
ssh root@<ip>
ENVIRONMENT=staging DOMAIN=staging.grassrootsenterprise.co.za ADMIN_EMAIL=ops@example.co.za \
REPO=git@github.com:srinivas182/Innovation-Grassroots-with-Mayura-.git \
bash /root/deploy/provision.sh
```

Then, as in `docs/launch/vps.md`: add the deploy key, set `APP_KEY` in `/srv/grassroots/shared/.env` (everything else is already set for staging), and:

```bash
sudo -u deploy /srv/grassroots/scripts/deploy.sh deploy main
sudo -u deploy /srv/grassroots/scripts/deploy.sh demo-reset
```

> **On the shared test server (Docker) use `scripts/deploy/docker.sh demo-refresh`**: it tops up the demo and keeps testers' own accounts. `demo-reset` deletes every account, testers' included, and asks you to type WIPE first.

`demo-reset` wipes the staging database and loads the demo. It refuses to run unless the server was set up with `ENVIRONMENT=staging` and its `.env` is not production. Run it again before each presentation for a clean start. Staging is kept out of search engines.

## Demo people

All use the password `Demo-Journey-2027!`. Sign in with the email. On test and staging servers every one-time code (sign-in, signing a document, guardian visits) is **123456** (`TEST_ONE_TIME_CODE`), and a banner says so. Without that setting, codes appear in **Admin → Launch → Demo inbox** while signed in as staff. The fixed code is ignored in production.

| Role | Email | What they have |
| --- | --- | --- |
| Learner | learner@demo.grassroots.test | Courses, an idea in the Idea Bank |
| Founder | founder@demo.grassroots.test | Lima Water (funded, monthly updates), Kasi Solar (raising R300 000), a learnership posted |
| Mentor | mentor@demo.grassroots.test | Mentoring the Lima Water team |
| Investor | investor@demo.grassroots.test | Holds 10% of Lima Water; FICA and investor check done; Angel Investor Academy certificate, so can lead a syndicate |
| Organisation | partner@demo.grassroots.test | Big Bank Enterprise Development, hosting the Gauteng demo day |
| Platform administrator (super admin) | admin@demo.grassroots.test | Every back-office screen, platform settings and the demo inbox |
| Second administrator (for two-administrator approvals) | admin2@demo.grassroots.test | Approves a request to make someone an administrator |
| Idea buyer | buyer@demo.grassroots.test | Browses the Idea Bank |
| Incubator (S60) | incubator@demo.grassroots.test | Lerato at Ubuntu Incubation Hub: opens intakes, accepts or declines ventures |
| Entrant (S61) | palesa@demo.grassroots.test | Palesa: Kasi Jobs Board entry in the Township jobs challenge |
| Entrant (S61) | thabang@demo.grassroots.test | Thabang: Spaza Delivery Crew entry |
| Entrant (S61) | nandi@demo.grassroots.test | Nandi: Township Tutors entry |
| Corporate / municipality | corporate@demo.grassroots.test | Demo City Enterprise Office |
| Service provider | provider@demo.grassroots.test | Naledi Legal and Accounting, a verified listing |
| Moderator | moderator@demo.grassroots.test | Staff screens without platform settings |
| Parent / guardian | guardian@demo.grassroots.test | Guardian of Zinhle Teen (16, teen@demo.grassroots.test); guardian page: `/guardian/demoguardianlinkdemoguardianlinkdemoguardian1234` |
| Campus ambassador | ambassador@demo.grassroots.test | Demo University Campus Chapter, referral link and leaderboard |

All 12 roles have a demo person.

Investing is switched on with partners in sandbox mode. The legal sign-off on Admin → Deals reads "DEMO ONLY: not a real legal sign-off".

## A 25-minute presentation

1. **The problem and the home page** (2 min): the public site, Funding Hub, stories.
2. **Learner** (4 min): the Foundation course, a lesson and quiz, the certificate; the same lessons work on WhatsApp and in the app.
3. **Founder** (5 min): the Lima Water dashboard, goals and weekly update, the monthly investor update, Kasi Solar's pitch and the learnership with its pay shown.
4. **Mentor** (3 min): the mentoring workspace, approving goals, the AI briefing (labelled, editable).
5. **Investor** (7 min): the deal feed, Kasi Solar's pitch and data room, commit R20 000 (confirm the risks), sign the commitment letter with the code from the demo inbox; switch to the founder to countersign; back as the investor, see the escrow payment instructions; then the portfolio and the investor statement. Optional: open a syndicate on Kasi Solar.
6. **Staff** (3 min): Admin → Escrow (mark the payment received), FICA, Partners with the licence, contract and test checks, Launch with both stages.
6b. **Prospect features (Sprint 19)** (5 min):
    - Sign-up: one "Student / Innovator" choice with university or community.
    - Investor → Lima Water: the venture passport (timeline, mentor hours, verified prototype, R47 000 put in by the mentor).
    - Mentor → My offer: a builder mentor's terms (8% only on going to market, 24 months vesting) and the track record; Mentors → compare up to three.
    - Organisation (partner@) → Our mentors: load, sessions, rating, alerts; mentor code BIGBANK1.
    - Ideas: the open challenge first, an idea looking for a team (Ideas looking for a team), readiness and guidance price, escrow on idea deals.
7. **Close** (1 min): the phone app (show the store-testing link or screenshots), the daily launch report, and the staged go-live.

If something goes wrong mid-demo, `demo-reset` puts everything back in under a minute.


## Admin test pack data

`demo-reset` also puts one waiting item in each main admin queue, so the admin test pack can be followed step by step: Sizwe Ndlovu's identity check, Lindiwe Dube's mentor application, a safeguarding case reported by the 16-year-old demo learner, a dispute and a POPIA access request from Lebo Learner, a reported job post ("Earn R5,000 a day from home") and Kasi Solar's unchecked level-3 prototype. Run `demo-reset` again to put them back after testing.
