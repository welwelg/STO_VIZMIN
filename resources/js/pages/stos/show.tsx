import { Head, Link } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import Heading from '@/components/heading';
import { DeleteStoDialog } from '@/components/stos/delete-sto-dialog';
import { DrBadge } from '@/components/stos/dr-badge';
import { StoStatuses } from '@/components/stos/sto-statuses';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { edit, index } from '@/routes/stos';
import type { StoDetails, StoDr } from '@/types';

type Props = {
    sto: StoDetails;
    can: { update: boolean; delete: boolean };
};

export default function StoShow({ sto, can }: Props) {
    const details = [
        ['Source area', sto.sourceArea],
        ['STO date', sto.stoDate],
        ['Transmittal date', sto.transmittalDate],
        ['Plan to dispatch transmittal', sto.planToDispatchTransmittal],
        ['Weeks cover', sto.weeksCover],
        ['STR Ref.', sto.strRef],
    ];

    return (
        <>
            <Head title={`STO ${sto.number}`} />

            <div className="@container flex min-w-0 flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4 wrap-anywhere">
                    <div className="grid min-w-0 gap-2 [&>header]:mb-0">
                        <Heading
                            title={`STO ${sto.number}`}
                            description={`${sto.sourcePlant} to ${sto.destination}, ${sto.branch} branch`}
                        />
                        <StoStatuses statuses={sto.statuses} />
                    </div>
                    <div className="flex gap-2">
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link href={edit(sto.id)}>
                                    <Pencil />
                                    Edit
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <DeleteStoDialog
                                sto={sto}
                                trigger={
                                    <Button
                                        variant="outline"
                                        className="text-red-600 hover:text-red-600 dark:text-red-400 dark:hover:text-red-400"
                                    >
                                        <Trash2 />
                                        Delete
                                    </Button>
                                }
                            />
                        )}
                    </div>
                </div>

                <dl className="grid gap-x-6 gap-y-4 text-sm @md:grid-cols-2 @3xl:grid-cols-3">
                    {details.map(([label, value]) => (
                        <Detail key={label} label={label!} value={value} />
                    ))}
                    <Detail
                        label="CRITICAL-RDD"
                        value={sto.criticalRdd}
                        className="col-span-full"
                    />
                    <Detail
                        label="Notes"
                        value={sto.notes}
                        className="col-span-full"
                    />
                </dl>

                {sto.drs.map((dr) => (
                    <DrItems key={dr.id} dr={dr} />
                ))}
            </div>
        </>
    );
}

StoShow.layout = {
    breadcrumbs: [
        {
            title: 'STOs',
            href: index(),
        },
    ],
};

function Detail({
    label,
    value,
    className,
}: {
    label: string;
    value: string | null;
    className?: string;
}) {
    return (
        <div className={className}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 wrap-anywhere whitespace-pre-wrap">
                {value ?? <span className="text-muted-foreground">None</span>}
            </dd>
        </div>
    );
}

function DrItems({ dr }: { dr: StoDr }) {
    const total = dr.items.reduce((sum, item) => sum + item.quantity, 0);

    return (
        <section className="grid min-w-0 gap-3">
            <h3 className="flex flex-wrap items-center gap-2 font-medium">
                DR <DrBadge number={dr.number} />
            </h3>
            <div className="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-0 pl-4">Line</TableHead>
                            <TableHead>Item</TableHead>
                            <TableHead className="pr-4 text-right">
                                Quantity
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {dr.items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="pl-4 tabular-nums">
                                    {item.line}
                                </TableCell>
                                <TableCell className="wrap-anywhere whitespace-normal">
                                    <p className="font-medium">
                                        {item.product.code}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {item.product.description}
                                    </p>
                                    {item.weeksCover && (
                                        <p className="text-muted-foreground">
                                            Weeks cover{' '}
                                            {Number(item.weeksCover)}
                                        </p>
                                    )}
                                </TableCell>
                                <TableCell className="pr-4 text-right tabular-nums">
                                    {item.quantity.toLocaleString('en-US')}
                                </TableCell>
                            </TableRow>
                        ))}
                        <TableRow>
                            <TableCell colSpan={2} className="pl-4 font-medium">
                                Total
                            </TableCell>
                            <TableCell className="pr-4 text-right font-medium tabular-nums">
                                {total.toLocaleString('en-US')}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </section>
    );
}
