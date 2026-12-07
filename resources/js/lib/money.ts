/** Formats cents as South African rand, e.g. R1 234.50. */
export const rand = (cents: number, decimals = 2) =>
    `R${new Intl.NumberFormat('en-ZA', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(cents / 100)}`;
