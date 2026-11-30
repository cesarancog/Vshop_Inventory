<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Gap-free, collision-free document numbers such as SAL-20260131-0001. */
class SequenceService
{
    public function next(string $prefix, \DateTimeInterface $date): string
    {
        $day = $date->format('Ymd');
        $key = "{$prefix}-{$day}";

        $number = DB::transaction(function () use ($key) {
            DB::table('document_sequences')->insertOrIgnore([
                'key' => $key, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            // Row lock serialises concurrent callers until the outer transaction commits.
            $last = DB::table('document_sequences')->where('key', $key)->lockForUpdate()->value('last_number');
            DB::table('document_sequences')->where('key', $key)->update(['last_number' => $last + 1, 'updated_at' => now()]);

            return $last + 1;
        });

        return sprintf('%s-%04d', $key, $number);
    }
}
