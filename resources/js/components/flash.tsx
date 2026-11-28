import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** The success message after a save, and the form-level error (e.g. Verity refusing a close). */
export function Flash() {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    return (
        <>
            {flash?.success && (
                <div role="status" className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm">
                    {flash.success}
                </div>
            )}
            {errors?.competition && (
                <div role="alert" className="border-destructive/30 bg-destructive/10 text-destructive rounded-lg border px-4 py-2 text-sm">
                    {errors.competition}
                </div>
            )}
        </>
    );
}
