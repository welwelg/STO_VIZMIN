import { Form, Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import SameCvController from '@/actions/App/Http/Controllers/SameCvController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { show } from '@/routes/shipments';
import type { SameCv, ShipmentDetails } from '@/types';

type Props = {
    shipment: ShipmentDetails;
    sameCv: SameCv;
    canApprove: boolean;
};

/** Warns about the same CV on two containers of one month. It blocks nothing. */
export function SameCvReview({ shipment, sameCv, canApprove }: Props) {
    const { toReview, month, containers } = sameCv;

    const list = (
        <ul className="grid gap-1">
            {containers.map((container) => (
                <li key={container.id} className="wrap-anywhere">
                    <Link
                        href={show(container.id)}
                        className="font-medium underline underline-offset-4"
                    >
                        Trip {container.id}
                    </Link>
                    , {container.status}, STO {container.stos.join(', ')}
                </li>
            ))}
        </ul>
    );

    if (!toReview) {
        return (
            <div className="grid gap-1 text-sm text-muted-foreground">
                <p>Same CV in {month}, reviewed and approved:</p>
                {list}
            </div>
        );
    }

    return (
        <section
            aria-label="Same CV to review"
            className="grid gap-3 rounded-xl border border-amber-500 bg-amber-50 p-4 text-sm dark:bg-amber-950/40"
        >
            <div className="grid gap-1">
                <h3 className="flex items-center gap-2 font-semibold">
                    <TriangleAlert
                        aria-hidden="true"
                        className="size-4 shrink-0 text-amber-700 dark:text-amber-400"
                    />
                    To be reviewed: same CV in {month}
                </h3>
                <p>
                    {shipment.cvRef} is also on{' '}
                    {containers.length === 1
                        ? 'this container'
                        : 'these containers'}
                    :
                </p>
            </div>
            {list}
            {canApprove && (
                <Form
                    {...SameCvController.form(shipment.id)}
                    options={{ preserveScroll: true }}
                    className="grid justify-items-start gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <p>
                                If this is correct, approve it. If not, change
                                the CV Ref. below.
                            </p>
                            {[
                                shipment.id,
                                ...containers.map(({ id }) => id),
                            ].map((id) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name="containers[]"
                                    value={id}
                                />
                            ))}
                            <InputError message={errors.containers} />
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                Reviewed, approve
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </section>
    );
}
