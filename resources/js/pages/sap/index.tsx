import { Form, Head, Link } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import SapImportController from '@/actions/App/Http/Controllers/SapImportController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show } from '@/routes/sap';
import type { SapImportStatus } from '@/types';

type Upload = {
    id: number;
    fileName: string;
    user: string;
    date: string;
    status: SapImportStatus;
    totalRows: number;
};

const statusLabels: Record<SapImportStatus, string> = {
    QUEUED: 'Waiting',
    READING: 'Reading',
    NEEDS_COLUMNS: 'Needs columns',
    READY: 'Compared',
    FAILED: 'Failed',
};

export default function SapIndex({ uploads }: { uploads: Upload[] }) {
    return (
        <>
            <Head title="SAP upload" />

            <div className="flex min-w-0 flex-1 flex-col gap-6 p-4">
                <div className="[&>header]:mb-0">
                    <Heading
                        title="SAP upload"
                        description="Compares the CV Ref., SD Ref. and DR numbers of SAP with the system"
                    />
                </div>

                <Form
                    {...SapImportController.store.form()}
                    className="grid max-w-xl gap-4 rounded-xl border bg-card p-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="file">SAP Excel file</Label>
                                <Input
                                    id="file"
                                    type="file"
                                    name="file"
                                    accept=".xlsx"
                                    required
                                    aria-invalid={!!errors.file}
                                    aria-describedby="file-help file-error"
                                />
                                <p
                                    id="file-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    This only shows what is different. It does
                                    not change any STO or container.
                                </p>
                                <InputError
                                    id="file-error"
                                    role="alert"
                                    message={errors.file}
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="w-fit"
                            >
                                {processing ? <Spinner /> : <FileUp />}
                                Upload and compare
                            </Button>
                        </>
                    )}
                </Form>

                <section className="grid gap-3">
                    <h3 className="font-semibold">Last uploads</h3>
                    {uploads.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No files uploaded yet.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border bg-card text-sm">
                            {uploads.map((upload) => (
                                <li
                                    key={upload.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium wrap-anywhere">
                                            {upload.fileName}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {upload.date}, {upload.user}
                                            {upload.status === 'READY' &&
                                                `, ${upload.totalRows.toLocaleString('en-US')} rows`}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <Badge
                                            variant={
                                                upload.status === 'FAILED'
                                                    ? 'destructive'
                                                    : 'secondary'
                                            }
                                        >
                                            {statusLabels[upload.status]}
                                        </Badge>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link href={show(upload.id)}>
                                                Open
                                                <span className="sr-only">
                                                    {upload.fileName}
                                                </span>
                                            </Link>
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

SapIndex.layout = {
    breadcrumbs: [{ title: 'SAP upload', href: index() }],
};
