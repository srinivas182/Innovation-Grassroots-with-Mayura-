import { Head, Link } from '@inertiajs/react';
import { Award, GraduationCap, PlayCircle } from 'lucide-react';

import { CourseCard } from '@/components/learning/course-card';
import { type CourseCard as Course } from '@/components/learning/types';
import { LowDataToggle } from '@/components/low-data-toggle';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import AppLayout from '@/layouts/app-layout';

type Enrolled = Course & { completed: boolean; nextLesson: { id: number; title: string } | null };

interface Props {
    continue: Enrolled | null;
    courses: Enrolled[];
    foundation: Course | null;
    asMentor?: boolean;
    certificates: { code: string; course: string; issuedAt: string }[];
}

export default function LearnerHome({ continue: next, courses, foundation, certificates, asMentor = false }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Learning Academy', href: '/learn' }]}>
            <Head title="Learning Academy" />
            <div className="space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Learning Academy"
                    title="Learn at your own pace"
                    description="Short, practical South African courses. Works on a small data bundle."
                    actions={
                        <Button asChild variant="outline">
                            <Link href={route('learning.catalogue')}>All courses</Link>
                        </Button>
                    }
                />
                <div className="max-w-sm">
                    <LowDataToggle />
                </div>

                {next?.nextLesson && (
                    <section className="bg-navy rounded-2xl p-6 text-white">
                        <p className="text-amber text-xs font-semibold tracking-wider uppercase">Continue</p>
                        <h2 className="mt-1 text-xl font-semibold">{next.nextLesson.title}</h2>
                        <p className="mt-1 text-sm text-white/75">{next.title}</p>
                        <ProgressBar className="mt-4 [&_*]:text-white" value={next.progress} label="Course progress" showValue />
                        <Button asChild className="mt-5">
                            <Link href={route('learning.lessons.show', [next.slug, next.nextLesson.id])}>
                                <PlayCircle className="size-4" /> Continue lesson
                            </Link>
                        </Button>
                    </section>
                )}

                {foundation && (
                    <section className="space-y-3">
                        <h2 className="text-lg font-semibold">{asMentor ? 'Needed before students can see you' : 'Start here'}</h2>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            <CourseCard course={foundation} asMentor={asMentor} />
                        </div>
                    </section>
                )}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">My courses</h2>
                    {courses.length === 0 ? (
                        <EmptyState
                            icon={GraduationCap}
                            title="No courses yet"
                            description={
                                asMentor
                                    ? 'Start with Mentor onboarding above. It takes under an hour.'
                                    : 'Start with the Foundation track. It takes about an hour.'
                            }
                            action={
                                <Button asChild>
                                    <Link href={route('learning.catalogue')}>Browse courses</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {courses.map((c) => (
                                <CourseCard key={c.slug} course={c} asMentor={asMentor} />
                            ))}
                        </div>
                    )}
                </section>

                <section id="certificates" className="scroll-mt-20 space-y-3">
                    <h2 className="text-lg font-semibold">My certificates</h2>
                    {certificates.length === 0 ? (
                        <p className="text-muted-foreground rounded-xl border border-dashed p-4 text-sm">
                            No certificates yet. Finish a course, a programme or a challenge and your certificate appears here, with a code anyone can
                            check.
                        </p>
                    ) : (
                        <ul className="grid gap-3 md:grid-cols-2">
                            {certificates.map((c) => (
                                <li key={c.code} className="bg-card flex min-w-0 items-center gap-3 rounded-xl border p-4">
                                    <Award className="text-amber size-8 shrink-0" aria-hidden />
                                    <div className="min-w-0 flex-1">
                                        <div className="font-medium">{c.course}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {c.issuedAt} · {c.code}
                                        </div>
                                    </div>
                                    <Button asChild variant="ghost" size="sm">
                                        <a href={route('learning.certificates.verify', c.code)}>View</a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
