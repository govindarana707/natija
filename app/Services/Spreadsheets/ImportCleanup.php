<?php

namespace App\Services\Spreadsheets;

use Illuminate\Support\Facades\Storage;

class ImportCleanup
{
    public function run(): int
    {
        $count = 0;
        $disk = Storage::disk('local');
        foreach ($disk->files('marks-imports') as $path) {
            if (! preg_match('~\Amarks-imports/[0-9a-f-]{36}\.xlsx\z~D', $path) || is_link($disk->path($path))) {
                continue;
            }
            if ($disk->lastModified($path) <= now()->subMinutes(15)->timestamp && $disk->delete($path)) {
                $count++;
            }
        }

        return $count;
    }
}
