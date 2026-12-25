import { useForm } from '@inertiajs/react';
import SapImportController from '@/actions/App/Http/Controllers/SapImportController';
import { ChoiceSelect } from '@/components/choice-select';
import type { FilterOption } from '@/components/filter-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

export type SapField = { name: string; label: string; required: boolean };

type Props = {
    uploadId: number;
    fields: SapField[];
    columns: FilterOption[];
    /** The column letter of each field that is known. */
    mapping: Record<string, string>;
};

/** Select items cannot be blank, so this stands in for no column. */
const NO_COLUMN = 'none';

export function ColumnForm({ uploadId, fields, columns, mapping }: Props) {
    const {
        data,
        setData,
        transform,
        submit,
        processing,
        errors,
        clearErrors,
    } = useForm<Record<string, string>>(
        Object.fromEntries(
            fields.map(({ name, required }) => [
                name,
                mapping[name] ?? (required ? '' : NO_COLUMN),
            ]),
        ),
    );

    transform((values) =>
        Object.fromEntries(
            Object.entries(values).map(([name, letter]) => [
                name,
                letter === NO_COLUMN ? '' : letter,
            ]),
        ),
    );

    const choices = columns.map((column) => ({ ...column, active: true }));

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                submit(SapImportController.update(uploadId));
            }}
        >
            <div className="grid gap-4 @lg:grid-cols-2 @4xl:grid-cols-3">
                {fields.map(({ name, label, required }) => (
                    <div
                        key={name}
                        className="grid min-w-0 content-start gap-2"
                    >
                        <Label htmlFor={name}>
                            {label}
                            {!required && ' (optional)'}
                        </Label>
                        <ChoiceSelect
                            id={name}
                            choices={
                                required
                                    ? choices
                                    : [
                                          {
                                              value: NO_COLUMN,
                                              label: 'Not in the file',
                                              active: true,
                                          },
                                          ...choices,
                                      ]
                            }
                            savedValue=""
                            invalid={!!errors[name]}
                            value={data[name]}
                            onValueChange={(letter) => {
                                setData(name, letter);
                                clearErrors(name);
                            }}
                        />
                        <InputError
                            id={`${name}-error`}
                            role="alert"
                            message={errors[name]}
                        />
                    </div>
                ))}
            </div>
            <Button type="submit" disabled={processing} className="w-fit">
                {processing && <Spinner />}
                Use these columns
            </Button>
        </form>
    );
}
