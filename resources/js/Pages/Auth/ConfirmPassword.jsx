import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PasswordInput from '@/Components/PasswordInput';
import PrimaryButton from '@/Components/PrimaryButton';
import { PageHeading } from '@/Components/ProductUI';
import OperationsLayout from '@/Layouts/OperationsLayout';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, useForm, usePage } from '@inertiajs/react';
import { tu } from '@/Hooks/useI18n';

export default function ConfirmPassword() {
    const role = usePage().props.auth.user?.role;
    const Layout = role === 'system_admin' ? OwnerLayout : OperationsLayout;
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    const submit = event => {
        event.preventDefault();
        post(route('password.confirm'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <Layout>
            <Head title={tu("Confirm password")} />
            <PageHeading
                eyebrow={tu("Account security")}
                title={tu("Confirm your password")}
                description={tu("Re-enter your password before continuing to this secure area.")}
            />
            <div className="panel profile-panel confirm-password-panel">
                <form onSubmit={submit}>
                    <InputLabel htmlFor="password" value="Password" />
                    <PasswordInput
                        id="password"
                        name="password"
                        value={data.password}
                        className="mt-1 block w-full"
                        isFocused
                        autoComplete="current-password"
                        onChange={event => setData('password', event.target.value)}
                    />
                    <InputError message={errors.password} className="mt-2" />
                    <div className="mt-5 flex justify-end">
                        <PrimaryButton type="submit" disabled={processing}>{tu("Confirm")}</PrimaryButton>
                    </div>
                </form>
            </div>
        </Layout>
    );
}
