import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useId, useState } from 'react';
import MasterDataController from '@/actions/App/Http/Controllers/Admin/MasterDataController';
import { ActiveField } from '@/components/active-field';
import { ChoiceSelect } from '@/components/choice-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { MasterDataField, MasterDataList, MasterRecord } from '@/types';

type Props = {
    list: MasterDataList;
    fields: MasterDataField[];
    /** The record to edit. Leave out to add one. */
    record?: MasterRecord;
    trigger: ReactNode;
};

export function RecordFormDialog({ list, fields, record, trigger }: Props) {
    const [open, setOpen] = useState(false);
    const id = useId();

    const form = record
        ? MasterDataController.update.form({
              list: list.key,
              record: record.id,
          })
        : MasterDataController.store.form(list.key);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {record ? 'Edit' : 'Add'} {list.singular}
                    </DialogTitle>
                    <DialogDescription>
                        {record
                            ? 'The new details also show on older records that use it.'
                            : 'It can be chosen in forms as soon as you add it.'}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...form}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={() => setOpen(false)}
                    disableWhileProcessing
                    className="grid min-w-0 gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            {fields.map((field) => (
                                <RecordField
                                    key={field.name}
                                    id={`${id}-${field.name}`}
                                    field={field}
                                    initialValue={
                                        record?.values[field.name] ?? ''
                                    }
                                    error={errors[field.name]}
                                />
                            ))}

                            <ActiveField
                                id={`${id}-active`}
                                initialActive={record?.active ?? true}
                                disabled={record?.builtIn}
                                help={
                                    record?.builtIn
                                        ? 'The system uses this status, so it stays active.'
                                        : 'Untick to hide it from new forms. Older records keep it.'
                                }
                                error={errors.is_active}
                            />

                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {record
                                        ? 'Save changes'
                                        : `Add ${list.singular}`}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function RecordField({
    id,
    field,
    initialValue,
    error,
}: {
    id: string;
    field: MasterDataField;
    initialValue: string;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {field.label}
                {!field.required && (
                    <span className="font-normal text-muted-foreground">
                        (optional)
                    </span>
                )}
            </Label>
            {field.choices ? (
                <ChoiceSelect
                    id={id}
                    name={field.name}
                    choices={field.choices}
                    savedValue={initialValue}
                    defaultValue={initialValue || undefined}
                    required={field.required}
                    invalid={!!error}
                />
            ) : (
                <Input
                    id={id}
                    name={field.name}
                    defaultValue={initialValue}
                    required={field.required}
                    maxLength={field.max ?? undefined}
                    autoComplete="off"
                    aria-invalid={!!error}
                    aria-describedby={`${id}-error`}
                />
            )}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
