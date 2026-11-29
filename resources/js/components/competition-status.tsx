import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { type CompetitionStatus } from '@/types';

const labels: Record<CompetitionStatus, string> = {
    draft: 'Draft',
    scheduled: 'Scheduled',
    live: 'On sale',
    sold_out: 'Sold out',
    paused: 'Paused',
    closed: 'Awaiting draw',
    drawn: 'Drawn',
    carried: 'Carried over',
    void: 'Void',
};

const tones: Record<CompetitionStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    scheduled: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    live: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    sold_out: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    paused: 'bg-muted text-muted-foreground',
    closed: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
    drawn: 'bg-foreground text-background',
    carried: 'bg-muted text-muted-foreground',
    void: 'bg-muted text-muted-foreground line-through',
};

export const competitionStatusLabels = labels;

export function CompetitionStatusBadge({ status, className }: { status: CompetitionStatus; className?: string }) {
    return (
        <Badge variant="secondary" className={cn('border-transparent font-medium', tones[status], className)}>
            {labels[status]}
        </Badge>
    );
}
