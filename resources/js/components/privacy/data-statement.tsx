/** S24 The plain-words POPIA statement people agree to: what we hold, why, who sees it, how long, their rights. */
export type StatementPart = { title: string; text: string };

export function DataStatement({ parts, compact = false }: { parts: StatementPart[]; compact?: boolean }) {
    return (
        <dl className={compact ? 'space-y-2 text-xs' : 'space-y-3 text-sm'}>
            {parts.map((p) => (
                <div key={p.title}>
                    <dt className="font-semibold">{p.title}</dt>
                    <dd className="text-muted-foreground">{p.text}</dd>
                </div>
            ))}
        </dl>
    );
}

/** The same statement for the sign-up form, before the server has sent it. Keep in step with DataConsent::STATEMENT. */
export const SIGN_UP_STATEMENT: StatementPart[] = [
    {
        title: 'What we hold',
        text: 'Your name, contact details and date of birth; identity documents when a check is needed; your profile; your learning, ideas, teams and ventures; messages and meeting notes on the platform; and demographic answers only if you choose to give them.',
    },
    {
        title: 'Why',
        text: 'To run your account, keep people safe, meet our legal duties and connect you with the people you choose to work with.',
    },
    {
        title: 'Who sees it',
        text: 'You control your profile. People you work with see what that work needs; our staff see it for checks and support; companies that run parts of the platform for us handle it under contract. We do not sell personal information.',
    },
    {
        title: 'Your rights',
        text: 'Ask for a copy, a correction, object, or withdraw this permission (which closes your account) from Settings → Consent at any time. Under 18? Your parent or guardian gives this permission too.',
    },
];
