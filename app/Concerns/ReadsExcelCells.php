<?php

namespace App\Concerns;

use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the cells of an uploaded Excel file as text, the same way for every
 * kind of file.
 */
trait ReadsExcelCells
{
    /**
     * A formula gives the result Excel saved, so links to other files work.
     */
    private function value(Worksheet $sheet, int $column, int $row): mixed
    {
        if (! $sheet->cellExists([$column, $row])) {
            return null;
        }

        $cell = $sheet->getCell([$column, $row]);
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        return $value instanceof RichText ? $value->getPlainText() : $value;
    }

    private function text(Worksheet $sheet, int $column, int $row): string
    {
        $value = $this->value($sheet, $column, $row);

        // Long numbers, such as an STO #, must not turn into 4.7E+9.
        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '', '');
        }

        $text = is_scalar($value) ? trim((string) $value) : '';

        return in_array($text, ['#N/A', '#REF!', '#VALUE!', '#NAME?', '#DIV/0!', '#NULL!', '#NUM!'], true) ? '' : $text;
    }

    /**
     * "TO FOLLOW" or "TF" is no number yet, and "82553612 (PARTIAL DR)" is still DR
     * 82553612.
     */
    private function drNumber(string $written): string
    {
        $number = trim((string) preg_replace('/\s*\(.*\)\s*$/s', '', $written));

        return $this->isToFollow($number) ? '' : $number;
    }

    private function isToFollow(string $text): bool
    {
        return preg_match('/^(dr |cv )?(to follow|tf|tba|tbf|n\/?a|-+)$/i', $text) === 1;
    }
}
