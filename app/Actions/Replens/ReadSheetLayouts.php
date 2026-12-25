<?php

namespace App\Actions\Replens;

use RuntimeException;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Reads only the merged cells and hidden rows of the visible sheets. Loading
 * these with all the formatting of a Planner's file takes hundreds of MB.
 *
 * @phpstan-type SheetLayout array{merges: list<string>, hiddenRows: array<int, true>}
 */
class ReadSheetLayouts
{
    private const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<string, SheetLayout> By sheet name, in the order of the file.
     */
    public function handle(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The file is not a zip archive.');
        }

        try {
            $files = [];

            foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->children() as $relationship) {
                $target = (string) $relationship['Target'];
                $files[(string) $relationship['Id']] = str_starts_with($target, '/') ? ltrim($target, '/') : "xl/{$target}";
            }

            $layouts = [];

            foreach ($this->xml($zip, 'xl/workbook.xml')->sheets->sheet ?? [] as $sheet) {
                $file = $files[(string) $sheet->attributes(self::RELATIONSHIPS)?->id] ?? null;

                if ($file !== null && in_array((string) $sheet['state'], ['', 'visible'], true)) {
                    $layouts[(string) $sheet['name']] = $this->layout((string) $zip->getFromName($file));
                }
            }

            return $layouts;
        } finally {
            $zip->close();
        }
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $xml = simplexml_load_string((string) $zip->getFromName($name), options: LIBXML_NONET | LIBXML_NOERROR);

        if ($xml === false) {
            throw new RuntimeException("The file has no {$name}.");
        }

        return $xml;
    }

    /**
     * @return SheetLayout
     */
    private function layout(string $xml): array
    {
        $layout = ['merges' => [], 'hiddenRows' => []];
        $reader = $xml === '' ? false : XMLReader::XML($xml, flags: LIBXML_NONET | LIBXML_NOERROR);

        if (! $reader instanceof XMLReader) {
            return $layout;
        }

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if ($reader->localName === 'row' && in_array($reader->getAttribute('hidden'), ['1', 'true'], true)) {
                $layout['hiddenRows'][(int) $reader->getAttribute('r')] = true;
            } elseif ($reader->localName === 'mergeCell') {
                $layout['merges'][] = (string) $reader->getAttribute('ref');
            }
        }

        $reader->close();

        return $layout;
    }
}
