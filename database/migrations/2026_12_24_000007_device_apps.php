<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sfs_device_apps', function (Blueprint $t) {
            $t->uuid('device_id')->primary();
            $t->text('settings')->nullable();
            $t->unsignedInteger('revision')->default(0);
            $t->longText('inventory')->nullable();
            $t->timestamp('synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sfs_device_apps');
    }
};
