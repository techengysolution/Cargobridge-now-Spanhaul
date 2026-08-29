/**
 * A shipping company's own logo, falling back to its initials.
 *
 * Companies upload a logo and pick a brand colour in their own settings, and
 * that same pair is shown to their importers. The control panel previously
 * ignored both and drew a generic coloured square for every company, so there
 * was no way to check what a company had actually published.
 *
 * logo_data is a base64 data URI already, so no extra request is made.
 */
export default function CompanyLogo({ company, size = 34, className = '' }) {
    const initials = (company?.name || '?')
        .split(' ')
        .filter(Boolean)
        .map((word) => word[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();

    const style = {
        width: size,
        height: size,
        flex: `0 0 ${size}px`,
        background: company?.brand_color || undefined,
        fontSize: Math.max(9, Math.round(size * 0.36)),
    };

    if (company?.logo_data) {
        return (
            <img
                src={company.logo_data}
                alt={`${company.name} logo`}
                className={`company-logo ${className}`}
                style={{ width: size, height: size, flex: `0 0 ${size}px` }}
            />
        );
    }

    return (
        <span
            className={`company-logo company-logo-initials ${className}`}
            style={style}
            aria-hidden="true"
        >
            {initials}
        </span>
    );
}
