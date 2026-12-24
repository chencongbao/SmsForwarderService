<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sfs_settings', function (Blueprint $t) {
            $t->longText('version_catalog')->nullable();
            $t->text('version_offer')->nullable();
            $t->unsignedInteger('version_revision')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('sfs_settings', fn (Blueprint $t) => $t->dropColumn(['version_catalog','version_offer','version_revision']));
    }
};
