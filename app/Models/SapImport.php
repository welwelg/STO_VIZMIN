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
 * One uploaded SAP file. Reading it only fills sap_import_rows. The STOs and
 * containers change when a user confirms its rows.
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
 * @property int $rows_to_save Of the last time clear matches were confirmed.
 * @property int $rows_done
 * @property int $rows_changed Not saved, because the system changed after the preview.
 * @property string|null $error
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 */
#[Fillable([
    'user_id', 'user_name', 'file_name', 'path', 'file_hash', 'status', 'sheet', 'other_sheets', 'title_row', 'columns',
    'mapping', 'total_rows', 'checked_rows', 'rows_to_save', 'rows_done', 'rows_changed', 'error', 'finished_at',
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

    /**
     * After the first decision, the file and its columns are the record of
     * where the saved values came from.
     */
    public function hasDecisions(): bool
    {
        return $this->rows()->whereNotNull('decision')->exists();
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
