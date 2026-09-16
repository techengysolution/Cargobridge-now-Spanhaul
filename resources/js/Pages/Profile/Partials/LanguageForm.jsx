import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PrimaryButton } from '@/Components/ProductUI';
import { t } from '@/Hooks/useI18n';

/* ════════════════════════════════════════════════════════════════════
   Language preference for staff accounts — the China team and the Ghana
   team share one portal and read it in two languages.

   The switcher in the top bar changes this screen right now; this control
   is the durable choice that follows the person to any device. It posts to
   the existing profile endpoint (PATCH profile.update) so one validation
   path covers name, email and language alike.
   ════════════════════════════════════════════════════════════════════ */

export default function LanguageForm() {
    const page = usePage().props;
    const user = page.auth?.user;
    const available = page.i18n?.available ?? [];
    const [locale, setLocale] = useState(user?.preferred_locale || page.i18n?.locale || 'en');
    const [saving, setSaving] = useState(false);

    if (available.length < 2 || !user) return null;

    const save = event => {
        event.preventDefault();
        setSaving(true);
        router.patch(
            route('profile.update'),
            { name: user.name, email: user.email, preferred_locale: locale },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <section>
            <header>
                <h2 className="text-lg font-medium text-gray-900">
                    {t('account.language_title', null, 'Interface language')}
                </h2>
                <p className="mt-1 text-sm text-gray-600">
                    {t('account.language_hint', null, 'Choose the language your screens and shipment updates use. Shipment texts to your customers follow each customer’s own choice, not yours.')}
                </p>
            </header>

            <form className="form-grid" style={{ marginTop: 14 }} onSubmit={save}>
                <label className="span-2">
                    <span>{t('account.current', null, 'Current language')}</span>
                    <select value={locale} onChange={e => setLocale(e.target.value)}>
                        {available.map(item => (
                            <option key={item.code} value={item.code}>
                                {item.native} · {item.name}
                            </option>
                        ))}
                    </select>
                </label>
                <div className="form-actions span-2">
                    <PrimaryButton type="submit" disabled={saving}>
                        {t('account.save', null, 'Save language')}
                    </PrimaryButton>
                </div>
            </form>
        </section>
    );
}
