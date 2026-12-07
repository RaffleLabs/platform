import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({ code: '', recovery_code: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.login'), { onFinish: () => reset() });
    };

    return (
        <AuthLayout
            title="Enter your sign-in code"
            description={
                recovery
                    ? 'Enter one of the recovery codes you saved when you set up two-factor sign-in.'
                    : 'Open your authenticator app and enter the 6-digit code for RaffleLabs.'
            }
        >
            <Head title="Sign-in code" />
            <form onSubmit={submit} className="space-y-6">
                {recovery ? (
                    <div className="grid gap-2">
                        <Label htmlFor="recovery_code">Recovery code</Label>
                        <Input
                            id="recovery_code"
                            autoComplete="off"
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value)}
                            autoFocus
                        />
                        <InputError message={errors.recovery_code} />
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <Label htmlFor="code">Code</Label>
                        <Input
                            id="code"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={7}
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            autoFocus
                        />
                        <InputError message={errors.code} />
                    </div>
                )}
                <Button className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Sign in
                </Button>
                <button
                    type="button"
                    className="text-muted-foreground w-full text-center text-sm underline underline-offset-4"
                    onClick={() => {
                        setRecovery(!recovery);
                        reset();
                    }}
                >
                    {recovery ? 'Use a code from my app instead' : 'Lost your phone? Use a recovery code'}
                </button>
            </form>
        </AuthLayout>
    );
}
