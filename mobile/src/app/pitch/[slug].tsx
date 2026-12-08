import { useLocalSearchParams } from 'expo-router';

import { MilestoneTracker } from '../../components/MilestoneTracker';
import { Body, Button, Card, ErrorNote, Heading, Loading, OfflineNote, Screen, Title, rand } from '../../components/ui';
import { openOnWebsite } from '../../lib/device';
import { useSession } from '../../lib/session';
import type { PlanView } from '../../lib/types';
import { useCached } from '../../lib/useCached';

interface Pitch {
    name: string;
    tagline: string | null;
    amount: number | null;
    dealType: string | null;
    grade: string | null;
    story: string | null;
    problem: string | null;
    solution: string | null;
    market: string | null;
    traction: string | null;
    useOfFunds: { label: string; amount: number }[];
    milestones: PlanView | null;
    syndicates: { slug: string; name: string; lead: string; carry: string; path: string }[];
    paths: { pitch: string; workspace: string };
    checkNeeded: boolean;
}

/** S16.4 A pitch to read anywhere; documents and committing open the website signed in. */
export default function PitchScreen() {
    const { slug } = useLocalSearchParams<{ slug: string }>();
    const { api } = useSession();
    const { data: p, offline, savedAt, error, loading } = useCached<Pitch>(`/investing/pitches/${slug}`);
    if (loading && !p) return <Loading />;
    if (!p)
        return (
            <Screen>
                <ErrorNote message={error?.message} />
            </Screen>
        );

    const sections: [string, string | null][] = [
        ['Story', p.story],
        ['Problem', p.problem],
        ['Solution', p.solution],
        ['Market', p.market],
        ['Traction', p.traction],
    ];

    return (
        <Screen>
            <Title>{p.name}</Title>
            <OfflineNote offline={offline} savedAt={savedAt} />
            {p.tagline ? <Body muted>{p.tagline}</Body> : null}
            <Body>
                {[p.dealType, p.amount ? `raising ${rand(p.amount)}` : null, p.grade ? `risk grade ${p.grade}` : null].filter(Boolean).join(' · ')}
            </Body>
            {sections
                .filter(([, text]) => text)
                .map(([label, text]) => (
                    <Card key={label}>
                        <Heading>{label}</Heading>
                        <Body>{text}</Body>
                    </Card>
                ))}
            {p.useOfFunds.length > 0 && (
                <Card>
                    <Heading>Use of funds</Heading>
                    {p.useOfFunds.map((u) => (
                        <Body key={u.label}>
                            {u.label}: {rand(u.amount)}
                        </Body>
                    ))}
                </Card>
            )}
            {p.milestones && (
                <>
                    <Heading>How the money is released</Heading>
                    <MilestoneTracker plan={p.milestones} />
                </>
            )}
            {p.syndicates.map((s) => (
                <Card key={s.slug} onPress={() => void openOnWebsite(api, s.path)} label={`Syndicate ${s.name}`}>
                    <Body>
                        Syndicate {s.name}, led by {s.lead} (carry {s.carry})
                    </Body>
                </Card>
            ))}
            <Button title="Documents and questions" variant="outline" onPress={() => void openOnWebsite(api, p.paths.pitch)} />
            <Button
                title={p.checkNeeded ? 'Investor check, then commit' : 'Commit and sign'}
                onPress={() => void openOnWebsite(api, p.checkNeeded ? '/investor/check' : p.paths.workspace)}
            />
            <Body muted>
                You sign the commitment letter with a one-time code on the secure website, and pay the licensed escrow partner directly.
            </Body>
        </Screen>
    );
}
