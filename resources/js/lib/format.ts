const zone = 'Europe/London';

/** "Sat 24 Dec, 20:00" in UK time. */
export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('en-GB', {
        timeZone: zone,
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** "24 Dec 2026" in UK time. */
export function formatDate(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('en-GB', { timeZone: zone, day: 'numeric', month: 'short', year: 'numeric' });
}

export function formatNumber(n: number): string {
    return n.toLocaleString('en-GB');
}
