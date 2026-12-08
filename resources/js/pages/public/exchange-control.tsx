import { Head, Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';

const SECTIONS: [string, string[]][] = [
    [
        'Who this is for',
        [
            'Non-residents of South Africa, including South Africans who have emigrated or ceased tax residence, who want to invest in South African ventures listed on Grassroots Enterprise.',
            'If you still live in South Africa, the normal rules for residents apply and you can ignore this page.',
        ],
    ],
    [
        'Sending money',
        [
            'Send your investment from a bank account abroad to the company through a South African bank (an "authorised dealer" in foreign exchange). Your bank does the reporting to the South African Reserve Bank.',
            'No money is paid through Grassroots Enterprise. You commit in the app, then pay the company directly under the signed documents.',
            'Keep the bank confirmation of the inward transfer. You will need it to take dividends or sale proceeds out of South Africa later.',
        ],
    ],
    [
        'Your shares',
        [
            'Shares in a South African private company issued to a non-resident should be recorded with a "non-resident" endorsement on the share certificate or in the securities register. Ask the company to do this when it issues your shares.',
            'The endorsement, with proof that the money came from abroad, is what lets you send dividends and the proceeds of a later sale back to your country.',
        ],
    ],
    [
        'Tax',
        [
            'South Africa withholds dividends tax (20% at the time of writing) on dividends paid to non-residents, which a tax treaty between South Africa and your country may reduce.',
            'You may also owe tax in your own country on dividends and gains. Speak to a tax adviser where you live.',
        ],
    ],
    [
        'Risks',
        [
            'Early-stage investing is high risk and your money is locked in for years. Exchange rates add a second risk: the value in your currency can fall even if the venture does well in rand.',
            'Amounts shown in your currency on Grassroots Enterprise are estimates from a daily reference rate, not the rate your bank will give you.',
        ],
    ],
];

/** S9-C2 Exchange-control guidance for investors abroad. A draft for review by an authorised dealer (decision 4). */
export default function ExchangeControl() {
    return (
        <PublicLayout>
            <Head title="Investing from abroad: exchange-control guidance" />
            <article className="mx-auto max-w-3xl space-y-6 px-4 py-10 md:py-14">
                <Badge variant="warning">Draft guidance: being reviewed by an authorised dealer. Not legal, tax or financial advice.</Badge>
                <h1 className="font-display text-4xl font-semibold">Investing from abroad</h1>
                <p className="text-muted-foreground text-lg">
                    What South Africans abroad and other non-residents need to know before investing in a South African venture.
                </p>
                {SECTIONS.map(([title, paragraphs]) => (
                    <section key={title} className="space-y-2">
                        <h2 className="text-xl font-semibold">{title}</h2>
                        {paragraphs.map((p) => (
                            <p key={p}>{p}</p>
                        ))}
                    </section>
                ))}
                <p>
                    <Link className="underline" href="/diaspora">
                        See ventures chosen for investors abroad
                    </Link>
                </p>
            </article>
        </PublicLayout>
    );
}
