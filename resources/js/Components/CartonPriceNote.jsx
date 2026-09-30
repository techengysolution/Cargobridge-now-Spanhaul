import { tu } from '@/Hooks/useI18n';

/**
 * What the importer will be charged for one carton.
 *
 * It appears beside the fields that decide the number — the China receiving
 * desk and Ghana's cargo details — so the person holding the tape measure can
 * see what their measurement comes to. What it shows is the importer's price
 * only; the company's cost and margin are not in the data this component is
 * given, by design (owner, 30 September 2026).
 *
 * A carton that cannot be priced yet is not an error, so it is not rendered as
 * one: it says why, in a sentence, in the same quiet style as the rest of the
 * page. "Not priced yet" is information; a blank is a doubt.
 */
export default function CartonPriceNote({ price, compact = false }) {
    if (!price) return null;

    const money = value =>
        `${price.currency} ${Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    if (price.priced) {
        /* The arithmetic, in the order the bill states it: the volume this
           carton contributes, times the rate its group is billed at. */
        const working = price.rate_in_cedis
            ? `${price.cbm.toFixed(3)} CBM × ${money(price.rate_in_cedis)} ${tu("per CBM")}`
            : price.group_charge
                ? tu("Its share of the agreed price for this group, by volume.")
                : null;

        return (
            <div className="carton-price" data-carton-price={price.amount}>
                <span className="carton-price-label">{tu("Importer's price")}</span>
                <strong>{money(price.amount)}</strong>
                {!compact && working && <small>{working}{price.group ? ` · ${price.group}` : ''}</small>}
                {compact && price.group && <small>{price.group}</small>}
            </div>
        );
    }

    const reason =
        price.reason === 'no_measure'
            ? tu("Not priced yet — this carton has no measurements.")
            : price.reason === 'no_group'
                ? tu("Not priced yet — this carton is not on a bill.")
                : tu("Not priced yet — the rate for this group has not been set.");

    return (
        <div className="carton-price unpriced" data-carton-price="none">
            <span className="carton-price-label">{tu("Importer's price")}</span>
            <small>{reason}</small>
        </div>
    );
}
