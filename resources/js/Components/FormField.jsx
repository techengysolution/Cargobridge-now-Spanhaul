import InputError from '@/Components/InputError';

export default function FormField({ label, error, required = false, className = '', children }) {
    return <label className={className}><span>{label} {required && <b>*</b>}</span>{children}<InputError message={error}/></label>;
}
