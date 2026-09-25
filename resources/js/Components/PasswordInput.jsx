import { useEffect, useRef, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

/**
 * Password input with a show/hide eye toggle.
 *
 * bare     – renders just the input + eye button as siblings (for existing
 *            flex wrappers such as .login-input).
 * default  – wraps the input in a relative span with an overlay eye button
 *            (works inside FormField grids and Tailwind forms alike).
 */
export default function PasswordInput({ bare = false, className = '', isFocused = false, ...props }) {
    const [visible, setVisible] = useState(false);
    const inputRef = useRef(null);

    useEffect(() => {
        if (isFocused) {
            inputRef.current?.focus();
        }
    }, [isFocused]);

    const input = (
        <input
            {...props}
            ref={inputRef}
            type={visible ? 'text' : 'password'}
            className={
                'rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500 ' +
                className
            }
        />
    );

    const eye = (
        <button
            type="button"
            className="password-eye"
            onClick={() => setVisible((v) => !v)}
            aria-label={visible ? tu("Hide password") : tu("Show password")}
            title={visible ? tu("Hide password") : tu("Show password")}
        >
            {visible ? <EyeOff size={16} /> : <Eye size={16} />}
        </button>
    );

    if (bare) {
        return <>{input}{eye}</>;
    }

    return <span className="password-input">{input}{eye}</span>;
}
