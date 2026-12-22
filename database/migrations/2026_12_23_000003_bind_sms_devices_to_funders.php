<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $column = config('sms-forwarder.owner_column', 'owner_id');
        Schema::table('sfs_devices', function (Blueprint $table) use ($column) {
            $table->unsignedBigInteger($column)->nullable()->index();
            $table->string('installation_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        $column = config('sms-forwarder.owner_column', 'owner_id');
        Schema::table('sfs_devices', function (Blueprint $table) use ($column) {
            $table->dropUnique(['installation_hash']);
            $table->dropIndex([$column]);
            $table->dropColumn([$column, 'installation_hash']);
        });
    }
};
