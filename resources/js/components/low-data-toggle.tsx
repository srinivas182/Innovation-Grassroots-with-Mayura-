import { router, usePage } from '@inertiajs/react';

import { Checkbox } from '@/components/ui/checkbox';
import { type SharedData } from '@/types';

/** QA GE-021 Low-data mode where people learn, not only in settings: text instead of video, no large images. */
export function LowDataToggle() {
    const { auth } = usePage<SharedData>().props;
    if (!auth?.user) return null;
    const on = Boolean(auth.user.low_data_mode);

    return (
        <label className="bg-card flex min-h-11 items-center gap-3 rounded-xl border px-3 py-2 text-sm">
            <Checkbox
                checked={on}
                onCheckedChange={(v) =>
                    router.patch(route('identity.settings.preferences'), { low_data_mode: v === true }, { preserveScroll: true, preserveState: true })
                }
                aria-label="Low-data mode"
            />
            <span>
                <span className="font-medium">Low-data mode {on ? 'on' : 'off'}</span>
                <span className="text-muted-foreground block text-xs">Text instead of video, and no large images.</span>
            </span>
        </label>
    );
}
