import { SearchSelect } from '@/components/search-select';

export interface CampusOption {
    id: number;
    label: string;
    province: string;
    kind: string;
    taken: boolean;
}

interface Props {
    id?: string;
    campuses: CampusOption[];
    value: number | null;
    onChange: (id: number) => void;
    /** Province slug to list first, e.g. the one chosen earlier. */
    province?: string;
    invalid?: boolean;
    /** Campus ambassadors: one a campus, so campuses with an ambassador cannot be chosen. Students can choose any campus. */
    forAmbassador?: boolean;
}

/** S27 Choose a university or TVET campus by typing part of its name. */
export default function CampusPicker({ id, campuses, value, onChange, province, invalid, forAmbassador = false }: Props) {
    const options = [...campuses]
        .sort((a, b) => Number(b.province === province) - Number(a.province === province))
        .map((c) => ({
            value: String(c.id),
            label: c.label,
            // "UJ", "TUT", "UKZN": the capitals of the institution's name.
            keywords: (c.label.split(' · ')[0].match(/\b[A-Z]/g) ?? []).join(''),
            hint: forAmbassador && c.taken ? 'Has an ambassador' : c.kind === 'tvet' ? 'TVET' : 'University',
            disabled: forAmbassador && c.taken,
        }));

    return (
        <div className="space-y-1.5">
            <SearchSelect
                id={id}
                options={options}
                value={value === null ? '' : String(value)}
                onChange={(v) => onChange(Number(v))}
                placeholder="Type your university, college or campus"
                invalid={invalid}
                empty="No campus matches. Try the town, or the short name such as UJ or TUT."
            />
            {forAmbassador && (
                <p className="text-muted-foreground text-xs">One ambassador a campus. Yours is held for you while HQ checks your details.</p>
            )}
        </div>
    );
}
