<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group')->default('general');
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->string('label')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('settings')->insert([
            ['group' => 'features', 'key' => 'features.analytics', 'value' => '1', 'type' => 'bool', 'label' => 'Analytics', 'created_at' => $now, 'updated_at' => $now],
            ['group' => 'features', 'key' => 'features.scheduling', 'value' => '1', 'type' => 'bool', 'label' => 'Scheduling', 'created_at' => $now, 'updated_at' => $now],
            ['group' => 'features', 'key' => 'features.import', 'value' => '1', 'type' => 'bool', 'label' => 'Import', 'created_at' => $now, 'updated_at' => $now],
            ['group' => 'features', 'key' => 'features.bulk_delete', 'value' => '1', 'type' => 'bool', 'label' => 'Bulk delete', 'created_at' => $now, 'updated_at' => $now],
            ['group' => 'errors', 'key' => 'ui.show_errors', 'value' => '1', 'type' => 'bool', 'label' => 'Show errors in pages', 'created_at' => $now, 'updated_at' => $now],
            ['group' => 'errors', 'key' => 'ui.show_error_logs', 'value' => '1', 'type' => 'bool', 'label' => 'Show error log viewer', 'created_at' => $now, 'updated_at' => $now],
            ['group' => 'errors', 'key' => 'ui.show_api_raw', 'value' => '0', 'type' => 'bool', 'label' => 'Show raw API messages', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
