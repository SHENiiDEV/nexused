import { ChartNoAxesCombined, Cloud, Cpu, Kanban, Languages, LucideIcon, Network, PenTool } from 'lucide-react';

export type CourseTrackId = 'languages' | 'design' | 'management' | 'business' | 'distributed' | 'ai' | 'cloud';

interface CourseTrack {
    id: CourseTrackId;
    label: string;
    icon: LucideIcon;
    /** Background and artwork colour shared by covers and category cards. */
    tint: string;
    pattern: RegExp;
}

/**
 * Checked in order, so specific tracks come before broad ones.
 * Word boundaries matter: a plain "ai" or "go" also matches "daily" and "negotiation".
 */
export const COURSE_TRACKS: CourseTrack[] = [
    {
        id: 'languages',
        label: 'Languages & English',
        icon: Languages,
        tint: 'bg-sky-100 text-sky-700',
        pattern: /\b(languages?|english|german|spanish|french|ielts|speaking)\b/i,
    },
    {
        id: 'design',
        label: 'Design & UX',
        icon: PenTool,
        tint: 'bg-rose-100 text-rose-700',
        pattern: /\b(product design|design systems?|figma|ui|ux|typography)\b/i,
    },
    {
        id: 'management',
        label: 'Agile & Leadership',
        icon: Kanban,
        tint: 'bg-amber-100 text-amber-800',
        pattern: /\b(agile|scrum|kanban|project management|leadership)\b/i,
    },
    {
        id: 'business',
        label: 'Finance & Growth',
        icon: ChartNoAxesCombined,
        tint: 'bg-emerald-100 text-emerald-700',
        pattern: /\b(finance|financial|valuation|accounting|marketing|growth|sales|seo)\b/i,
    },
    {
        id: 'cloud',
        label: 'Cloud & Security',
        icon: Cloud,
        tint: 'bg-teal-100 text-teal-800',
        pattern: /\b(cloud|devops|kubernetes|docker|terraform|linux|cybersecurity|security|zero-trust)\b/i,
    },
    {
        id: 'ai',
        label: 'AI & Machine Learning',
        icon: Cpu,
        tint: 'bg-violet-100 text-violet-700',
        pattern: /\b(ai|agents?|llms?|machine learning|deep learning|neural|data science)\b/i,
    },
    {
        id: 'distributed',
        label: 'Distributed & Go',
        icon: Network,
        tint: 'bg-slate-200 text-slate-700',
        pattern: /\b(distributed|go|golang|rust|kafka|database|backend|microservices|systems)\b/i,
    },
];

/**
 * The topic is curated, so it wins over words that happen to appear in the title.
 */
export function getCourseTrack(topic?: string | null, title?: string | null): CourseTrack {
    return (
        COURSE_TRACKS.find((track) => track.pattern.test(topic || '')) ??
        COURSE_TRACKS.find((track) => track.pattern.test(title || '')) ??
        COURSE_TRACKS[COURSE_TRACKS.length - 1]
    );
}
