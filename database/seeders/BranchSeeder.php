<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        // Only fill an empty table, so branches renamed later are not added again.
        if (Branch::query()->exists()) {
            return;
        }

        foreach (['Cebu', 'Iloilo', 'Cagayan'] as $name) {
            Branch::create(['name' => $name]);
        }
    }
}
