<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * What the system reads from a SAP file.
 */
enum SapField: string
{
    case Sto = 'sto';
    case Dr = 'dr';
    case Cv = 'cv';
    case Sd = 'sd';
    case Item = 'item';
    case Quantity = 'quantity';

    public function label(): string
    {
        return match ($this) {
            self::Sto => 'STO #',
            self::Dr => 'DR #',
            self::Cv => 'CV Ref.',
            self::Sd => 'SD Ref. (1st leg)',
            self::Item => 'Item code',
            self::Quantity => 'Quantity',
        };
    }

    /**
     * A file without these cannot be matched.
     */
    public function isRequired(): bool
    {
        return in_array($this, [self::Sto, self::Dr, self::Cv], true);
    }

    /**
     * The column titles that are known without asking, as cleanTitle() gives
     * them. Any other title is chosen once by the user and then remembered.
     *
     * @return list<string>
     */
    private function titles(): array
    {
        return match ($this) {
            self::Sto => ['sto', 'sto no', 'sto number', 'stock transfer order', 'purchasing document', 'purchasing doc'],
            self::Dr => ['dr', 'dr no', 'dr number', 'delivery', 'delivery no', 'delivery number', 'delivery document', 'outbound delivery'],
            self::Cv => ['cv', 'cv no', 'cv number', 'cv ref', 'cv ref no', 'container', 'container no', 'container number', 'container van'],
            self::Sd => ['shipment doc', 'shipment document', 'sd ref', 'sd ref no', 'sd ref 1st leg', 'sd no', 'sd number'],
            self::Item => ['item code', 'material', 'material no', 'material number', 'material code'],
            self::Quantity => ['quantity', 'qty', 'sto qty', 'sto quantity', 'dr qty', 'delivery quantity', 'delivered quantity'],
        };
    }

    public static function fromTitle(string $cleanTitle): ?self
    {
        return array_find(self::cases(), fn (self $field): bool => in_array($cleanTitle, $field->titles(), true));
    }

    /**
     * "STO #", "STO No." and "sto  no" are the same title.
     */
    public static function cleanTitle(string $title): string
    {
        $title = str_replace('#', ' no ', Str::lower($title));

        return Str::limit(Str::squish((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $title)), 250, '');
    }
}
