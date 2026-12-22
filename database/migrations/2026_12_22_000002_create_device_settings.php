<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_device_policies')) {
            return;
        }
        Schema::create('sms_device_policies', function (Blueprint $t) {
            $t->uuid('device_id')->primary();
            $t->json('settings');
            $t->unsignedBigInteger('admin_id');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        // Upgrades must not drop a table created by the host before this package owned it.
        $history = config('database.migrations', 'migrations');
        if (Schema::hasTable($history) && \Illuminate\Support\Facades\DB::table($history)
            ->where('migration', '2026_12_23_000002_create_sms_device_policies')->exists()) {
            return;
        }
        Schema::dropIfExists('sms_device_policies');
    }
};
