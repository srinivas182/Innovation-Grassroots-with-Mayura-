import { Head, Link } from '@inertiajs/react';
import { MessageCircleQuestion } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Q = { id: number; title: string; body: string | null; team: string; teamSlug: string; asker: string; waiting: string };

export default function MentorQuestions({ questions }: { questions: Q[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Questions', href: '/mentor/questions' }]}>
            <Head title="Questions" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Mentoring" title="Questions waiting for you" description="From all your teams, oldest first." />
                {questions.length === 0 ? (
                    <EmptyState icon={MessageCircleQuestion} title="All answered" description="New questions from your teams appear here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {questions.map((q) => (
                            <li key={q.id} className="space-y-1 p-4 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="flex-1 font-medium">{q.title}</span>
                                    <span className="text-muted-foreground text-xs">{q.waiting}</span>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    {q.team} · {q.asker}
                                </p>
                                {q.body && <p className="line-clamp-3">{q.body}</p>}
                                <Button asChild size="sm" variant="outline">
                                    <Link href={`/teams/${q.teamSlug}/workspace/questions`}>Answer</Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
