import { LoaderCircle, LocateFixed, MapPin, Search } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

import { cn } from '@/lib/utils';

export interface FoundAddress {
    country: string | null;
    province: string | null;
    municipality_code: string | null;
    region: string | null;
    city: string | null;
    suburb: string | null;
    street: string | null;
    postal_code: string | null;
    display: string | null;
}

/**
 * S26 Part C One box for the address: type it and press Enter, or tap the location icon. S28: suggestions appear while
 * typing (South African addresses only, unless this person may live abroad). Our server looks it up once on
 * OpenStreetMap and the province, municipality, suburb and postal code are filled in below, where they stay editable.
 */
export function AddressBox({ abroad = false, onFound }: { abroad?: boolean; onFound: (a: FoundAddress) => void }) {
    const [query, setQuery] = useState('');
    const [busy, setBusy] = useState<'search' | 'locate' | null>(null);
    const [message, setMessage] = useState<{ tone: 'ok' | 'warn'; text: string } | null>(null);
    const [suggestions, setSuggestions] = useState<FoundAddress[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(-1);
    const listId = useId();
    const picked = useRef('');

    // Suggestions while typing: wait for a pause, ask our server (which caches), ignore answers to older text.
    useEffect(() => {
        const q = query.trim();
        if (q.length < 3 || q === picked.current) {
            setSuggestions([]);
            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            try {
                const res = await fetch(`/address-suggest?${new URLSearchParams({ q, ...(abroad ? { abroad: '1' } : {}) }).toString()}`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!res.ok) return;
                const body = (await res.json()) as { suggestions: FoundAddress[] };
                setSuggestions(body.suggestions ?? []);
                setActive(-1);
                setOpen(true);
            } catch {
                /* typing on, or offline: Enter still works */
            }
        }, 400);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query, abroad]);

    const choose = (a: FoundAddress) => {
        picked.current = a.display ?? '';
        setQuery(a.display ?? '');
        setSuggestions([]);
        setOpen(false);
        onFound(a);
        const gaps = [!a.postal_code && 'postal code', !a.municipality_code && !abroad && 'municipality', !a.street && 'street'].filter(Boolean);
        setMessage({
            tone: gaps.length ? 'warn' : 'ok',
            text: gaps.length ? `Please add the ${gaps.join(' and ')} below.` : 'Check the details below.',
        });
    };

    const lookup = async (params: Record<string, string>, kind: 'search' | 'locate') => {
        setBusy(kind);
        setMessage(null);
        try {
            const res = await fetch(`/address-lookup?${new URLSearchParams(params).toString()}`, { headers: { Accept: 'application/json' } });
            if (res.status === 429) {
                setMessage({ tone: 'warn', text: 'Too many look-ups. Wait a minute, or type the details below.' });
                return;
            }
            const body = (await res.json()) as { found: boolean; address?: FoundAddress; message?: string };
            if (body.found && body.address) {
                onFound(body.address);
                const gaps = [!body.address.postal_code && 'postal code', !body.address.municipality_code && !abroad && 'municipality'].filter(
                    Boolean,
                );
                setMessage({
                    tone: gaps.length ? 'warn' : 'ok',
                    text: `Found: ${body.address.display ?? 'your address'}.${gaps.length ? ` Please check the ${gaps.join(' and ')} below.` : ' Check the details below.'}`,
                });
            } else {
                setMessage({ tone: 'warn', text: body.message ?? 'We could not find that address. Type the details below.' });
            }
        } catch {
            setMessage({ tone: 'warn', text: 'The address look-up is not available right now. Type the details below.' });
        } finally {
            setBusy(null);
        }
    };

    const search = () => {
        if (query.trim().length >= 4) void lookup({ q: query.trim(), ...(abroad ? { abroad: '1' } : {}) }, 'search');
    };

    const locate = () => {
        if (!('geolocation' in navigator)) {
            setMessage({ tone: 'warn', text: 'This browser cannot share your location. Type your address instead.' });
            return;
        }
        setBusy('locate');
        navigator.geolocation.getCurrentPosition(
            (pos) => void lookup({ lat: String(pos.coords.latitude), lon: String(pos.coords.longitude) }, 'locate'),
            (error) => {
                setBusy(null);
                // S27 Say what to do: a blocked permission is fixed in the browser's site settings (the lock icon by the address).
                setMessage({
                    tone: 'warn',
                    text:
                        error.code === error.PERMISSION_DENIED
                            ? 'Location is blocked for this site. Tap the lock icon next to the web address, allow Location, then try again, or type your address.'
                            : error.code === error.TIMEOUT
                              ? 'Finding your location took too long. Try again outside or near a window, or type your address.'
                              : 'Your location could not be found. Check that location is on for your phone or computer, or type your address.',
                });
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
        );
    };

    return (
        <div className="grid gap-2">
            <label htmlFor="address-search" className="text-sm font-medium">
                Your address
            </label>
            <div className="border-input focus-within:ring-ring focus-within:ring-offset-background flex h-12 items-center rounded-md border focus-within:ring-2 focus-within:ring-offset-2">
                <Search className="text-muted-foreground ml-3 size-4 shrink-0" aria-hidden />
                <input
                    id="address-search"
                    type="search"
                    enterKeyHint="search"
                    autoComplete="street-address"
                    placeholder="Start typing your address"
                    value={query}
                    role="combobox"
                    aria-expanded={open && suggestions.length > 0}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    onChange={(e) => {
                        picked.current = '';
                        setMessage(null);
                        setQuery(e.target.value);
                    }}
                    onBlur={() => window.setTimeout(() => setOpen(false), 150)}
                    onFocus={() => suggestions.length && setOpen(true)}
                    onKeyDown={(e) => {
                        if (e.key === 'ArrowDown' && suggestions.length) {
                            e.preventDefault();
                            setOpen(true);
                            setActive((a) => Math.min(a + 1, suggestions.length - 1));
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            setActive((a) => Math.max(a - 1, 0));
                        } else if (e.key === 'Escape') {
                            setOpen(false);
                        } else if (e.key === 'Enter') {
                            e.preventDefault();
                            if (open && suggestions[active]) choose(suggestions[active]);
                            else search();
                        }
                    }}
                    className="placeholder:text-muted-foreground min-w-0 flex-1 bg-transparent px-2 text-base outline-hidden focus-visible:ring-0 focus-visible:outline-none md:text-sm"
                />
                {busy === 'search' && <LoaderCircle className="text-muted-foreground mr-2 size-4 animate-spin" aria-label="Looking up" />}
                <button
                    type="button"
                    onClick={locate}
                    disabled={busy !== null}
                    title="Use my location"
                    aria-label="Use my location"
                    className="text-primary hover:bg-primary/10 mr-1 flex h-10 items-center gap-1.5 rounded-md px-3 text-sm font-medium disabled:opacity-50"
                >
                    {busy === 'locate' ? (
                        <LoaderCircle className="size-4 animate-spin" aria-hidden />
                    ) : (
                        <LocateFixed className="size-4" aria-hidden />
                    )}
                    <span className="hidden sm:inline">Use my location</span>
                </button>
            </div>
            {open && suggestions.length > 0 && (
                <ul
                    id={listId}
                    role="listbox"
                    aria-label="Suggested addresses"
                    className="bg-popover relative z-30 -mt-1 overflow-hidden rounded-md border shadow-lg"
                >
                    {suggestions.map((a, i) => (
                        <li
                            key={`${a.display}-${i}`}
                            role="option"
                            aria-selected={i === active}
                            onPointerDown={(e) => e.preventDefault()}
                            onClick={() => choose(a)}
                            onMouseEnter={() => setActive(i)}
                            className={cn('flex cursor-pointer items-start gap-2 px-3 py-2.5 text-sm', i === active && 'bg-muted')}
                        >
                            <MapPin className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
                            <span>{a.display}</span>
                        </li>
                    ))}
                </ul>
            )}
            {message && (
                <p role="status" className={cn('text-xs', message.tone === 'ok' ? 'text-emerald-700' : 'text-amber-800')}>
                    {message.text}
                </p>
            )}
            <p className="text-muted-foreground text-xs">
                Choose a suggestion, or press Enter. Address data © OpenStreetMap. You can also fill in the boxes below yourself.
            </p>
        </div>
    );
}
