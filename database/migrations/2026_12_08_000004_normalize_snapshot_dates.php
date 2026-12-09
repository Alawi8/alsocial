<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('post_analytics_snapshots')) {
            return;
        }

        // Older rows were written as "Y-m-d H:i:s" by the date cast. The unique
        // index compares plain strings, so normalise everything to "Y-m-d".
        $rows = DB::table('post_analytics_snapshots')
            ->select('id', 'post_target_id', 'captured_on')
            ->orderBy('id')
            ->get();

        $seen = [];

        foreach ($rows as $row) {
            $day = substr((string) $row->captured_on, 0, 10);
            $key = $row->post_target_id.'|'.$day;

            if (isset($seen[$key])) {
                DB::table('post_analytics_snapshots')->where('id', $row->id)->delete();

                continue;
            }

            $seen[$key] = true;

            if ((string) $row->captured_on !== $day) {
                DB::table('post_analytics_snapshots')->where('id', $row->id)->update(['captured_on' => $day]);
            }
        }
    }

    public function down(): void
    {
        //
    }
};
