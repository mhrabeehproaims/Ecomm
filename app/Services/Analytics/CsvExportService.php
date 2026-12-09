<?php

namespace App\Services\Analytics;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class CsvExportService
{
    public static function sanitizeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        $trimmed = ltrim($text);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }
        if ($text !== '' && in_array($text[0], ["\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    public function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'analytics-export.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'wb');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map([self::class, 'sanitizeCell'], $headers));
            foreach ($rows as $row) {
                fputcsv($handle, array_map([self::class, 'sanitizeCell'], $row));
            }
            fclose($handle);
        }, $safeFilename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
