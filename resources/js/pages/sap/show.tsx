import { Form, Head, usePoll } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useEffect } from 'react';
import SapImportController from '@/actions/App/Http/Controllers/SapImportController';
import type { FilterOption } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { ColumnForm } from '@/components/sap/column-form';
import type { SapField } from '@/components/sap/column-form';
import { RowCard } from '@/components/sap/row-card';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/sap';
import type {
    Paginated,
    SapImportStatus,
    SapMatchResult,
    SapRow,
} from '@/types';

type Props = {
    upload: {
        id: number;
        fileName: string;
        user: string;
        date: string;
        status: SapImportStatus;
        isInProgress: boolean;
        sheet: string | null;
        /** Visible sheets with data that were not read. */
        otherSheets: string[];
        totalRows: number;
        checkedRows: number;
        checkedAt: string | null;
        error: string | null;
    };
    columns: FilterOption[];
    fields: SapField[];
    mapping: Record<string, string>;
    counts: { result: SapMatchResult; label: string; total: number }[];
    askedTrips: number;
    /** Null until the file is compared. */
    rows: Paginated<SapRow> | null;
};

const formatNumber = (value: number) => value.toLocaleString('en-US');

export default function SapShow({
    upload,
    columns,
    fields,
    mapping,
    counts,
    askedTrips,
    rows,
}: Props) {
    const { start, stop } = usePoll(2000, {}, { autoStart: false });

    useEffect(() => {
        if (upload.isInProgress) {
            start();
        }

        return stop;
    }, [upload.isInProgress, start, stop]);

    const columnForm = (
        <ColumnForm
            // The suggested columns arrive after the file is read.
            key={JSON.stringify(mapping)}
            uploadId={upload.id}
            fields={fields}
            columns={columns}
            mapping={mapping}
        />
    );

    return (
        <>
            <Head title="Compare with SAP" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4 wrap-anywhere [&>header]:mb-0">
                    <Heading
                        title="Compare with SAP"
                        description={`${upload.fileName}${upload.sheet ? `, sheet ${upload.sheet}` : ''}. Uploaded ${upload.date} by ${upload.user}.`}
                    />
                    <Form {...SapImportController.destroy.form(upload.id)}>
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                            >
                                Remove this upload
                            </Button>
                        )}
                    </Form>
                </div>

                <div role="status">
                    {upload.isInProgress && <Progress upload={upload} />}
                </div>

                {upload.status === 'FAILED' && (
                    <p
                        role="alert"
                        className="flex items-start gap-2 rounded-xl border border-red-600 p-4 text-sm dark:border-red-400"
                    >
                        <CircleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {upload.error}
                    </p>
                )}

                {!upload.isInProgress && upload.otherSheets.length > 0 && (
                    <p className="rounded-xl border bg-editable p-4 text-sm wrap-anywhere">
                        Only sheet {upload.sheet} is read. Not included:{' '}
                        {upload.otherSheets.join(', ')}.
                    </p>
                )}

                {upload.status === 'NEEDS_COLUMNS' && (
                    <section className="grid gap-4 rounded-xl border bg-card p-4">
                        <div className="grid gap-1">
                            <h3 className="font-semibold">
                                Which column is which?
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Some column titles are not known yet. Choose
                                them once, and the next file will not ask again.
                            </p>
                        </div>
                        {columnForm}
                    </section>
                )}

                {!upload.isInProgress &&
                    upload.status !== 'NEEDS_COLUMNS' &&
                    columns.length > 0 && (
                        <details className="rounded-xl border bg-card">
                            <summary className="cursor-pointer p-4 text-sm font-medium">
                                Columns that were read
                            </summary>
                            <div className="border-t p-4">{columnForm}</div>
                        </details>
                    )}

                {rows && (
                    <>
                        <dl className="grid grid-cols-2 gap-3 @xl:grid-cols-3 @4xl:grid-cols-6">
                            {counts.map(({ result, label, total }) => (
                                <div
                                    key={result}
                                    className="rounded-xl border bg-card p-4"
                                >
                                    <dt className="text-sm text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="text-2xl font-semibold tabular-nums">
                                        {formatNumber(total)}
                                    </dd>
                                </div>
                            ))}
                        </dl>

                        <p className="text-sm text-muted-foreground">
                            Compared {upload.checkedAt}. Nothing was changed in
                            the STOs and containers.
                            {askedTrips > 0 &&
                                ` For ${formatNumber(askedTrips)} ${askedTrips === 1 ? 'row' : 'rows'}, you will need to say which trip it is.`}
                        </p>

                        <ul className="divide-y rounded-xl border bg-card">
                            {rows.data.map((row) => (
                                <RowCard key={row.line} row={row} />
                            ))}
                        </ul>

                        <Pagination page={rows} only={['rows']} />
                    </>
                )}
            </div>
        </>
    );
}

SapShow.layout = {
    breadcrumbs: [{ title: 'SAP upload', href: index() }],
};

function Progress({ upload }: { upload: Props['upload'] }) {
    const isCounting = upload.totalRows > 0;

    return (
        <div className="grid gap-3 rounded-xl border bg-card p-4 text-sm">
            <p className="flex items-center gap-2 font-medium">
                <Spinner />
                {upload.status === 'QUEUED'
                    ? 'Waiting to be read'
                    : isCounting
                      ? `Compared ${formatNumber(upload.checkedRows)} of ${formatNumber(upload.totalRows)} rows`
                      : 'Reading the file'}
            </p>
            {isCounting && (
                <progress
                    aria-label="Rows compared"
                    className="h-2 w-full accent-primary"
                    value={upload.checkedRows}
                    max={upload.totalRows}
                />
            )}
            <p className="text-muted-foreground">
                {upload.status === 'QUEUED'
                    ? 'If this does not move after a minute, the queue worker is not running. Ask the admin to start it.'
                    : 'You can leave this page. The file is still read.'}
            </p>
        </div>
    );
}
