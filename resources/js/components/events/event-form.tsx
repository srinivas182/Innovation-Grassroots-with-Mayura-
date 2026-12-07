import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

export type EventFields = {
    title: string;
    kind: string;
    description: string;
    starts_at: string;
    ends_at: string;
    location: string;
    online: boolean;
    stream_url: string;
    capacity: string;
    recording_url: string;
    organisation_id: string;
    publish: boolean;
};

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** Create or edit an event (S6-D2). */
export function EventForm({
    initial,
    kinds,
    organisations,
    submitUrl,
    method,
    showRecording,
}: {
    initial: EventFields;
    kinds: Record<string, string>;
    organisations: { id: number; name: string }[];
    submitUrl: string;
    method: 'post' | 'put';
    showRecording: boolean;
}) {
    const form = useForm<EventFields>(initial);
    const text = (
        key: 'title' | 'location' | 'stream_url' | 'capacity' | 'recording_url' | 'starts_at' | 'ends_at',
        label: string,
        type = 'text',
        hint?: string,
    ) => (
        <label className="block space-y-1">
            <span>{label}</span>
            <Input type={type} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} placeholder={hint} />
            <InputError message={form.errors[key]} />
        </label>
    );

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            {text('title', 'Title')}
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="space-y-1">
                    <span>Type</span>
                    <select className={selectClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                        {Object.entries(kinds).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                {organisations.length > 0 && (
                    <label className="space-y-1">
                        <span>Hosted by</span>
                        <select
                            className={selectClass}
                            value={form.data.organisation_id}
                            onChange={(e) => form.setData('organisation_id', e.target.value)}
                        >
                            <option value="">Grassroots Enterprise</option>
                            {organisations.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.organisation_id} />
                    </label>
                )}
            </div>
            <label className="block space-y-1">
                <span>About the event</span>
                <Textarea rows={4} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                <InputError message={form.errors.description} />
            </label>
            <div className="grid gap-3 sm:grid-cols-2">
                {text('starts_at', 'Starts', 'datetime-local')}
                {text('ends_at', 'Ends', 'datetime-local')}
            </div>
            <label className="flex items-center gap-2">
                <Checkbox checked={form.data.online} onCheckedChange={(v) => form.setData('online', v === true)} aria-label="Online" />
                Online
            </label>
            <div className="grid gap-3 sm:grid-cols-3">
                {text('location', 'Place', 'text', 'Venue and town')}
                {text('stream_url', 'Stream link', 'url', 'https://…')}
                {text('capacity', 'Places (optional)', 'number')}
            </div>
            {showRecording && text('recording_url', 'Recording link (YouTube or Vimeo, after the event)', 'url', 'https://youtu.be/…')}
            <label className="flex items-center gap-2">
                <Checkbox checked={form.data.publish} onCheckedChange={(v) => form.setData('publish', v === true)} aria-label="Published" />
                Published
            </label>
            <Button
                disabled={form.processing}
                onClick={() => (method === 'post' ? form.post(submitUrl) : form.put(submitUrl, { preserveScroll: true }))}
            >
                Save
            </Button>
        </section>
    );
}
