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
     * With its plant code, such as "Marilao (NL01)".
     */
    public function label(): string
    {
        return $this->code === null ? $this->name : "{$this->name} ({$this->code})";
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
