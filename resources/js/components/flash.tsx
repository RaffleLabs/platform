import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** The success message after a save, and the form-level error (e.g. Verity refusing a close). */
export function Flash() {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    return (
        <>
            {flash?.success && (
                <div
                    role="status"
                    className="rise rounded-[10px] border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-100"
                >
                    {flash.success}
                </div>
            )}
            {(errors?.competition || errors?.session) && (
                <div role="alert" className="rise rounded-[10px] border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-sm text-red-200">
                    {errors.competition ?? errors.session}
                </div>
            )}
        </>
    );
}
