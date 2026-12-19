import { Check, Copy } from 'lucide-react';
import { useState } from 'react';

/** QA GE-045 A long registration fingerprint, shortened for reading, with the whole value one click away. */
export function Fingerprint({ value }: { value: string }) {
    const [copied, setCopied] = useState(false);
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    return (
        <span className="inline-flex items-center gap-1 align-middle">
            <code className="bg-muted rounded px-1.5 py-0.5 font-mono text-[11px]" title={value}>
                {value.length > 20 ? `${value.slice(0, 10)}…${value.slice(-8)}` : value}
            </code>
            <button
                type="button"
                onClick={copy}
                className="hover:bg-muted text-muted-foreground inline-flex size-7 items-center justify-center rounded-md"
                aria-label={copied ? 'Fingerprint copied' : 'Copy the full fingerprint'}
            >
                {copied ? <Check className="size-3.5" aria-hidden /> : <Copy className="size-3.5" aria-hidden />}
            </button>
        </span>
    );
}
