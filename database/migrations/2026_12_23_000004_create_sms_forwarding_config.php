<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_forwarding_config', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->unsignedInteger('revision');
            $t->json('settings');
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->timestamps();
        });
        DB::table('sms_forwarding_config')->insert(['id' => 1, 'revision' => 1, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_forwarding_config');
    }
};
