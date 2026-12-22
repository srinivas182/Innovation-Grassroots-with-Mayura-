/**
 * S28 Phone numbers as people type them: only digits (and a leading + for international numbers), never longer than
 * the country allows, spaced for reading.
 *
 * - South Africa, after the +27 prefix shown beside the box: 9 digits ("82 123 4567"), or 10 with the leading 0.
 * - South Africa, typed in full ("082 123 4567" or "+27 82 123 4567"): the same limits.
 * - International (investors abroad, mentor references abroad): "+" then up to 15 digits (ITU E.164).
 */
export function typeMobile(raw: string, international = false): string {
    if (international) {
        const digits = raw.replace(/\D/g, '').slice(0, 15);
        return digits === '' ? (raw.trim().startsWith('+') ? '+' : '') : `+${digits}`;
    }
    let digits = raw.replace(/\D/g, '');
    if (raw.trim().startsWith('+') || digits.startsWith('27')) {
        digits = digits.replace(/^27/, '').slice(0, 9);
        return digits === '' ? '+27' : `+27 ${spaceSouthAfrican(digits)}`;
    }
    digits = digits.slice(0, digits.startsWith('0') ? 10 : 9);
    return digits.startsWith('0') ? `0${spaceSouthAfrican(digits.slice(1))}` : spaceSouthAfrican(digits);
}

/** "821234567" → "82 123 4567". */
function spaceSouthAfrican(nine: string): string {
    return [nine.slice(0, 2), nine.slice(2, 5), nine.slice(5, 9)].filter(Boolean).join(' ');
}

/** True when a South African mobile has all its digits (9 after +27, or 10 with the leading 0). */
export function completeSouthAfricanMobile(value: string): boolean {
    const digits = value.replace(/\D/g, '').replace(/^27/, '');
    return /^0?[6-8]\d{8}$/.test(digits);
}
