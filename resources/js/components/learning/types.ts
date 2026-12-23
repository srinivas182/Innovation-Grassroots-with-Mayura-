export interface CourseCard {
    slug: string;
    title: string;
    summary: string | null;
    track: 'foundation' | 'elective' | 'mentor' | string;
    level: 'beginner' | 'intermediate' | 'advanced';
    language: string;
    minutes: number;
    lessonCount: number;
    progress: number;
    lowData: boolean;
}

export const levelLabel = (l: string) => l.charAt(0).toUpperCase() + l.slice(1);
