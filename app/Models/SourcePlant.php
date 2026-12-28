<?php

namespace App\Models;

use App\Enums\PlantGroup;
use Database\Factories\SourcePlantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $code
 * @property string $name
 * @property PlantGroup $plant_group
 */
#[Fillable(['code', 'name', 'plant_group', 'is_active'])]
class SourcePlant extends MasterRecord
{
    /** @use HasFactory<SourcePlantFactory> */
    use HasFactory;

    /**
     * What the files of the tollers also call a plant, with the code or name it
     * has in Master data.
     */
    public const array FILE_NAMES = [
        'PTC' => ['CB01', 'Pet Plant'],
        'MAIN-INNO' => ['TG01', 'Innopack'],
        'MAIN WHSE' => ['TG01', 'Innopack'],
        'INNOPACK/MAIN WHSE' => ['TG01', 'Innopack'],
    ];

    /**
     * With its plant code, such as "Marilao (NL01)".
     */
    public function label(): string
    {
        return $this->code === null ? $this->name : "{$this->name} ({$this->code})";
    }

    /**
     * What the team calls it in the name of a file, such as "PTC".
     */
    public function fileName(): string
    {
        foreach (self::FILE_NAMES as $fileName => $names) {
            if (in_array($this->code, $names, true) || in_array($this->name, $names, true)) {
                return $fileName;
            }
        }

        return $this->name;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'plant_group' => PlantGroup::class];
    }

    /**
     * @return HasMany<Sto, $this>
     */
    public function stos(): HasMany
    {
        return $this->hasMany(Sto::class);
    }

    public function usageRelations(): array
    {
        return ['stos' => 'STO'];
    }
}
