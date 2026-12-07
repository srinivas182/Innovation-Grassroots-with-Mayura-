# Third-party integrations

Every integration sits behind a contract in `app/Modules/Platform/Integrations/Contracts` and is chosen in `config/integrations.php` (`INTEGRATION_<NAME>_DRIVER`). Until an account is approved, the `fake` driver is used, so teams build and test without waiting.

To add a real provider: implement the contract in `Integrations/Drivers/<Provider>`, add it under `drivers`, write a test against the provider's sandbox, then switch the environment variable.

## Status

| Integration | Contract | Used for | Options to evaluate for South Africa | Account status |
|---|---|---|---|---|
| Identity checks (FICA) | `KycProvider` | ID and selfie checks, company documents | Smile ID, VerifyNow, Onfido | Not started: client to apply |
| WhatsApp | `WhatsAppGateway` | OTP, reminders, lessons, alerts | Meta WhatsApp Cloud API directly, or a Business Solution Provider such as Clickatell, Twilio or 360dialog | Not started: business verification and template approval take the longest |
| SMS | `SmsGateway` | OTP fallback, alerts | Clickatell, BulkSMS | Not started |
| Payments | `PaymentGateway` | Memberships, licences, listing packages (never investment money) | PayFast, Peach Payments, Paystack, Ozow (EFT) | Not started |
| E-signature | `ESignature` | NDAs, term sheets, agreements | DocuSign, Adobe Acrobat Sign, SigniFlow | Not started |
| Video meetings | `VideoMeetings` | Mentorship sessions, investor calls | Google Meet, Zoom, self-hosted Jitsi | Not started |
| AI | `AiDriver` (through `AiAssistant`) | Drafts for pitches, plans, theses, summaries | Anthropic Claude API | Not started |

## Rules

- Investment money never passes through `PaymentGateway`. Phase 2 adds a licensed partner and escrow.
- AI output is always stored as a draft (`ai_interactions`) and needs a person's approval before anyone else sees it.
- Webhooks and notifications must be verified by the driver before they are trusted.
- Credentials live only in the server environment, never in the repository.
