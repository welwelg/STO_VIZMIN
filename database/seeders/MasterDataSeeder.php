<?php

namespace Database\Seeders;

use App\Enums\OverallStatusCode;
use App\Enums\PierStatusCode;
use App\Enums\PlantGroup;
use App\Enums\WarehouseStatusCode;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\OverallStatus;
use App\Models\PierStatus;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Status;
use App\Models\WarehouseStatus;
use BackedEnum;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MasterDataSeeder extends Seeder
{
    /**
     * Safe to re-run: it adds missing built-in statuses, and only fills the
     * other lists while they are empty. What the admin changed stays.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->addStatuses(new WarehouseStatus, WarehouseStatusCode::cases());
            $this->addStatuses(new PierStatus, PierStatusCode::cases());
            $this->addStatuses(new OverallStatus, OverallStatusCode::cases());

            $this->addSourcePlants();
            $this->addDestinations();
            $this->addShippingLines();
        });
    }

    /**
     * @param  array<int, BackedEnum>  $codes
     */
    private function addStatuses(Status $model, array $codes): void
    {
        foreach ($codes as $code) {
            if ($model->newQuery()->where('code', $code->value)->doesntExist()) {
                $model->newInstance()->forceFill([
                    'code' => $code->value,
                    'name' => $code === OverallStatusCode::AtOriginPort
                        ? 'AT PORT OF ORIGIN'
                        : str_replace('_', ' ', (string) $code->value),
                    'sort_order' => (int) $model->newQuery()->max('sort_order') + 1,
                ])->save();
            }
        }
    }

    private function addSourcePlants(): void
    {
        if (SourcePlant::query()->exists()) {
            return;
        }

        // DM01 is assumed to be Kalawaan. See section 11 of the workflow.
        foreach (['DM01' => 'Kalawaan', 'NL01' => 'Marilao'] as $code => $name) {
            SourcePlant::create(['code' => $code, 'name' => $name, 'plant_group' => PlantGroup::KalawaanMarilao]);
        }

        foreach (['Pet Plant', 'TFAC', 'Innopack', 'IPIC'] as $name) {
            SourcePlant::create(['name' => $name, 'plant_group' => PlantGroup::Toller]);
        }
    }

    private function addDestinations(): void
    {
        if (Destination::query()->exists()) {
            return;
        }

        $codes = ['ADSIA CEBU' => 'AD01', 'ILOILO' => 'IL01', 'MDC CDO' => 'BG01'];

        foreach (['ADSIA CEBU' => 'Cebu', 'PFC CEBU' => 'Cebu', 'ILOILO' => 'Iloilo', 'MDC CDO' => 'Cagayan'] as $name => $branchName) {
            // The admin may have renamed the branch, and then adds this one by hand.
            $branch = Branch::query()->firstWhere('name', $branchName);

            if ($branch !== null) {
                Destination::create(['code' => $codes[$name] ?? null, 'name' => $name, 'branch_id' => $branch->id]);
            }
        }
    }

    private function addShippingLines(): void
    {
        if (ShippingLine::query()->exists()) {
            return;
        }

        foreach (['EVERBEST', 'MCC'] as $name) {
            ShippingLine::create(['name' => $name]);
        }
    }
}
