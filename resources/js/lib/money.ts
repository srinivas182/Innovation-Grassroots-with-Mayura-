import { usePage } from '@inertiajs/react';

/** Formats cents as South African rand, e.g. R1 234.50. */
export const rand = (cents: number, decimals = 2) =>
    `R${new Intl.NumberFormat('en-ZA', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(cents / 100)}`;

/** S9-C2 The investor's display currency, shared by the server when it is not the rand. */
export interface Fx {
    currency: string;
    symbol: string;
    zarPerUnit: number;
    asOf: string;
    manual: boolean;
}

const rands = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** Rand, followed by the investor's currency when they chose one: "R18 250 (≈ US$1 000)". */
export function formatMoney(n: number, fx: Fx | null | undefined): string {
    if (!fx || fx.zarPerUnit <= 0) {
        return rands(n);
    }
    const converted = n / fx.zarPerUnit;

    return `${rands(n)} (≈ ${fx.symbol}${new Intl.NumberFormat('en-ZA', { maximumFractionDigits: converted < 100 ? 2 : 0 }).format(converted)})`;
}

/** A formatter that shows amounts in rand and, for investors who chose one, their currency. */
export function useMoney(): (n: number) => string {
    const { fx } = usePage<{ fx?: Fx | null }>().props;

    return (n: number) => formatMoney(n, fx);
}
