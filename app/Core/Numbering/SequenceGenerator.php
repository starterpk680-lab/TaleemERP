<?php

namespace App\Core\Numbering;

use App\Models\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Race-safe document numbers (receipts, invoices, admission numbers...).
 * Uses SELECT ... FOR UPDATE inside a transaction so two cashiers collecting
 * fees at the same moment can never receive the same receipt number.
 */
class SequenceGenerator
{
    public function next(string $key, ?int $institutionId, string $defaultPrefix = '', int $defaultPad = 5, string $resetPolicy = 'never'): string
    {
        return DB::transaction(function () use ($key, $institutionId, $defaultPrefix, $defaultPad, $resetPolicy) {
            $sequence = Sequence::query()
                ->where('institution_id', $institutionId)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                Sequence::query()->insertOrIgnore([
                    'institution_id' => $institutionId,
                    'key' => $key,
                    'prefix' => $defaultPrefix,
                    'pad' => $defaultPad,
                    'next_value' => 1,
                    'reset_policy' => $resetPolicy,
                    'period_year' => (int) now()->format('Y'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $sequence = Sequence::query()
                    ->where('institution_id', $institutionId)
                    ->where('key', $key)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $year = (int) now()->format('Y');

            if ($sequence->reset_policy === 'yearly' && (int) $sequence->period_year !== $year) {
                $sequence->next_value = 1;
                $sequence->period_year = $year;
            }

            $value = (int) $sequence->next_value;
            $sequence->next_value = $value + 1;
            $sequence->save();

            $prefix = str_replace('{YYYY}', (string) $year, (string) $sequence->prefix);

            return $prefix.str_pad((string) $value, (int) $sequence->pad, '0', STR_PAD_LEFT);
        });
    }
}
