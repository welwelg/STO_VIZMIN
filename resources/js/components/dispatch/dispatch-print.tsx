import type { DispatchTrip } from '@/types';

const formatNumber = (value: number) => value.toLocaleString('en-US');

const columns = [
    'Plate #',
    'Trucker',
    'Schedule',
    'Call time',
    'CV Ref.',
    'Route',
    'Vessel',
    'Mode',
    'Booking date',
    'Status',
    'Remarks',
    'Qty',
];

const showsRemarks = (trip: DispatchTrip) => 'remarks' in trip.fields;

/** The plan on paper: one row per trip, with its items below. */
export function DispatchPrint({
    title,
    details,
    trips,
}: {
    title: string;
    /** The filters, and which page of the list this is. */
    details: string;
    trips: DispatchTrip[];
}) {
    // The server leaves out the remarks when the user may not see them.
    const titles = columns.filter(
        (column) => column !== 'Remarks' || trips.some(showsRemarks),
    );

    return (
        <section className="hidden bg-white text-black print:block">
            <style>{'@page { size: A4 landscape; margin: 10mm; }'}</style>
            <h1 className="text-lg font-semibold">{title}</h1>
            <p className="text-xs">{details}</p>

            <table className="mt-3 w-full border-collapse text-left text-[9px] leading-tight [&_td]:border [&_td]:border-black/50 [&_td]:p-1 [&_td]:align-top [&_th]:border [&_th]:border-black/50 [&_th]:p-1">
                <thead>
                    <tr>
                        {titles.map((column) => (
                            <th key={column} scope="col">
                                {column}
                            </th>
                        ))}
                    </tr>
                </thead>
                {trips.map((trip) => (
                    <PrintedTrip key={trip.id} trip={trip} />
                ))}
            </table>
        </section>
    );
}

function PrintedTrip({ trip }: { trip: DispatchTrip }) {
    const text = (name: string) => trip.fields[name].text;
    const callTime = [text('call_time_from'), text('call_time_to')]
        .filter(Boolean)
        .join(' to ');

    return (
        <tbody>
            <tr className="break-inside-avoid break-after-avoid font-semibold">
                <td>{text('plate_number')}</td>
                <td>{text('trucker_id')}</td>
                <td>{text('dispatch_schedule')}</td>
                <td>{callTime}</td>
                <td>{trip.cvRef}</td>
                <td>
                    {trip.plants.join(', ')} to {trip.destinations.join(', ')}
                </td>
                <td>{text('vessel')}</td>
                <td>{text('shipment_mode_id')}</td>
                <td>{text('booking_date')}</td>
                <td>{text('warehouse_status_id')}</td>
                {showsRemarks(trip) && (
                    <td className="whitespace-pre-line">
                        {[text('dispatch_remarks'), text('remarks')]
                            .filter(Boolean)
                            .join('\n')}
                    </td>
                )}
                <td className="text-right">{formatNumber(trip.quantity)}</td>
            </tr>
            {trip.items.map((item) => (
                <tr key={item.id} className="break-inside-avoid">
                    <td colSpan={2} className="whitespace-nowrap">
                        STO {item.sto}
                    </td>
                    <td colSpan={2} className="whitespace-nowrap">
                        DR {item.dr ?? 'to follow'}
                    </td>
                    <td colSpan={2}>{item.code}</td>
                    <td colSpan={showsRemarks(trip) ? 5 : 4}>
                        {item.description}
                    </td>
                    <td className="text-right">
                        {formatNumber(item.quantity)}
                    </td>
                </tr>
            ))}
        </tbody>
    );
}
