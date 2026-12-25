<?php

namespace App\Actions\Stos;

use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;

class CountStos
{
    /**
     * The number of STOs dated in a month, and the quantity of their items.
     *
     * @return array{count: int, quantity: int}
     */
    public function handle(User $user, string $month): array
    {
        $stos = Sto::query()->visibleTo($user)->inMonth($month);

        return [
            'count' => $stos->count(),
            'quantity' => (int) StoItem::query()
                ->whereIn('sto_dr_id', StoDr::query()->whereIn('sto_id', $stos->select('id'))->select('id'))
                ->sum('quantity'),
        ];
    }
}
