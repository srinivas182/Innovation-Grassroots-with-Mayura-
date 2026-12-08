import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export interface Column<T> {
    key: string;
    header: string;
    cell: (row: T) => ReactNode;
    className?: string;
}

export interface ResponsiveTableProps<T> {
    caption: string;
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string | number;
    className?: string;
}

/** Data table that scrolls sideways inside its own box on narrow screens. */
export function ResponsiveTable<T>({ caption, columns, rows, rowKey, className }: ResponsiveTableProps<T>) {
    return (
        <div tabIndex={0} role="region" aria-label="Scrollable table" className={cn('bg-card overflow-x-auto rounded-2xl border', className)}>
            <table className="w-full min-w-[520px] border-collapse text-sm">
                <caption className="sr-only">{caption}</caption>
                <thead>
                    <tr className="bg-surface text-muted-foreground text-left text-xs">
                        {columns.map((c) => (
                            <th key={c.key} scope="col" className={cn('px-4 py-3 font-semibold', c.className)}>
                                {c.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={rowKey(row)} className="border-t">
                            {columns.map((c) => (
                                <td key={c.key} className={cn('px-4 py-3', c.className)}>
                                    {c.cell(row)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
