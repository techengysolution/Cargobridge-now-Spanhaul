import InputError from '@/Components/InputError';

export default function FormField({ label, error, required = false, hint = '', className = '', children }) {
    return <label className={className}><span>{label} {required && <b>*</b>}</span>{children}{hint && <small className="form-hint">{hint}</small>}<InputError message={error}/></label>;
}
