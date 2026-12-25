<?php

namespace App\Enums;

/**
 * How the dashboard groups the source plants.
 */
enum PlantGroup: string
{
    case KalawaanMarilao = 'kalawaan_marilao';
    case Toller = 'toller';

    public function label(): string
    {
        return match ($this) {
            self::KalawaanMarilao => 'Kalawaan and Marilao',
            self::Toller => 'Toller',
        };
    }
}
