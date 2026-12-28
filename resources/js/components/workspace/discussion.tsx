import { useForm } from '@inertiajs/react';
import { Mic, Paperclip } from 'lucide-react';
import { type FormEventHandler, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Avatar, type Person } from '@/components/workspace/plan-bits';

export interface DiscussionComment {
    id: number;
    author: string;
    mine: boolean;
    mentor: boolean;
    body: string | null;
    at: string;
    file: { name: string; url: string; image: boolean; audio: boolean } | null;
}

/**
 * S41b, S53 The conversation on a milestone or a goal: comments, questions, photos, files and voice notes, with @mentions.
 * Shared so every place the team and mentor discuss progress looks and works the same.
 */
export function Discussion({
    thread,
    people,
    maxKilobytes,
    canPost,
    postUrl,
    empty,
    extra = {},
    files = true,
}: {
    thread: DiscussionComment[];
    people: Person[];
    maxKilobytes: number;
    canPost: boolean;
    postUrl: string;
    empty: string;
    /** Extra fields sent with each comment, such as the goal it belongs to. */
    extra?: Record<string, number>;
    /** False where only words can be posted. */
    files?: boolean;
}) {
    return (
        <>
            <ul className="space-y-2">
                {thread.length === 0 && <li className="text-muted-foreground text-sm">{empty}</li>}
                {thread.map((c) => (
                    <li key={c.id} className="flex gap-3">
                        <Avatar name={c.author} mentor={c.mentor} />
                        <div className="bg-card min-w-0 flex-1 rounded-2xl border px-3 py-2 text-sm">
                            <p className="text-xs">
                                <span className="font-semibold">{c.author}</span>
                                {c.mentor && ' · mentor'} <span className="text-muted-foreground">· {c.at}</span>
                            </p>
                            {c.body && <p className="mt-0.5 whitespace-pre-line">{c.body}</p>}
                            {c.file &&
                                (c.file.image ? (
                                    <a href={c.file.url} target="_blank" rel="noopener noreferrer">
                                        <img src={c.file.url} alt={c.file.name} className="mt-2 max-h-64 rounded-lg" />
                                    </a>
                                ) : c.file.audio ? (
                                    <audio controls src={c.file.url} className="mt-2 w-full">
                                        <track kind="captions" />
                                    </audio>
                                ) : (
                                    <a
                                        href={c.file.url}
                                        className="mt-1 inline-flex items-center gap-1 font-medium text-[#0b5f46] underline dark:text-emerald-200"
                                    >
                                        <Paperclip className="size-4" aria-hidden="true" /> {c.file.name}
                                    </a>
                                ))}
                        </div>
                    </li>
                ))}
            </ul>
            {canPost && <AddComment postUrl={postUrl} people={people} maxKilobytes={maxKilobytes} extra={extra} files={files} />}
        </>
    );
}

function AddComment({
    postUrl,
    people,
    maxKilobytes,
    extra,
    files,
}: {
    postUrl: string;
    people: Person[];
    maxKilobytes: number;
    extra: Record<string, number>;
    files: boolean;
}) {
    const form = useForm<{ body: string; file: File | null }>({ body: '', file: null });
    form.transform((data) => (files ? { ...data, ...extra } : { body: data.body, ...extra }));
    const fileRef = useRef<HTMLInputElement>(null);
    const [recording, setRecording] = useState<MediaRecorder | null>(null);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(postUrl, {
            preserveScroll: true,
            forceFormData: files,
            onSuccess: () => {
                form.reset();
                if (fileRef.current) fileRef.current.value = '';
            },
        });
    };
    const voice = async () => {
        if (recording) {
            recording.stop();
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const rec = new MediaRecorder(stream);
            const parts: Blob[] = [];
            rec.ondataavailable = (e) => parts.push(e.data);
            rec.onstop = () => {
                stream.getTracks().forEach((t) => t.stop());
                form.setData('file', new File(parts, 'voice-note.webm', { type: 'audio/webm' }));
                setRecording(null);
            };
            rec.start();
            setRecording(rec);
        } catch {
            alert('Allow the microphone to record a voice note.');
        }
    };
    const mention = (name: string) =>
        form.setData('body', `${form.data.body}${form.data.body && !form.data.body.endsWith(' ') ? ' ' : ''}@${name.split(' ')[0]} `);

    return (
        <form onSubmit={submit} className="bg-card space-y-2 rounded-2xl border p-3" aria-label="Add a comment">
            <Textarea
                rows={2}
                aria-label="Comment"
                placeholder="Write a comment"
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
            />
            <div className="flex flex-wrap gap-1" aria-label="Mention">
                {people.map((p) => (
                    <button key={p.id} type="button" className="bg-muted min-h-8 rounded-full px-2.5 text-xs" onClick={() => mention(p.name)}>
                        @{p.name.split(' ')[0]}
                    </button>
                ))}
            </div>
            {form.data.file && <p className="text-muted-foreground text-xs">Attached: {form.data.file.name}</p>}
            <InputError message={form.errors.body ?? form.errors.file} />
            <div className="flex flex-wrap items-center gap-2">
                {files && (
                    <>
                        <input
                            ref={fileRef}
                            type="file"
                            className="sr-only"
                            id={`file-${postUrl}`}
                            accept="image/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt"
                            onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                        />
                        <Button asChild type="button" variant="outline" size="sm">
                            <label htmlFor={`file-${postUrl}`} className="cursor-pointer">
                                <Paperclip className="size-4" aria-hidden="true" /> Photo or file
                            </label>
                        </Button>
                        {typeof window !== 'undefined' && 'MediaRecorder' in window && (
                            <Button type="button" variant={recording ? 'destructive' : 'outline'} size="sm" onClick={voice}>
                                <Mic className="size-4" aria-hidden="true" /> {recording ? 'Stop' : 'Voice note'}
                            </Button>
                        )}
                        <span className="text-muted-foreground text-xs">Up to {Math.round(maxKilobytes / 1024)} MB</span>
                    </>
                )}
                <Button type="submit" size="sm" className="ml-auto" disabled={form.processing || (!form.data.body && !form.data.file)}>
                    Send
                </Button>
            </div>
        </form>
    );
}
