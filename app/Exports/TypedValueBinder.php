<?php

namespace App\Exports;

use DateTimeInterface;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Writes each value as what it is in PHP. Text stays text, so Excel does not
 * shorten an STO number, drop a zero at the front, or run a text as a formula.
 */
abstract class TypedValueBinder extends DefaultValueBinder
{
    protected const string DATE_FORMAT = 'mmm d, yyyy';

    public function bindValue(Cell $cell, mixed $value): bool
    {
        match (true) {
            $value instanceof DateTimeInterface => $cell->setValueExplicit(Date::PHPToExcel($value), DataType::TYPE_NUMERIC),
            is_int($value), is_float($value) => $cell->setValueExplicit($value, DataType::TYPE_NUMERIC),
            default => $cell->setValueExplicit($value, $value === null ? DataType::TYPE_NULL : DataType::TYPE_STRING),
        };

        return true;
    }
}
