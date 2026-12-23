import { Link } from '@inertiajs/react';
import { BookOpen, Clock, Wifi } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { ProgressBar } from '@/components/ui/progress-bar';

import { levelLabel, type CourseCard as Course } from './types';

export function CourseCard({ course, asMentor = false }: { course: Course; asMentor?: boolean }) {
    return (
        <Link
            href={route('learning.courses.show', course.slug)}
            className="bg-card hover:border-primary/60 focus-visible:ring-ring flex flex-col gap-3 rounded-xl border p-4 transition-colors focus-visible:ring-2 focus-visible:outline-none"
        >
            <div className="flex flex-wrap gap-2">
                {course.track === 'foundation' && !asMentor && <Badge variant="warning">Required to apply to a mentor</Badge>}
                {course.track === 'mentor' && <Badge variant="warning">Required to be shown to students</Badge>}
                <Badge variant="neutral">{levelLabel(course.level)}</Badge>
                {course.lowData && (
                    <Badge variant="info">
                        <Wifi className="size-3" aria-hidden /> Low data
                    </Badge>
                )}
            </div>
            <h3 className="text-base leading-snug font-semibold">{course.title}</h3>
            {course.summary && <p className="text-muted-foreground line-clamp-2 text-sm">{course.summary}</p>}
            <div className="text-muted-foreground mt-auto flex gap-4 text-xs">
                <span className="inline-flex items-center gap-1">
                    <BookOpen className="size-3.5" aria-hidden /> {course.lessonCount} lessons
                </span>
                <span className="inline-flex items-center gap-1">
                    <Clock className="size-3.5" aria-hidden /> {course.minutes} min
                </span>
                <span>{course.language}</span>
            </div>
            {course.progress > 0 && <ProgressBar value={course.progress} label="Progress" showValue />}
        </Link>
    );
}
