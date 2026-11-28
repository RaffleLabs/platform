/** Pence -> what an admin types in a price box ("1995", "2.49"); null -> empty (not set). */
export function penceToInput(pence: number | null | undefined): string {
    if (pence === null || pence === undefined) return '';
    return pence % 100 === 0 ? String(pence / 100) : (pence / 100).toFixed(2);
}

/** Pence -> display ("£1,995", "£2.49", "25p"). */
export function formatPence(pence: number | null | undefined, unset = 'Not set'): string {
    if (pence === null || pence === undefined) return unset;
    if (pence > 0 && pence < 100) return `${pence}p`;
    return '£' + (pence / 100).toLocaleString('en-GB', { minimumFractionDigits: pence % 100 === 0 ? 0 : 2, maximumFractionDigits: 2 });
}
