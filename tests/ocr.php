<?php

declare(strict_types=1);

require_once __DIR__ . '/support.php';
function words(string $path, int $psm = 11, string $language = 'eng', int $top = 0): array
{
    $tsv = output(['tesseract', $path, 'stdout', '-l', $language, '--psm', (string) $psm, 'tsv']);
    $rows = [];
    foreach (explode("\n", trim($tsv)) as $line) {
        $fields = explode("\t", $line, 12);
        if (count($fields) !== 12 || $fields[0] !== '5' || trim($fields[11]) === '') {
            continue;
        }
        [, , , , , , $left, $y, $width, $height, , $text] = $fields;
        $rows[] = [
            'text' => trim($text),
            'x' => (int) $left + intdiv((int) $width, 2),
            'y' => $top + (int) $y + intdiv((int) $height, 2),
            'width' => (int) $width,
            'height' => (int) $height,
        ];
    }
    return $rows;
}

function textOf(array $rows): string
{
    return implode(' ', array_column($rows, 'text'));
}

function position(array $rows, string $word): ?array
{
    foreach ($rows as $row) {
        if (mb_strtolower($row['text']) === mb_strtolower($word)) {
            return [$row['x'], $row['y']];
        }
    }
    return null;
}
