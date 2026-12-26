import { EditableField } from '@/components/shipments/editable-field';
import { update } from '@/routes/shipments';
import { details } from '@/routes/stos';
import type { Choice, EditableTrip, LoadedSto, ShipmentDetails } from '@/types';

type FieldConfig = {
    label: string;
    type?: 'text' | 'date' | 'time' | 'textarea';
    required?: boolean;
};

const configs = {
    month: { label: 'Month', required: true },
    booking_date: { label: 'Booking date', type: 'date' },
    date_dispatched: { label: 'Date dispatched', type: 'date' },
    atd: { label: 'ATD', type: 'date' },
    ata_port: { label: 'ATA port', type: 'date' },
    discharged_date: { label: 'Discharged date', type: 'date' },
    delivered_date: { label: 'Delivered date', type: 'date' },
    plate_number: { label: 'Plate #' },
    trucker_id: { label: 'Trucker' },
    warehouse_status_id: { label: 'Status at warehouse', required: true },
    dispatch_schedule: { label: 'Dispatch schedule', type: 'date' },
    call_time_from: { label: 'Call time from', type: 'time' },
    call_time_to: { label: 'Call time to', type: 'time' },
    remarks: { label: 'Remarks', type: 'textarea' },
    dispatch_remarks: { label: 'Dispatch remarks', type: 'textarea' },
    shipping_line_id: { label: 'Shipping line' },
    vessel: { label: 'Vessel' },
    cv_ref: { label: 'CV Ref.' },
    booking_no: { label: 'Booking no.' },
    first_leg_sd_ref: { label: 'SD Ref. (1st leg)' },
    sd_ref: { label: 'SD Ref. (2nd leg)' },
    shipment_mode_id: { label: 'Shipment mode' },
    etd: { label: 'ETD', type: 'date' },
    eta_port: { label: 'ETA port', type: 'date' },
    latest_etd: { label: 'Latest ETD', type: 'date' },
    latest_eta_port: { label: 'Latest ETA port', type: 'date' },
    notes: { label: 'Notes', type: 'textarea' },
} satisfies Record<string, FieldConfig>;

export type ShipmentFieldName = keyof typeof configs;

const arrivals: ShipmentFieldName[] = [
    'ata_port',
    'discharged_date',
    'delivered_date',
];

export const fieldConfig = (name: ShipmentFieldName): FieldConfig =>
    configs[name];

export const fieldLabel = (name: ShipmentFieldName) => configs[name].label;

/**
 * One detail of a trip. When the user may change it, it saves by itself, or with
 * the Save button on a page with drafts.
 */
export function ShipmentField({
    shipment,
    name,
    choices,
}: {
    shipment: Pick<ShipmentDetails, 'id' | 'version' | 'fields' | 'editable'>;
    name: ShipmentFieldName;
    choices: Record<string, Choice[]>;
}) {
    const config: FieldConfig = configs[name];
    const { value, text } = shipment.fields[name];

    return (
        <EditableField
            {...config}
            value={value}
            text={text}
            choices={choices[name]}
            editable={shipment.editable.includes(name)}
            needsReason={arrivals.includes(name) && value !== ''}
            url={update.url(shipment.id)}
            body={(next) => ({ version: shipment.version, [name]: next })}
            errorKey={name}
            draftKey={`trips.${shipment.id}.details.${name}`}
        />
    );
}

const stoConfigs = {
    critical_rdd: { label: 'CRITICAL-RDD', type: 'textarea' },
    sto_date: { label: 'STO date', type: 'date' },
    transmittal_date: { label: 'Transmittal date', type: 'date' },
    plan_to_dispatch_transmittal: { label: 'Plan to dispatch transmittal' },
    source_area: { label: 'Source area' },
    weeks_cover: { label: 'Weeks cover' },
    str_ref: { label: 'STR Ref.' },
} satisfies Record<string, FieldConfig>;

export type StoFieldName = keyof typeof stoConfigs;

export const stoFieldLabel = (name: StoFieldName) => stoConfigs[name].label;

/** One detail of a loaded STO. It is also changed in its other containers. */
export function StoField({
    shipment,
    sto,
    name,
}: {
    shipment: EditableTrip;
    sto: EditableTrip['stos'][number];
    name: StoFieldName;
}) {
    const { label, type }: FieldConfig = stoConfigs[name];

    return (
        <EditableField
            label={
                shipment.stos.length > 1 ? `${label}, STO ${sto.number}` : label
            }
            type={type}
            {...sto.fields[name]}
            editable={shipment.editableSto.includes(name)}
            url={details.url(sto.id)}
            body={(next) => ({ version: sto.version, [name]: next })}
            errorKey={name}
            draftKey={`stos.${sto.id}.details.${name}`}
        />
    );
}

export function DrField({
    sto,
    dr,
}: {
    sto: LoadedSto;
    dr: LoadedSto['drs'][number];
}) {
    return (
        <EditableField
            label={`DR # of STO ${sto.number}`}
            value={dr.number ?? ''}
            text={dr.number ?? 'To follow'}
            editable
            url={details.url(sto.id)}
            body={(next) => ({
                version: sto.version,
                dr: { id: dr.id, dr_number: next },
            })}
            errorKey="dr"
        />
    );
}
