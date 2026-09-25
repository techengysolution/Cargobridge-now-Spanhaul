import OperationsLayout from '@/Layouts/OperationsLayout';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeading } from '@/Components/ProductUI';
import { Head, usePage } from '@inertiajs/react';
import DeleteUserForm from './Partials/DeleteUserForm';
import LanguageForm from './Partials/LanguageForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';
import { tu } from '@/Hooks/useI18n';

export default function Edit({ mustVerifyEmail, status, canDeleteAccount = true }) {
    const role = usePage().props.auth.user?.role;
    const Layout = role === 'system_admin' ? OwnerLayout : OperationsLayout;

    return (
        <Layout>
            <Head title={tu("My account")} />
            <PageHeading
                eyebrow={tu("Account & security")}
                title={tu("My account")}
                description={tu("Keep your profile, sign-in email and password up to date.")}
            />

            <div className="profile-stack">
                <div className="panel profile-panel">
                    <UpdateProfileInformationForm
                        mustVerifyEmail={mustVerifyEmail}
                        status={status}
                    />
                </div>

                <div className="panel profile-panel">
                    <UpdatePasswordForm />
                </div>

                {/* Language sits with the account, not with a single screen: the
                    China and Ghana teams work in the same portal in two languages. */}
                <div className="panel profile-panel">
                    <LanguageForm />
                </div>

                {canDeleteAccount && (
                    <div className="panel profile-panel profile-danger-panel">
                        <DeleteUserForm />
                    </div>
                )}
            </div>
        </Layout>
    );
}
