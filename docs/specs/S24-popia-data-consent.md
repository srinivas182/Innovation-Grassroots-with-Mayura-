# S24 POPIA permission to hold personal information

Client request (19 Dec 2026): students, innovators and every other user give the platform permission to hold their personal information while they use it.

## Why it is built this way
- POPIA defines consent as a voluntary, specific and informed expression of will, and the responsible party must be able to prove it. So the permission is asked for **on its own** (not bundled into "I agree to the terms"), in plain words, and recorded with its version, date, how it was given and the device IP (audit log).
- Children: for anyone under 18 a parent or guardian (competent person, POPIA section 35) gives it through the existing guardian consent.
- Consent can be withdrawn at any time. The platform cannot run an account without core data, so withdrawing opens a POPIA deletion request (client decision). Giving permission again before staff act closes that request; nothing is deleted.
- Note for the Information Officer: POPIA allows other lawful grounds besides consent (for example contract and legal obligation). The notice keeps legal duties (FICA, tax records) explicit so that records the law requires are kept after withdrawal. The wording should be reviewed by the client's Information Officer or legal adviser.

## What was built
| Where | What |
|---|---|
| Sign-up | A second, separate tick box with "What we hold about you, and why" (required). Recorded as `data_processing`, version `DataConsent::VERSION`, how = registration. |
| Every signed-in page | `EnsureAccountReady` sends anyone without permission for the current version to `/consent/data` (social sign-ups, staff-created and assisted accounts, older accounts, and everyone again when the version changes). |
| `/consent/data` | The statement (what we hold, why, who sees it, how long, rights, under 18), "Give permission and continue", or "I do not agree", which opens a deletion request. |
| Settings › Consent and conduct | When it was given and which version, what it covers, "Withdraw permission" (confirm, optional reason). |
| Guardian consent | The guardian's agreement records the child's permission (how = guardian). |
| Staff › Consent register (`/admin/consents`) | Totals (current version, older version, withdrawn, open deletion requests), who has not given it for this version, recent events, CSV download (SAST times). Admins and moderators. |
| Privacy notice | New "Your permission" section (migration for existing sites). |

## Changing the statement
Edit `DataConsent::STATEMENT` (and `SIGN_UP_STATEMENT` in `resources/js/components/privacy/data-statement.tsx`) and the privacy notice, then raise `DataConsent::VERSION`. Everyone is asked again on their next visit.

## Tests
`tests/Feature/Identity/DataConsentTest.php`: separate sign-up permission, sign-in gate, new version asks again, withdrawal opens one deletion request and giving it again closes it, guardian permission for a child, the register for staff only and the CSV.
