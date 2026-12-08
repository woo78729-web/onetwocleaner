<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $existing = DB::table('ad_settlement_settings')->orderBy('id')->first();

        if ($existing) {
            DB::table('ad_settlement_settings')->where('id', $existing->id)->update([
                'started_on' => '2026-12-08',
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('ad_settlement_settings')->insert([
            'started_on' => '2026-12-08',
            'started_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('ad_settlement_settings')
            ->whereDate('started_on', '2026-12-08')
            ->update([
                'started_on' => null,
                'updated_at' => now(),
            ]);
    }
};
