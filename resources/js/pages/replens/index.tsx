import { Form, Head, Link } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import ReplenController from '@/actions/App/Http/Controllers/ReplenController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show } from '@/routes/replens';
import { index as shipments } from '@/routes/shipments';

type Upload = {
    id: number;
    fileName: string;
    user: string;
    date: string;
    /** Null until the user confirms the import. */
    stosAdded: number | null;
    containersAdded: number | null;
};

export default function ReplensIndex({ uploads }: { uploads: Upload[] }) {
    return (
        <>
            <Head title="Upload replen" />

            <div className="flex min-w-0 flex-1 flex-col gap-6 p-4">
                <div className="[&>header]:mb-0">
                    <Heading
                        title="Upload replen"
                        description="Adds the STOs, DRs and items, and one container for each # of CV or # of trips"
                    />
                </div>

                <Form
                    {...ReplenController.store.form()}
                    className="grid max-w-xl gap-4 rounded-xl border bg-card p-4"
                >
                    {({ errors, processing, progress }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="file">
                                    Replen or toller loading plan, in Excel
                                </Label>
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
                                    You see what will be added before anything
                                    is saved.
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
                                {progress?.percentage === 100
                                    ? 'Reading the file'
                                    : 'Upload and check'}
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
                                        </p>
                                    </div>
                                    {upload.stosAdded === null ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link href={show(upload.id)}>
                                                Not imported yet, check it
                                            </Link>
                                        </Button>
                                    ) : (
                                        <p className="tabular-nums">
                                            {upload.stosAdded} STOs,{' '}
                                            {upload.containersAdded} containers
                                            added
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

ReplensIndex.layout = {
    breadcrumbs: [
        { title: 'STO monitoring', href: shipments() },
        { title: 'Upload replen', href: index() },
    ],
};
