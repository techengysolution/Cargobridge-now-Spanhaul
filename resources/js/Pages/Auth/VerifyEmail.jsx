import PrimaryButton from '@/Components/PrimaryButton';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { tu } from '@/Hooks/useI18n';

export default function VerifyEmail({ status }) {
    const { post, processing } = useForm({});

    const submit = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    return (
        <GuestLayout>
            <Head title={tu("Email Verification")} />
            <h1 className="internal-auth-title">{tu("Verify your email")}</h1>

            <div className="mb-4 text-sm text-gray-600">{tu("Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn't receive the email, we will gladly send you another.")}{' '}</div>

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-sm font-medium text-green-600">{tu("A new verification link has been sent to the email address you provided during registration.")}{' '}</div>
            )}

            <form onSubmit={submit}>
                <div className="mt-4 flex items-center justify-between">
                    <PrimaryButton type="submit" disabled={processing}>{tu("Resend Verification Email")}{' '}</PrimaryButton>

                    <Link
                        href={route('logout')}
                        method="post"
                        as="button"
                        className="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2"
                    >{tu("Log Out")}{' '}</Link>
                </div>
            </form>
        </GuestLayout>
    );
}
