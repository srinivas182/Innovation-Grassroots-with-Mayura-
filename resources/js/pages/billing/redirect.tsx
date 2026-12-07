import { Head } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

import { Button } from '@/components/ui/button';

/** Posts the signed payment form to the gateway (PayFast, Ozow). */
export default function GatewayRedirect({ url, fields }: { url: string; fields: Record<string, string> }) {
    const ref = useRef<HTMLFormElement>(null);
    useEffect(() => {
        ref.current?.submit();
    }, []);

    return (
        <div className="flex min-h-screen items-center justify-center p-6">
            <Head title="Taking you to payment" />
            <form ref={ref} method="POST" action={url} className="space-y-3 text-center">
                {Object.entries(fields).map(([k, v]) => (
                    <input key={k} type="hidden" name={k} value={v} />
                ))}
                <p>Taking you to the secure payment page…</p>
                <Button type="submit">Continue</Button>
            </form>
        </div>
    );
}
