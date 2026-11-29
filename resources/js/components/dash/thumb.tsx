import { cn } from '@/lib/utils';

/** A competition's picture, or a colour wash made from its title when it has none. */
export function Thumb({ url, title, className }: { url: string | null; title: string; className?: string }) {
    if (url) {
        return <img src={url} alt="" loading="lazy" className={cn('size-10 flex-none rounded-lg object-cover', className)} />;
    }
    const hue = hash(title) % 360;

    return (
        <span
            aria-hidden="true"
            className={cn('size-10 flex-none rounded-lg', className)}
            style={{
                background: `radial-gradient(120% 90% at 80% 0%, hsl(${hue} 85% 55% / .9), transparent 60%), linear-gradient(160deg, hsl(${(hue + 30) % 360} 40% 18%), #0e0f11 75%)`,
            }}
        />
    );
}

export function hash(s: string): number {
    let h = 0;
    for (let i = 0; i < s.length; i++) {
        h = (h * 31 + s.charCodeAt(i)) >>> 0;
    }

    return h;
}
