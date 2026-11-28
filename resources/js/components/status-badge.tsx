import { Badge } from '@/components/ui/badge';
import { type Operator } from '@/types';

const labels: Record<Operator['status'], string> = { onboarding: 'Onboarding', live: 'Live', paused: 'Paused', suspended: 'Suspended' };

export function StatusBadge({ status }: { status: Operator['status'] }) {
    return <Badge variant={status === 'live' ? 'default' : status === 'suspended' ? 'destructive' : 'secondary'}>{labels[status]}</Badge>;
}
