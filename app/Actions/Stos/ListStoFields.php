<?php

namespace App\Actions\Stos;

use App\Models\Sto;
use App\Models\StoItem;
use Illuminate\Support\Collection;

class ListStoFields
{
    /**
     * The details of an STO that can change in place, with the value for the
     * form and the text to show. A replen file gives the Weeks Cover per item,
     * so an STO without its own shows that of its items.
     *
     * @param  Collection<int, StoItem>  $items
     * @return array<string, array{value: string, text: string|null}>
     */
    public function handle(Sto $sto, Collection $items): array
    {
        $fields = [];

        foreach (['critical_rdd', 'source_area', 'plan_to_dispatch_transmittal', 'weeks_cover', 'str_ref'] as $field) {
            $value = $sto->getAttribute($field);
            $fields[$field] = ['value' => (string) $value, 'text' => $value];
        }

        $fields['weeks_cover']['text'] ??= StoItem::weeksCoverOf($items);

        foreach (['sto_date', 'transmittal_date'] as $field) {
            $date = $sto->getAttribute($field);
            $fields[$field] = ['value' => (string) $date?->format('Y-m-d'), 'text' => $date?->format('M j, Y')];
        }

        return $fields;
    }
}
