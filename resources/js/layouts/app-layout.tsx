import { Shell } from '@/components/shell/shell';
import { type BreadcrumbItem } from '@/types';

interface AppLayoutProps {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

export default function AppLayout({ children, breadcrumbs }: AppLayoutProps) {
    return <Shell breadcrumbs={breadcrumbs}>{children}</Shell>;
}
