<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sfs_installations', function (Blueprint $t) {
            $t->string('fingerprint', 64)->primary();
        });
        Schema::table('sfs_devices', function (Blueprint $t) {
            $t->string('fingerprint', 64)->nullable()->index();
            $t->string('owner_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sfs_devices', function (Blueprint $t) {
            $t->dropIndex(['fingerprint']);
            $t->dropColumn(['fingerprint', 'owner_name']);
        });
        Schema::dropIfExists('sfs_installations');
    }
};
