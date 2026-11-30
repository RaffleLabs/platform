import { cva, type VariantProps } from 'class-variance-authority';
import * as React from 'react';

import { cn } from '@/lib/utils';

const badgeVariants = cva(
    'inline-flex items-center gap-1.5 rounded-full border px-2 py-[3px] text-xs leading-4 font-semibold whitespace-nowrap',
    {
        variants: {
            variant: {
                default: 'border-transparent bg-[rgba(180,240,60,.1)] text-[#b4f03c]',
                secondary: 'border-transparent bg-foreground/[.06] text-[#a1a5ad]',
                destructive: 'border-transparent bg-[rgba(248,113,113,.1)] text-[#f87171]',
                outline: 'border-foreground/10 text-muted-foreground',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

export interface BadgeProps extends React.HTMLAttributes<HTMLDivElement>, VariantProps<typeof badgeVariants> {}

function Badge({ className, variant, ...props }: BadgeProps) {
    return <div className={cn(badgeVariants({ variant }), className)} {...props} />;
}

export { Badge, badgeVariants };
