import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import * as React from 'react';

import { cn } from '@/lib/utils';

const buttonVariants = cva(
    'inline-flex items-center justify-center gap-[7px] whitespace-nowrap rounded-[9px] border text-[13px] font-semibold transition-[background-color,border-color,color,box-shadow,transform] duration-150 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-[15px] [&_svg]:shrink-0 cursor-pointer',
    {
        variants: {
            variant: {
                default:
                    'border-primary bg-primary text-primary-foreground shadow-[inset_0_1px_0_rgba(255,255,255,.35),0_6px_20px_rgba(180,240,60,.18)] hover:border-[#c6f86a] hover:bg-[#c6f86a] hover:shadow-[inset_0_1px_0_rgba(255,255,255,.35),0_8px_28px_rgba(180,240,60,.3)]',
                destructive: 'border-[rgba(248,113,113,.3)] bg-[rgba(248,113,113,.1)] text-[#f87171] hover:bg-[rgba(248,113,113,.18)]',
                outline: 'border-input bg-secondary text-foreground shadow-[inset_0_1px_0_rgba(255,255,255,.04)] hover:border-foreground/15 hover:bg-hover',
                secondary: 'border-input bg-secondary text-foreground shadow-[inset_0_1px_0_rgba(255,255,255,.04)] hover:border-foreground/15 hover:bg-hover',
                ghost: 'border-transparent text-muted-foreground hover:bg-foreground/5 hover:text-foreground',
                link: 'border-transparent text-accent-ink underline-offset-4 hover:underline',
            },
            size: {
                default: 'h-[34px] px-3',
                sm: 'h-7 rounded-[7px] px-[9px] text-xs',
                lg: 'h-10 px-4 text-sm',
                icon: 'size-[34px]',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
    asChild?: boolean;
}

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(({ className, variant, size, asChild = false, ...props }, ref) => {
    const Comp = asChild ? Slot : 'button';
    return <Comp className={cn(buttonVariants({ variant, size, className }))} ref={ref} {...props} />;
});
Button.displayName = 'Button';

export { Button, buttonVariants };
