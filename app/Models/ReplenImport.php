<?php

namespace App\Models;

use Database\Factories\ReplenImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One uploaded replenishment file. Nothing is saved from it until the user
 * confirms the preview.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $user_name As it was at the time.
 * @property string $file_name
 * @property string $path In the private storage.
 * @property int|null $stos_added
 * @property int|null $containers_added
 * @property Carbon|null $imported_at
 * @property Carbon|null $created_at
 */
#[Fillable(['user_id', 'user_name', 'file_name', 'path'])]
class ReplenImport extends Model
{
    /** @use HasFactory<ReplenImportFactory> */
    use HasFactory;

    public function fullPath(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['imported_at' => 'datetime'];
    }
}
