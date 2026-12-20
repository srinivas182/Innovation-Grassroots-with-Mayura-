import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';

import { StoryCards, type StoryCard } from './stories';

interface Props {
    story: {
        kind: string;
        kindLabel: string;
        title: string;
        summary: string;
        html: string;
        audioUrl: string | null;
        minutes: number | null;
        faqs: { question: string; answer: string }[];
        people: string[];
        publishedOn: string | null;
        draft: boolean;
    };
    venture: { name: string; slug: string; tagline: string | null } | null;
    related: StoryCard[];
}

/** S7-D1 One story, podcast episode or article, linked to the live venture's public page. */
export default function Story({ story, venture, related }: Props) {
    return (
        <PublicLayout>
            <Head title={story.title} />
            <article className="mx-auto max-w-3xl space-y-6 px-4 py-10 md:py-14">
                <Link href="/stories" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm">
                    <ArrowLeft className="size-4" aria-hidden /> All stories
                </Link>
                {story.draft && <Badge variant="warning">Draft: only staff can see this</Badge>}
                <header className="space-y-2">
                    <p className="text-primary text-sm font-semibold">
                        {story.kindLabel}
                        {story.minutes && ` · ${story.minutes} min`}
                    </p>
                    <h1 className="font-display text-4xl font-semibold">{story.title}</h1>
                    <p className="text-muted-foreground text-lg">{story.summary}</p>
                    {story.publishedOn && <p className="text-muted-foreground text-sm">{story.publishedOn}</p>}
                    {story.people.length > 0 && <p className="text-sm">Featuring {story.people.join(', ')}</p>}
                </header>
                {story.audioUrl && (
                    <audio controls preload="none" src={story.audioUrl} className="w-full">
                        <a href={story.audioUrl}>Listen to the episode</a>
                    </audio>
                )}
                {venture && (
                    <Link href={`/startups/${venture.slug}`} className="bg-card hover:border-primary/50 block rounded-xl border p-4 transition">
                        <span className="text-muted-foreground text-xs">The venture</span>
                        <span className="block font-semibold">{venture.name}</span>
                        {venture.tagline && <span className="text-muted-foreground block text-sm">{venture.tagline}</span>}
                    </Link>
                )}
                {/* Server-rendered from Markdown with raw HTML stripped and unsafe links removed. */}
                <div className="page-content" dangerouslySetInnerHTML={{ __html: story.html }} />
                {story.faqs.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-xl font-semibold">Questions</h2>
                        {story.faqs.map((f) => (
                            <details key={f.question} className="rounded-xl border p-3">
                                <summary className="font-medium">{f.question}</summary>
                                <p className="mt-2 text-sm">{f.answer}</p>
                            </details>
                        ))}
                    </section>
                )}
                {related.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-xl font-semibold">More stories</h2>
                        <StoryCards stories={related} />
                    </section>
                )}
            </article>
        </PublicLayout>
    );
}
