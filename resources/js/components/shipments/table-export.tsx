import { Form, usePoll } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useEffect } from 'react';
import TableExportController from '@/actions/App/Http/Controllers/TableExportController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber } from '@/lib/trip-counts';

/** A large file that is made in the background. */
export type ExportFile = {
    id: number;
    name: string;
    rows: number;
    status: 'QUEUED' | 'READY' | 'FAILED';
    date: string;
};

type Props = {
    /** The filters of the page, so the file has the same rows. */
    query: Record<string, string>;
    isLarge: boolean;
    isEmpty: boolean;
    file: ExportFile | null;
};

export function TableExport({ query, isLarge, isEmpty, file }: Props) {
    const isPreparing = file?.status === 'QUEUED';
    const { start, stop } = usePoll(
        3000,
        { only: ['export'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (isPreparing) {
            start();
        }

        return stop;
    }, [isPreparing, start, stop]);

    return (
        <div className="grid justify-items-start gap-2 @2xl:justify-items-end">
            {isLarge ? (
                <Form
                    {...TableExportController.store.form({ query })}
                    options={{ preserveScroll: true }}
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing || isPreparing}
                            >
                                {processing ? <Spinner /> : <Download />}
                                Export to Excel
                            </Button>
                            <InputError message={errors.export} />
                        </>
                    )}
                </Form>
            ) : (
                !isEmpty && (
                    <Button variant="outline" asChild>
                        <a href={TableExportController.show.url({ query })}>
                            <Download />
                            Export to Excel
                        </a>
                    </Button>
                )
            )}
            <div role="status" className="text-sm wrap-anywhere">
                {file && <FileStatus file={file} />}
            </div>
        </div>
    );
}

function FileStatus({ file }: { file: ExportFile }) {
    if (file.status === 'FAILED') {
        return (
            <p className="text-red-700 dark:text-red-400">
                The large file could not be made. Export it again, or choose
                fewer rows.
            </p>
        );
    }

    if (file.status === 'QUEUED') {
        return (
            <p className="flex items-center gap-2 text-muted-foreground">
                <Spinner />
                Preparing {formatNumber(file.rows)} rows. You can leave this
                page and come back.
            </p>
        );
    }

    return (
        <p>
            <a
                href={TableExportController.download.url(file.id)}
                className="font-medium underline underline-offset-4"
            >
                Download {file.name}
            </a>
            <span className="text-muted-foreground">
                , {formatNumber(file.rows)} rows, {file.date}
            </span>
        </p>
    );
}
