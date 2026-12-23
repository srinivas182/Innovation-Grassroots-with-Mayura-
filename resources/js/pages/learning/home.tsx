import { Head, Link } from '@inertiajs/react';
import { Award, GraduationCap, PlayCircle } from 'lucide-react';

import { CourseCard } from '@/components/learning/course-card';
import { type CourseCard as Course } from '@/components/learning/types';
import { LowDataToggle } from '@/components/low-data-toggle';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { Ring, StatTiles } from '@/components/ux/charts';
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
                {/* S41c The Academy at a glance, then the one lesson to do next. */}
                <StatTiles
                    items={[
                        { label: 'In progress', value: String(courses.filter((c) => !c.completed).length) },
                        { label: 'Finished', value: String(courses.filter((c) => c.completed).length) },
                        { label: 'Certificates', value: String(certificates.length) },
                    ]}
                />

                {next?.nextLesson && (
                    <section className="flex items-center gap-4 rounded-2xl bg-[#0b4f43] p-4 text-white md:p-6">
                        <div className="rounded-full bg-white p-1">
                            <Ring percent={next.progress} size={64} label="Course progress" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="text-xs text-emerald-100">Continue where you stopped</p>
                            <h2 className="text-lg font-semibold md:text-xl">{next.nextLesson.title}</h2>
                            <p className="text-sm text-emerald-50">{next.title}</p>
                        </div>
                        <Button asChild className="hidden bg-white text-[#0b4f43] hover:bg-emerald-50 sm:inline-flex">
                            <Link href={route('learning.lessons.show', [next.slug, next.nextLesson.id])}>
                                <PlayCircle className="size-4" /> Continue
                            </Link>
                        </Button>
                    </section>
                )}
                {next?.nextLesson && (
                    <Button asChild className="-mt-4 w-full sm:hidden">
                        <Link href={route('learning.lessons.show', [next.slug, next.nextLesson.id])}>
                            <PlayCircle className="size-4" /> Continue lesson
                        </Link>
                    </Button>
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
                        <>
                            {/* Phones: a compact list with progress rings. */}
                            <ul className="bg-card divide-y rounded-2xl border md:hidden">
                                {courses.map((c) => (
                                    <li key={c.slug}>
                                        <Link href={route('learning.courses.show', c.slug)} className="flex min-h-16 items-center gap-3 px-3 py-2.5">
                                            <Ring percent={c.progress} size={44} label={`${c.title} progress`} />
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-medium">{c.title}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {c.completed
                                                        ? 'Finished'
                                                        : c.nextLesson
                                                          ? `Next: ${c.nextLesson.title}`
                                                          : `${c.lessonCount} lessons`}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                            <div className="hidden gap-4 md:grid md:grid-cols-2 xl:grid-cols-3">
                                {courses.map((c) => (
                                    <CourseCard key={c.slug} course={c} asMentor={asMentor} />
                                ))}
                            </div>
                        </>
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

                <div className="max-w-sm">
                    <LowDataToggle />
                </div>
            </div>
        </AppLayout>
    );
}
