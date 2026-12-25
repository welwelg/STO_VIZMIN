<?php

namespace App\Actions\Sap;

use App\Enums\SapField;
use App\Models\SapColumnTitle;

/**
 * Remembers which column titles the user chose, and which known titles were not
 * used, for the next file.
 *
 * @phpstan-import-type SapColumn from FindSapColumns
 */
class RememberSapColumns
{
    /**
     * @param  list<SapColumn>  $columns
     * @param  array<string, string>  $mapping  The column letter of each SapField.
     */
    public function handle(array $columns, array $mapping): void
    {
        $fields = array_flip($mapping);
        $titles = [];

        foreach ($columns as ['letter' => $letter, 'title' => $title]) {
            $title = SapField::cleanTitle($title);

            // Of two columns with the same title, the chosen one counts.
            if ($title !== '') {
                $titles[$title] = ['title' => $title, 'field' => $fields[$letter] ?? $titles[$title]['field'] ?? null];
            }
        }

        SapColumnTitle::query()->upsert(array_values($titles), ['title'], ['field']);
    }
}
