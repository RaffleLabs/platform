import { cn } from '@/lib/utils';
import { type CompetitionStatus } from '@/types';

const labels: Record<CompetitionStatus, string> = {
    draft: 'Draft',
    scheduled: 'Scheduled',
    live: 'Live',
    sold_out: 'Sold out',
    paused: 'Paused',
    closed: 'To draw',
    drawn: 'Drawn',
    carried: 'Carried over',
    void: 'Void',
    cancelled: 'Cancelled',
};

const tones: Record<CompetitionStatus, string> = {
    draft: 'pill-grey',
    scheduled: 'pill-blue',
    live: 'pill-green pill-live',
    sold_out: 'pill-lime',
    paused: 'pill-amber',
    closed: 'pill-amber',
    drawn: 'pill-grey',
    carried: 'pill-grey',
    void: 'pill-red',
    cancelled: 'pill-red',
};

export const competitionStatusLabels = labels;

/** A competition's stage as a status pill (AdminCompetitions). Live ones pulse. */
export function CompetitionStatusBadge({ status, className }: { status: CompetitionStatus; className?: string }) {
    return <span className={cn('pill', tones[status] ?? 'pill-grey', className)}>{labels[status] ?? status}</span>;
}
