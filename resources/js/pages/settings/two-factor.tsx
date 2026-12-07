import { Flash } from '@/components/flash';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import QRCode from 'qrcode';
import { FormEventHandler, useEffect, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Two-factor sign-in', href: '/settings/two-factor' }];

interface Props {
    enabled: boolean;
    required: boolean;
    setup: { secret: string; uri: string } | null;
    recoveryCodes: string[] | null;
    remainingCodes: number;
}

export default function TwoFactor({ enabled, required, setup, recoveryCodes, remainingCodes }: Props) {
    const confirm = useForm({ code: '' });
    const disable = useForm({ password: '' });
    const [qr, setQr] = useState<string | null>(null);

    useEffect(() => {
        if (!setup) {
            setQr(null);
            return;
        }
        QRCode.toDataURL(setup.uri, { width: 220, margin: 1 }).then(setQr, () => setQr(null));
    }, [setup]);

    const submitCode: FormEventHandler = (e) => {
        e.preventDefault();
        confirm.post(route('two-factor.confirm'), { preserveScroll: true, onFinish: () => confirm.reset('code') });
    };

    const submitDisable: FormEventHandler = (e) => {
        e.preventDefault();
        disable.delete(route('two-factor.destroy'), { preserveScroll: true, onFinish: () => disable.reset('password') });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Two-factor sign-in" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Two-factor sign-in"
                        description="As well as your password, sign in with a 6-digit code from an authenticator app on your phone, such as Google Authenticator, 1Password or Microsoft Authenticator."
                    />
                    <Flash />

                    {required && !enabled && (
                        <div role="alert" className="rounded-[10px] border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-sm">
                            RaffleLabs team accounts need two-factor sign-in before they can open the admin or an operator’s site.
                        </div>
                    )}

                    {enabled && (
                        <div className="space-y-4">
                            <p className="text-sm">
                                <span className="font-semibold text-emerald-500">On.</span> You’ll be asked for a code each time you sign in. You have{' '}
                                {remainingCodes} unused recovery {remainingCodes === 1 ? 'code' : 'codes'}.
                            </p>
                            <Button variant="outline" onClick={() => router.post(route('two-factor.recovery'), {}, { preserveScroll: true })}>
                                Make new recovery codes
                            </Button>
                        </div>
                    )}

                    {recoveryCodes && (
                        <div className="space-y-3 rounded-[10px] border p-4">
                            <p className="text-sm font-semibold">Your recovery codes</p>
                            <p className="text-muted-foreground text-sm">
                                Keep these somewhere safe, like a password manager. Each one signs you in once if you lose your phone. They won’t be
                                shown again.
                            </p>
                            <ul className="grid grid-cols-2 gap-1 font-mono text-sm">
                                {recoveryCodes.map((c) => (
                                    <li key={c}>{c}</li>
                                ))}
                            </ul>
                            <Button variant="outline" size="sm" onClick={() => navigator.clipboard?.writeText(recoveryCodes.join('\n'))}>
                                Copy codes
                            </Button>
                        </div>
                    )}

                    {!enabled && !setup && (
                        <Button onClick={() => router.post(route('two-factor.store'), {}, { preserveScroll: true })}>
                            Set up two-factor sign-in
                        </Button>
                    )}

                    {!enabled && setup && (
                        <div className="space-y-4">
                            <ol className="list-decimal space-y-1 pl-5 text-sm">
                                <li>Open your authenticator app and add an account.</li>
                                <li>Scan this QR code, or type in the key below it.</li>
                                <li>Enter the 6-digit code the app shows.</li>
                            </ol>
                            <div className="flex flex-wrap items-start gap-6">
                                <div className="grid size-[220px] place-items-center rounded-lg bg-white p-2">
                                    {qr ? <img src={qr} alt="QR code for your authenticator app" width={204} height={204} /> : null}
                                </div>
                                <div className="space-y-1">
                                    <p className="text-muted-foreground text-xs">Setup key</p>
                                    <p className="font-mono text-sm break-all select-all">{setup.secret}</p>
                                </div>
                            </div>
                            <form onSubmit={submitCode} className="flex max-w-sm flex-col gap-2">
                                <Label htmlFor="code">Code from your app</Label>
                                <div className="flex gap-2">
                                    <Input
                                        id="code"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        maxLength={7}
                                        value={confirm.data.code}
                                        onChange={(e) => confirm.setData('code', e.target.value)}
                                        autoFocus
                                    />
                                    <Button disabled={confirm.processing}>Turn on</Button>
                                </div>
                                <InputError message={confirm.errors.code} />
                            </form>
                            <Button variant="ghost" size="sm" onClick={() => router.post(route('two-factor.cancel'), {}, { preserveScroll: true })}>
                                Cancel
                            </Button>
                        </div>
                    )}

                    {enabled && !required && (
                        <form onSubmit={submitDisable} className="max-w-sm space-y-2 border-t pt-6">
                            <HeadingSmall title="Turn off two-factor sign-in" description="Enter your password to turn it off." />
                            <Input
                                type="password"
                                autoComplete="current-password"
                                placeholder="Password"
                                value={disable.data.password}
                                onChange={(e) => disable.setData('password', e.target.value)}
                            />
                            <InputError message={disable.errors.password} />
                            <Button variant="destructive" disabled={disable.processing}>
                                Turn off
                            </Button>
                        </form>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
