<?php

namespace App\Models;

use App\Enums\ExportStatus;
use Database\Factories\ReportExportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An Excel file of the full table that is too large to make while the user
 * waits. Each user has one at most: the next one replaces it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $file_name
 * @property string $path In the private storage.
 * @property array{search: string, month: string, tab: string, plant: string, destination: string, line: string, pier: string, show: string, sort: string, direction: string} $filters
 * @property int $total_rows When it was asked for.
 * @property ExportStatus $status
 * @property Carbon|null $created_at
 */
#[Fillable(['user_id', 'file_name', 'path', 'filters', 'total_rows', 'status'])]
class ReportExport extends Model
{
    /** @use HasFactory<ReportExportFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * After a day the numbers are old, so the file is no longer offered.
     */
    public function isExpired(): bool
    {
        return $this->created_at?->lt(now()->subDay()) ?? true;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'status' => ExportStatus::class,
        ];
    }
}
