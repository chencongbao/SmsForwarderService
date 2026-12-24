<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sfs_devices', fn (Blueprint $t) => $t->text('device_profile')->nullable());
    }

    public function down(): void
    {
        Schema::table('sfs_devices', fn (Blueprint $t) => $t->dropColumn('device_profile'));
    }
};
