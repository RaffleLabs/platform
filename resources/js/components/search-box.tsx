import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

export function SearchBox({
    url,
    value,
    placeholder,
    extra = {},
}: {
    url: string;
    value: string;
    placeholder: string;
    extra?: Record<string, string>;
}) {
    const [q, setQ] = useState(value);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get(url, { ...extra, q }, { preserveState: true, replace: true });
    };
    return (
        <form onSubmit={submit} role="search" className="min-w-0 flex-1 sm:flex-none">
            <Input aria-label={placeholder} placeholder={placeholder} value={q} onChange={(e) => setQ(e.target.value)} className="w-full sm:w-64" />
        </form>
    );
}
