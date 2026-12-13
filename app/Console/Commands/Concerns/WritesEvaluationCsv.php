<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\File;

/**
 * CSV helpers for the evaluation commands. Files are UTF-8 with a BOM so Excel shows Vietnamese correctly.
 */
trait WritesEvaluationCsv
{
    /** Folder holding every evaluation run's files. */
    protected function evaluationPath(string ...$segments): string
    {
        return storage_path(implode(DIRECTORY_SEPARATOR, ['app', 'danh-gia', ...$segments]));
    }

    /**
     * @param  array<int, string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    protected function writeCsv(string $path, array $header, iterable $rows): void
    {
        File::ensureDirectoryExists(dirname($path));
        $handle = fopen($path, 'w');
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, $header, escape: '');

        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '');
        }

        fclose($handle);
    }

    /**
     * @param  array<int, mixed>  $row
     */
    protected function appendCsv(string $path, array $row): void
    {
        $handle = fopen($path, 'a');
        fputcsv($handle, $row, escape: '');
        fclose($handle);
    }

    /**
     * @return array<int, array<string, string>> rows keyed by header name; empty when the file does not exist
     */
    protected function readCsv(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        $header[0] = ltrim((string) $header[0], "\u{FEFF}");
        $rows = [];

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }

            $rows[] = array_combine($header, array_pad(array_slice($line, 0, count($header)), count($header), ''));
        }

        fclose($handle);

        return $rows;
    }
}
