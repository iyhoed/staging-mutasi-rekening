<?php

namespace App\Services\Spreadsheet;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class XlsxReader
{
    /**
     * @return list<list<string|null>>
     */
    public function rows(string $filePath, string $sheetName, int $startRow = 1): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException("File XLSX tidak dapat dibuka: {$filePath}");
        }

        $sharedStrings = $this->sharedStrings($zip);
        $sheetPath = $this->sheetPath($zip, $sheetName);
        $sheet = simplexml_load_string($zip->getFromName($sheetPath));
        $zip->close();

        if (! $sheet instanceof SimpleXMLElement) {
            throw new RuntimeException("Sheet {$sheetName} tidak dapat dibaca.");
        }

        $namespaces = $sheet->getDocNamespaces(true);
        $mainNamespace = $namespaces[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $sheet->registerXPathNamespace('main', $mainNamespace);
        $rows = [];

        foreach ($sheet->xpath('//main:sheetData/main:row') ?: [] as $row) {
            $rowNumber = (int) ($row['r'] ?? 0);
            if ($rowNumber < $startRow) {
                continue;
            }

            $values = [];
            foreach ($row->c as $cell) {
                $column = $this->columnNumber((string) $cell['r']);
                $values[$column] = $this->cellValue($cell, $sharedStrings);
            }

            if ($values !== []) {
                ksort($values);
                $rows[] = array_values(array_replace(array_fill(0, max(array_keys($values) + [0]) + 1, null), $values));
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $contents = $zip->getFromName('xl/sharedStrings.xml');
        if ($contents === false) {
            return [];
        }

        $xml = simplexml_load_string($contents);
        $xml->registerXPathNamespace('main', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return array_map(
            fn (SimpleXMLElement $item): string => implode('', array_map(
                fn (SimpleXMLElement $text): string => (string) $text,
                $item->xpath('.//*[local-name()="t"]') ?: [],
            )),
            $xml->xpath('//main:si') ?: [],
        );
    }

    private function sheetPath(ZipArchive $zip, string $sheetName): string
    {
        $workbook = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $relationshipId = null;

        foreach ($workbook->xpath('//*[local-name()="sheet"]') ?: [] as $sheet) {
            if ((string) $sheet['name'] === $sheetName) {
                $relationshipId = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
                break;
            }
        }

        if ($relationshipId === null) {
            throw new RuntimeException("Sheet {$sheetName} tidak ditemukan.");
        }

        $relationships = simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
        foreach ($relationships->xpath('//*[local-name()="Relationship"]') ?: [] as $relationship) {
            if ((string) $relationship['Id'] === $relationshipId) {
                return 'xl/'.ltrim((string) $relationship['Target'], '/');
            }
        }

        throw new RuntimeException("Relasi sheet {$sheetName} tidak ditemukan.");
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function cellValue(SimpleXMLElement $cell, array $sharedStrings): ?string
    {
        $type = (string) ($cell['t'] ?? '');
        if ($type === 'inlineStr') {
            return implode('', array_map(
                fn (SimpleXMLElement $text): string => (string) $text,
                $cell->is->xpath('.//*[local-name()="t"]') ?: [],
            ));
        }

        $value = (string) ($cell->v ?? '');
        if ($value === '') {
            return null;
        }

        return $type === 's' ? ($sharedStrings[(int) $value] ?? null) : $value;
    }

    private function columnNumber(string $cellReference): int
    {
        preg_match('/^([A-Z]+)/', $cellReference, $match);
        $number = 0;
        foreach (str_split($match[1] ?? '') as $letter) {
            $number = ($number * 26) + ord($letter) - 64;
        }

        return $number - 1;
    }
}
