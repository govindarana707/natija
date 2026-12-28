<?php

namespace App\Services\Spreadsheets;

use App\Models\MarksImport;
use App\Models\SchoolProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportCleanup
{
    public function run(): int
    {
        $count = 0;
        MarksImport::where('delete_after', '<=', now()->format('Y-m-d H:i:s.u'))->whereNull('cleaned_at')->orderBy('id')->chunkById(100, function ($rows) use (&$count): void {
            foreach ($rows as $candidate) {
                DB::transaction(function () use ($candidate, &$count): void {
                    SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
                    $row = MarksImport::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    if ($row->cleaned_at !== null || $row->delete_after > now()) {
                        return;
                    }
                    if ($row->validation_report_path !== null) {
                        throw new \RuntimeException('Unknown legacy preview path requires review.');
                    }
                    if ($row->private_path !== null) {
                        if (! preg_match('~\Amarks-imports/[0-9a-f-]{36}\.xlsx\z~D', $row->private_path)) {
                            throw new \RuntimeException('Unexpected import artifact path; cleanup refused.');
                        }
                        if (! Storage::disk('local')->delete($row->private_path)) {
                            throw new \RuntimeException('Private artifact cleanup failed.');
                        }
                    }
                    $row->forceFill(['private_path' => null, 'cleaned_at' => now(), 'status' => in_array($row->status, ['Uploaded', 'Validated'], true) ? 'Expired' : $row->status])->save();
                    $count++;
                });
            }
        });

        return $count;
    }
}
