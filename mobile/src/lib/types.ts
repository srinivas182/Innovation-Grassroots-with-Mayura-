/** Shapes the API returns (see app/Modules/Platform/Api in the platform). */

export interface Me {
    id: number;
    name: string;
    email: string;
    roles: string[];
    homes: string[];
    lowDataMode: boolean;
    unread: number;
    summary: Record<string, Record<string, number>>;
}

export interface MilestoneView {
    id: number;
    position: number;
    title: string;
    evidence: string;
    percent: number;
    dueOn: string | null;
    status: string;
    statusLabel: string;
    atRisk?: boolean;
    decideBy?: string | null;
    releasedOn?: string | null;
}

export interface PlanView {
    status: string;
    publishedOn: string | null;
    milestones: MilestoneView[];
}

export interface CourseCard {
    slug: string;
    title: string;
    summary: string | null;
    minutes: number;
    lessons: number;
    completedLessons: number;
    completed: boolean;
    version: string;
}

export interface Lesson {
    id: number;
    position: number;
    title: string;
    type: 'text' | 'video' | 'quiz';
    body: string | null;
    summary: string | null;
    minutes: number;
    videoUrl: string | null;
    questions: { id: number; prompt: string; options: string[] }[];
}

export interface CoursePack {
    slug: string;
    title: string;
    summary: string | null;
    version: string;
    completedLessonIds: number[];
    lessons: Lesson[];
}

export interface Vote {
    milestoneId: number;
    position: number;
    title: string;
    closesOn: string | null;
    ballot: number;
    choice: string | null;
}
