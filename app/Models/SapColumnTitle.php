<?php

namespace App\Models;

use App\Enums\SapField;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * What a user said a column title means, so the next file needs no answer.
 *
 * @property int $id
 * @property string $title As SapField::cleanTitle() gives it.
 * @property SapField|null $field Null when the column is not used.
 */
#[Fillable(['title', 'field'])]
class SapColumnTitle extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['field' => SapField::class];
    }
}
