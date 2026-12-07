import { Head, router } from '@inertiajs/react';
import { SearchX } from 'lucide-react';

import { CourseCard } from '@/components/learning/course-card';
import { type CourseCard as Course } from '@/components/learning/types';
import { EmptyState } from '@/components/ui/empty-state';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Props {
    courses: Course[];
    filters: { level: string; language: string };
    languages: string[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export default function Catalogue({ courses, filters, languages }: Props) {
    const apply = (next: Partial<Props['filters']>) =>
        router.get(route('learning.catalogue'), Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== '')), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Learning Academy', href: '/learn' },
                { title: 'Courses', href: '/learn/courses' },
            ]}
        >
            <Head title="Courses" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader title="Courses" description="Foundation first, then pick electives that fit your venture." />
                <div className="grid gap-4 sm:grid-cols-2 md:max-w-lg">
                    <div className="grid gap-1.5">
                        <Label htmlFor="level">Level</Label>
                        <select id="level" className={selectClass} value={filters.level} onChange={(e) => apply({ level: e.target.value })}>
                            <option value="">All levels</option>
                            <option value="beginner">Beginner</option>
                            <option value="intermediate">Intermediate</option>
                            <option value="advanced">Advanced</option>
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="language">Language</Label>
                        <select id="language" className={selectClass} value={filters.language} onChange={(e) => apply({ language: e.target.value })}>
                            <option value="">All languages</option>
                            {languages.map((l) => (
                                <option key={l} value={l}>
                                    {l}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>
                {courses.length === 0 ? (
                    <EmptyState icon={SearchX} title="No courses match" description="Try another level or language." />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {courses.map((c) => (
                            <CourseCard key={c.slug} course={c} />
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
