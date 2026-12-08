import { Head } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';

type Impact = 'ok' | 'minor' | 'major' | 'outage';

const tone: Record<Impact, 'success' | 'warning' | 'danger'> = { ok: 'success', minor: 'warning', major: 'danger', outage: 'danger' };
const words: Record<Impact, string> = { ok: 'Working', minor: 'Slow or partly working', major: 'Not working for some people', outage: 'Not working' };
const headline: Record<Impact, string> = {
    ok: 'Everything is working',
    minor: 'Some things are slow or partly working',
    major: 'Some services are not working',
    outage: 'Grassroots Enterprise is down',
};

/** S11.3 Public status page: each part of the platform and any incident staff are working on. */
export default function Status({
    overall,
    components,
    incidents,
}: {
    overall: Impact;
    components: { label: string; impact: Impact }[];
    incidents: { title: string; component: string; impact: Impact; body: string; started: string; resolved: string | null }[];
}) {
    return (
        <PublicLayout>
            <Head title="System status" />
            <div className="mx-auto max-w-3xl space-y-8 px-4 py-10 md:py-14">
                <header className="space-y-2">
                    <p className="text-primary text-sm font-semibold">System status</p>
                    <h1 className="font-display text-4xl font-semibold">{headline[overall]}</h1>
                    <p className="text-muted-foreground">Times are South African. This page updates when you reload it.</p>
                </header>
                <ul className="divide-y rounded-xl border">
                    {components.map((c) => (
                        <li key={c.label} className="flex items-center gap-3 p-4">
                            <span className="flex-1 font-medium">{c.label}</span>
                            <Badge variant={tone[c.impact]}>{words[c.impact]}</Badge>
                        </li>
                    ))}
                </ul>
                <section className="space-y-3">
                    <h2 className="text-xl font-semibold">Incidents in the last 14 days</h2>
                    {incidents.length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                    {incidents.map((i, n) => (
                        <article key={n} className="space-y-1 rounded-xl border p-4 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <strong className="flex-1">{i.title}</strong>
                                <Badge variant={i.resolved ? 'success' : tone[i.impact]}>{i.resolved ? 'Resolved' : words[i.impact]}</Badge>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {i.component} · started {i.started}
                                {i.resolved && <> · resolved {i.resolved}</>}
                            </p>
                            <p className="whitespace-pre-line">{i.body}</p>
                        </article>
                    ))}
                </section>
            </div>
        </PublicLayout>
    );
}
