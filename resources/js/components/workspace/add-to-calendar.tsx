import { CalendarPlus } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

export interface CalendarLinksData {
    google: string;
    outlook: string;
    office: string;
    ics: string;
}

/** S46 Put a session in Google Calendar, Outlook or the phone's calendar in one tap. */
export function AddToCalendar({ links, size = 'sm' }: { links: CalendarLinksData; size?: 'sm' | 'default' }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button size={size} variant="outline">
                    <CalendarPlus className="size-4" /> Add to calendar
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem asChild>
                    <a href={links.google} target="_blank" rel="noopener noreferrer">
                        Google Calendar
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a href={links.outlook} target="_blank" rel="noopener noreferrer">
                        Outlook.com
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a href={links.office} target="_blank" rel="noopener noreferrer">
                        Outlook (work or school)
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a href={links.ics}>Phone or Apple calendar (.ics)</a>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
