<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sfs_devices', function (Blueprint $table) {
            $table->string('approval', 12)->default('pending');
        });
    }

    public function down(): void
    {
        Schema::table('sfs_devices', fn (Blueprint $table) => $table->dropColumn('approval'));
    }
};
