import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import { ResponsiveTable } from '@/components/ui/responsive-table';
import { StatTile } from '@/components/ui/stat-tile';
import { Tabs } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/public-layout';
import { Head } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { useState } from 'react';

type Row = { project: string; invested: string; status: 'On track' | 'At risk' };

const rows: Row[] = [
    { project: 'SolarCool', invested: 'R400k', status: 'On track' },
    { project: 'EduTrack', invested: 'R250k', status: 'At risk' },
];

/** Development-only page showing every shared component (route: /ui-kit). */
export default function UiKit() {
    const [tab, setTab] = useState('buttons');

    return (
        <PublicLayout>
            <Head title="UI kit" />
            <div className="mx-auto max-w-6xl space-y-10 px-4 py-8 md:px-6">
                <PageHeader
                    eyebrow="Design system"
                    title="Grassroots Enterprise UI kit"
                    description="Every shared component, as built in Sprint 0."
                    actions={<Button>Primary action</Button>}
                />

                <section aria-labelledby="colours" className="space-y-3">
                    <h2 id="colours" className="text-xl font-bold">
                        Colours
                    </h2>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {[
                            ['Navy', 'bg-navy text-white'],
                            ['Emerald', 'bg-emerald text-white'],
                            ['Amber', 'bg-amber text-navy'],
                            ['Surface', 'bg-surface text-navy border'],
                        ].map(([name, cls]) => (
                            <div key={name} className={`rounded-xl p-4 text-sm font-semibold ${cls}`}>
                                {name}
                            </div>
                        ))}
                    </div>
                </section>

                <Tabs
                    label="Component groups"
                    value={tab}
                    onChange={setTab}
                    items={[
                        {
                            value: 'buttons',
                            label: 'Buttons & badges',
                            content: (
                                <div className="space-y-4">
                                    <div className="flex flex-wrap gap-2">
                                        <Button>Join free</Button>
                                        <Button variant="outline">I&apos;m an investor</Button>
                                        <Button variant="secondary">Secondary</Button>
                                        <Button variant="destructive">Reject</Button>
                                        <Button size="lg">Large</Button>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Badge variant="success">On track</Badge>
                                        <Badge variant="warning">At risk</Badge>
                                        <Badge variant="danger">Priority</Badge>
                                        <Badge variant="info">In review</Badge>
                                        <Badge variant="neutral">Draft</Badge>
                                    </div>
                                </div>
                            ),
                        },
                        {
                            value: 'forms',
                            label: 'Forms',
                            content: (
                                <form className="grid max-w-lg gap-4" onSubmit={(e) => e.preventDefault()}>
                                    <div className="grid gap-2">
                                        <Label htmlFor="kit-name">Team name</Label>
                                        <Input id="kit-name" placeholder="e.g. SolarCool" />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="kit-pitch">Short pitch</Label>
                                        <Textarea id="kit-pitch" placeholder="What problem does your project solve?" />
                                    </div>
                                    <Button type="submit" className="justify-self-start">
                                        Save
                                    </Button>
                                </form>
                            ),
                        },
                        {
                            value: 'data',
                            label: 'Data',
                            content: (
                                <div className="space-y-6">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        <StatTile label="Teams in mentoring" value="286" hint="▲ 31 new" trend="up" />
                                        <StatTile label="Readiness score" value="68/100" hint="Next: pricing model" />
                                        <StatTile label="Mentor approved" value="Ready" hint="Unlocks pitching" dark />
                                    </div>
                                    <div className="grid max-w-lg gap-4">
                                        <ProgressBar label="Readiness" value={68} showValue />
                                        <ProgressBar label="Investment raised" value={62} tone="amber" showValue />
                                        <ProgressBar label="Jobs created" value={48} tone="danger" showValue />
                                    </div>
                                    <ResponsiveTable
                                        caption="Sample portfolio"
                                        rows={rows}
                                        rowKey={(r) => r.project}
                                        columns={[
                                            { key: 'project', header: 'Project', cell: (r) => <span className="font-semibold">{r.project}</span> },
                                            { key: 'invested', header: 'Invested', cell: (r) => r.invested },
                                            {
                                                key: 'status',
                                                header: 'Goals',
                                                cell: (r) => <Badge variant={r.status === 'On track' ? 'success' : 'warning'}>{r.status}</Badge>,
                                            },
                                        ]}
                                    />
                                </div>
                            ),
                        },
                        {
                            value: 'empty',
                            label: 'Empty states',
                            content: (
                                <EmptyState
                                    icon={Users}
                                    title="No mentor yet"
                                    description="Finish the foundation course, then apply to up to three mentors."
                                    action={<Button>Find a mentor</Button>}
                                />
                            ),
                        },
                    ]}
                />
            </div>
        </PublicLayout>
    );
}
