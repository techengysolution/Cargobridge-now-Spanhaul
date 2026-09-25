/* Mounts the real ImporterPicker with a realistic list, in a real browser, so
   the check can type into it the way a person at the rack does. */
import { createRoot } from 'react-dom/client';
import { useState } from 'react';
import ImporterPicker from '@/Components/ImporterPicker';

const IMPORTERS = [
    { id: 3, name: 'Naomi Tetteh', customer_code: 'C-0001', shipping_mark: 'GT(NAOMI-ACCRA-003)', phone: '0208070559' },
    { id: 4, name: 'Joshua Binka', customer_code: 'C-0004', shipping_mark: 'GT(JOSHUA-ACCRA-004)', phone: '+2335492533' },
    { id: 5, name: 'Joshua Binka', customer_code: 'C-0005', shipping_mark: 'GT(JOSHUA-TESHIE-005)', phone: '233549253380' },
    { id: 6, name: 'Kwame Mensah', customer_code: 'C-0006', shipping_mark: 'GT(KWAME-TEMA-006)', phone: '0244556677' },
    { id: 7, name: '李伟 (Li Wei)', customer_code: 'C-0007', shipping_mark: 'GT(LIWEI-GZ-007)', phone: '0209988776' },
];

function Harness() {
    const [value, setValue] = useState('');
    window.__chosen = value;

    return (
        <div style={{ maxWidth: 420 }}>
            <label style={{ display: 'block', fontSize: 14, marginBottom: 6 }}>
                Importer <b style={{ color: '#B4232A' }}>*</b>
            </label>
            <ImporterPicker
                id="harness-picker"
                importers={IMPORTERS}
                value={value}
                onChange={id => { setValue(id); window.__chosen = id; }}
            />
            <p id="chosen-value" style={{ fontSize: 13, color: '#6F767D' }}>chosen: {value || '(none)'}</p>
        </div>
    );
}

createRoot(document.getElementById('root')).render(<Harness />);
