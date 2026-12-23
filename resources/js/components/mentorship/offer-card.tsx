import { Badge } from '@/components/ui/badge';
import { plural } from '@/lib/labels';
import { useMoney } from '@/lib/money';

export interface Track {
    teams: number;
    reachedMarket: number;
    funded: number;
    invested: number;
    investedVerified: number;
    rate: number | null;
}

export interface Offer {
    kind: string;
    kindLabel: string;
    hoursPerMonth: number;
    supportMonths?: number | null;
    cashMin: number | null;
    cashMax: number | null;
    services: string[];
    ask: 'none' | 'equity' | 'revenue_share';
    askLabel: string;
    equityPercent: number | null;
    revenueSharePercent: number | null;
    revenueShareCap: number | null;
    vestingMonths: number | null;
    notes: string | null;
    summary: string;
    track: Track;
}

/** S19.2 A mentor's published terms and the platform-calculated track record, shown before a team applies. */
export function OfferCard({ offer, title = 'What this mentor offers' }: { offer: Offer; title?: string }) {
    const zar = useMoney();
    const t = offer.track;
    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm" aria-label={title}>
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="font-semibold">{title}</h2>
                <Badge variant={offer.kind === 'builder' ? 'info' : 'neutral'}>{offer.kind === 'builder' ? 'Builder' : 'Adviser'}</Badge>
                <Badge variant={offer.ask === 'none' ? 'success' : 'warning'}>
                    {offer.ask === 'none' ? 'Asks nothing in return' : offer.askLabel}
                </Badge>
            </div>
            <dl className="grid gap-3 sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground text-xs">Puts in</dt>
                    <dd>
                        {plural(offer.hoursPerMonth, 'hour')} a month
                        {offer.supportMonths ? ` for ${plural(offer.supportMonths, 'month')}` : ', for as long as the team needs'}
                        {offer.cashMax ? (
                            <>
                                <br />
                                {zar(offer.cashMin ?? 0)} to {zar(offer.cashMax)} towards the prototype
                            </>
                        ) : null}
                    </dd>
                    {offer.services.length > 0 && <dd className="text-muted-foreground text-xs">{offer.services.join(' · ')}</dd>}
                </div>
                <div>
                    <dt className="text-muted-foreground text-xs">Asks in return</dt>
                    <dd>
                        {offer.ask === 'equity' && (
                            <>
                                {offer.equityPercent}% of the shares, only if the venture goes to market, vesting over {offer.vestingMonths} months
                            </>
                        )}
                        {offer.ask === 'revenue_share' && (
                            <>
                                {offer.revenueSharePercent}% of revenue until {zar(offer.revenueShareCap ?? 0)} has been paid
                            </>
                        )}
                        {offer.ask === 'none' && 'Nothing'}
                    </dd>
                </div>
            </dl>
            {offer.notes && <p className="text-muted-foreground whitespace-pre-line">{offer.notes}</p>}
            <div className="bg-surface grid grid-cols-2 gap-2 rounded-lg p-3 sm:grid-cols-4">
                <div>
                    <p className="font-display text-lg font-semibold">{t.teams}</p>
                    <p className="text-muted-foreground text-xs">Teams supported</p>
                </div>
                <div>
                    <p className="font-display text-lg font-semibold">
                        {t.reachedMarket}
                        {t.rate !== null && <span className="text-muted-foreground text-xs font-normal"> ({t.rate}%)</span>}
                    </p>
                    <p className="text-muted-foreground text-xs">Reached market</p>
                </div>
                <div>
                    <p className="font-display text-lg font-semibold">{t.funded}</p>
                    <p className="text-muted-foreground text-xs">Raised a round</p>
                </div>
                <div>
                    <p className="font-display text-lg font-semibold">{zar(t.invested)}</p>
                    <p className="text-muted-foreground text-xs">
                        Put into teams{t.investedVerified > 0 ? ` (${zar(t.investedVerified)} receipts checked)` : ''}
                    </p>
                </div>
            </div>
            <p className="text-muted-foreground text-xs">
                The numbers are counted by the platform from this mentor's teams, not typed in by the mentor.
            </p>
        </section>
    );
}
