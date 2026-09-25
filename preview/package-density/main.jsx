/* Renders the real package row six times, with the real stylesheet, so the
   height an importer actually lives with can be measured. */
import { createRoot } from 'react-dom/client';
import { useState } from 'react';
import CustomerPackageRow from '@/Components/CustomerPackageRow';

/* The app supplies Ziggy's route() globally; outside it, the component cannot
   render without a stand-in. Kept deliberately dumb — the harness is measuring
   height, not generating URLs. */
globalThis.route = (name, params) => `/stub/${name}/${params ?? ''}`;

const base = {
    shipping_method: 'air',
    company: { name: 'Goldfileds Translog' },
    batch: { reference: 'SH-0007', estimated_arrival_at: '2026-10-12T00:00:00Z' },
    photos: [],
};

const PACKAGES = [
    { ...base, id: 1, courier_tracking_number: '9823019410490', internal_package_id: 'CGH-260925-001', description: 'Mixed household goods', current_status: 'received_verified_china', actual_weight: 12.5, expected_quantity: 2, updated_at: '2026-09-25', secure_token: 't1' },
    { ...base, id: 2, courier_tracking_number: '131147069470', internal_package_id: 'CGH-260925-002', description: 'Sealed brown carton', current_status: 'package_expected', actual_weight: null, expected_quantity: 1, updated_at: '2026-09-25', secure_token: 't2' },
    { ...base, id: 3, courier_tracking_number: '435322492298732', internal_package_id: 'CGH-260924-014', description: 'Yiwu sundries', current_status: 'in_transit', shipping_method: 'sea', actual_weight: 88, expected_quantity: 3, updated_at: '2026-09-24', secure_token: 't3' },
    { ...base, id: 4, courier_tracking_number: '777000111222', internal_package_id: 'CGH-260920-003', description: 'Auto parts', current_status: 'ready_for_collection', actual_weight: 40.2, expected_quantity: 1, updated_at: '2026-09-20', secure_token: 't4' },
    // the tall case the owner was looking at: a carton with warehouse photos
    { ...base, id: 5, courier_tracking_number: '555111222333', internal_package_id: 'CGH-260918-007', description: 'Kitchenware', current_status: 'received_verified_china', actual_weight: 33, expected_quantity: 4, updated_at: '2026-09-18', secure_token: 't5',
      photos: [
          { id: 'p1', url: 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==' },
          { id: 'p2', url: 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==' },
      ] },
    { ...base, id: 6, courier_tracking_number: '909090909090', internal_package_id: 'CGH-260915-002', description: 'Fabrics', current_status: 'delivered', actual_weight: 21, expected_quantity: 1, updated_at: '2026-09-15', secure_token: 't6' },
    /* Six photos, so the "+2" button is real. The component used to call the
       parent page's setPhotoView() on exactly this branch — invisible to a
       two-photo row. If it grows back, this row now walks into it. */
    { ...base, id: 7, courier_tracking_number: '444555666777', internal_package_id: 'CGH-260910-011', description: 'Six-photo carton', current_status: 'received_verified_china', actual_weight: 9, expected_quantity: 1, updated_at: '2026-09-10', secure_token: 't7',
      photos: [1, 2, 3, 4, 5, 6].map(n => ({ id: `p${n}`, url: 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==' })) },
];

function Harness() {
    const [openPhotos, setOpenPhotos] = useState(null);

    return (
        <section className="customer-packages-card" style={{ margin: 0 }}>
            <div className="customer-package-list">
                {PACKAGES.map(pkg => (
                    <CustomerPackageRow
                        key={pkg.id}
                        pkg={pkg}
                        photosOpen={openPhotos === pkg.id}
                        /* One row as a multi-company importer sees it, so the cost of
                           that extra chip is measured rather than assumed. */
                        showCompany={pkg.id === 3}
                        onTogglePhotos={() => setOpenPhotos(openPhotos === pkg.id ? null : pkg.id)}
                        onEdit={() => {}}
                        onOpenPhoto={photo => { window.__lastOpenedPhoto = photo?.id; }}
                    />
                ))}
            </div>
        </section>
    );
}

createRoot(document.getElementById('root')).render(<Harness />);
