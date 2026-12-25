import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useEffect } from 'react';
import SapConfirmationController from '@/actions/App/Http/Controllers/SapConfirmationController';
import SapImportController from '@/actions/App/Http/Controllers/SapImportController';
import type { FilterOption } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { ColumnForm } from '@/components/sap/column-form';
import type { SapField } from '@/components/sap/column-form';
import { RowCard } from '@/components/sap/row-card';
import { CountTabs } from '@/components/shipments/count-tabs';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/sap';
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
        /** Of the last time the clear matches were confirmed. */
        rowsToSave: number;
        rowsDone: number;
        rowsChanged: number;
        /** Not after the first saved row. */
        canChange: boolean;
        canConfirm: boolean;
    };
    columns: FilterOption[];
    fields: SapField[];
    mapping: Record<string, string>;
    counts: { result: SapMatchResult; label: string; total: number }[];
    /** What is listed: a tab, a result, or blank for all rows. */
    filter: string;
    /** The number of rows in each tab. Null until the file is compared. */
    open: Record<string, number> | null;
    /** The clear matches that replace a different saved value. */
    replacing: number;
    /** Null until the file is compared. */
    rows: Paginated<SapRow> | null;
};

const tabs = [
    { value: '', label: 'All' },
    { value: 'confirm', label: 'To confirm' },
    { value: 'decide', label: 'To decide' },
    { value: 'done', label: 'Saved' },
];

const reloaded = ['rows', 'filter', 'counts', 'open', 'replacing'];

const formatNumber = (value: number) => value.toLocaleString('en-US');

export default function SapShow({
    upload,
    columns,
    fields,
    mapping,
    counts,
    filter,
    open,
    replacing,
    rows,
}: Props) {
    const { start, stop } = usePoll(2000, {}, { autoStart: false });

    useEffect(() => {
        if (upload.isInProgress) {
            start();
        }

        return stop;
    }, [upload.isInProgress, start, stop]);

    const filterUrl = (value: string) =>
        show.url(upload.id, { query: { show: value || undefined } });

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
                    {upload.canChange && upload.status !== 'SAVING' && (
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
                    )}
                </div>

                <div role="status">
                    {upload.isInProgress && <Progress upload={upload} />}
                </div>

                {!upload.isInProgress && upload.error && (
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
                    upload.canChange &&
                    upload.status !== 'NEEDS_COLUMNS' &&
                    columns.length > 0 && (
                        <details className="rounded-xl border bg-card">
                            <summary className="cursor-pointer p-4 text-sm font-medium">
                                Columns that were read
                            </summary>
                            <div className="border-t p-4">{columnForm}</div>
                        </details>
                    )}

                {rows && open && (
                    <>
                        <Confirm
                            upload={upload}
                            open={open}
                            replacing={replacing}
                        />

                        <nav aria-label="Rows by result">
                            <ul className="grid grid-cols-2 gap-3 @xl:grid-cols-3 @4xl:grid-cols-6">
                                {counts.map(({ result, label, total }) => (
                                    <li key={result} className="grid">
                                        <Link
                                            href={filterUrl(
                                                filter === result ? '' : result,
                                            )}
                                            only={reloaded}
                                            preserveState
                                            preserveScroll
                                            aria-current={
                                                filter === result
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={cn(
                                                'flex flex-col justify-between rounded-xl border bg-card p-4 hover:bg-accent',
                                                filter === result &&
                                                    'border-primary ring-1 ring-primary',
                                            )}
                                        >
                                            <span className="text-sm text-muted-foreground">
                                                {label}
                                            </span>{' '}
                                            <span className="text-2xl font-semibold tabular-nums">
                                                {formatNumber(total)}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </nav>

                        <CountTabs
                            label="Rows by what is left to do"
                            tabs={tabs}
                            counts={open}
                            current={filter}
                            url={filterUrl}
                            only={reloaded}
                        />

                        {rows.data.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                No rows here.
                            </p>
                        ) : (
                            <>
                                <ul className="divide-y rounded-xl border bg-card">
                                    {rows.data.map((row) => (
                                        <RowCard
                                            key={row.id}
                                            row={row}
                                            uploadId={upload.id}
                                            canDecide={upload.canConfirm}
                                        />
                                    ))}
                                </ul>
                                <Pagination page={rows} only={['rows']} />
                            </>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

SapShow.layout = {
    breadcrumbs: [{ title: 'SAP upload', href: index() }],
};

function Confirm({
    upload,
    open,
    replacing,
}: {
    upload: Props['upload'];
    open: Record<string, number>;
    replacing: number;
}) {
    const { confirm: clear, decide } = open;

    return (
        <section className="grid gap-3 rounded-xl border bg-card p-4 text-sm">
            {upload.rowsChanged > 0 && (
                <p role="status">
                    {formatNumber(upload.rowsChanged)}{' '}
                    {upload.rowsChanged === 1 ? 'row was' : 'rows were'} not
                    saved in the last confirm, because the STO or container
                    changed after the comparison. They are compared again below.
                </p>
            )}
            <p>
                Compared {upload.checkedAt}.{' '}
                {clear > 0
                    ? `${formatNumber(clear)} ${clear === 1 ? 'row has' : 'rows have'} one clear match.`
                    : 'There are no clear matches left to confirm.'}
                {replacing > 0 &&
                    ` In ${formatNumber(replacing)} of them, the value in SAP replaces a different saved value.`}
                {decide > 0 &&
                    ` ${formatNumber(decide)} ${decide === 1 ? 'row needs' : 'rows need'} your choice. Open them one by one in the To decide tab.`}
            </p>
            {!upload.canConfirm && clear + decide > 0 && (
                <p className="text-muted-foreground">
                    Saving needs the permissions to manage trips and STOs.
                </p>
            )}
            {upload.canConfirm && clear > 0 && (
                <Form
                    {...SapConfirmationController.form(upload.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Confirm {formatNumber(clear)} clear{' '}
                            {clear === 1 ? 'match' : 'matches'}
                        </Button>
                    )}
                </Form>
            )}
        </section>
    );
}

function Progress({ upload }: { upload: Props['upload'] }) {
    const isSaving = upload.status === 'SAVING';
    const total = isSaving ? upload.rowsToSave : upload.totalRows;
    const done = isSaving ? upload.rowsDone : upload.checkedRows;
    const isCounting = total > 0;

    return (
        <div className="grid gap-3 rounded-xl border bg-card p-4 text-sm">
            <p className="flex items-center gap-2 font-medium">
                <Spinner />
                {upload.status === 'QUEUED'
                    ? 'Waiting to be read'
                    : isCounting
                      ? `${isSaving ? 'Saved' : 'Compared'} ${formatNumber(done)} of ${formatNumber(total)} rows`
                      : 'Reading the file'}
            </p>
            {isCounting && (
                <progress
                    aria-label={isSaving ? 'Rows saved' : 'Rows compared'}
                    className="h-2 w-full accent-primary"
                    value={done}
                    max={total}
                />
            )}
            <p className="text-muted-foreground">
                {upload.status === 'QUEUED' || (isSaving && done === 0)
                    ? 'If this does not move after a minute, the queue worker is not running. Ask the admin to start it.'
                    : `You can leave this page. The ${isSaving ? 'rows are still saved' : 'file is still read'}.`}
            </p>
        </div>
    );
}
