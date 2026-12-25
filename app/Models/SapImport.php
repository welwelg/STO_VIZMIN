<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use App\Enums\SapImportStatus;
use Database\Factories\SapImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One uploaded SAP file. Reading it only fills sap_import_rows. No STO or
 * container changes.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $user_name As it was at the time.
 * @property string $file_name
 * @property string $path In the private storage.
 * @property string $file_hash Tells when the same file is uploaded again.
 * @property SapImportStatus $status
 * @property string|null $sheet The sheet that is read.
 * @property list<string>|null $other_sheets Visible sheets that are not read.
 * @property int|null $title_row
 * @property list<array{letter: string, title: string}>|null $columns
 * @property array<string, string>|null $mapping The column letter of each SapField.
 * @property int $total_rows
 * @property int $checked_rows
 * @property string|null $error
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 */
#[Fillable([
    'user_id', 'user_name', 'file_name', 'path', 'file_hash', 'status', 'sheet', 'other_sheets', 'title_row', 'columns',
    'mapping', 'total_rows', 'checked_rows', 'error', 'finished_at',
])]
class SapImport extends Model
{
    /** @use HasFactory<SapImportFactory> */
    use HasFactory, RecordsHistory;

    /**
     * @return HasMany<SapImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(SapImportRow::class)->orderBy('line');
    }

    public function fullPath(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    public function historyLabel(): string
    {
        return $this->file_name;
    }

    /**
     * Only that a file was uploaded or removed. Its progress is not a change.
     *
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return ['file_name'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SapImportStatus::class,
            'other_sheets' => 'array',
            'columns' => 'array',
            'mapping' => 'array',
            'finished_at' => 'datetime',
        ];
    }
}
