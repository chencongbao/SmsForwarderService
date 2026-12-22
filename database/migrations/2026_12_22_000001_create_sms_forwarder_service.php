<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sfs_settings', function (Blueprint $t) {
            $t->id();
            $t->string('url')->nullable();
            $t->boolean('registration')->default(true);
        });
        DB::table('sfs_settings')->insert(['id' => 1]);
        Schema::create('sfs_devices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 80);
            $t->text('secret')->nullable();
            $t->string('status', 16)->index();
            $t->boolean('online')->default(false);
            $t->timestamp('last_seen')->nullable()->index();
            $t->integer('battery')->nullable();
            $t->string('network', 32)->nullable();
            $t->string('version', 64)->nullable();
            $t->text('sims')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('accepted')->default(0);
            $t->timestamps();
        });
        Schema::create('sfs_rules', function (Blueprint $t) {
            $t->id();
            $t->uuid('device_id')->index();
            $t->string('type', 16);
            $t->string('source', 160);
            $t->unique(['device_id', 'type', 'source']);
        });
        Schema::create('sfs_messages', function (Blueprint $t) {
            $t->id();
            $t->uuid('device_id');
            $t->uuid('message_id');
            $t->string('type', 16)->index();
            $t->mediumText('payload');
            $t->timestamp('created_at')->index();
            $t->unique(['device_id', 'message_id']);
        });
        Schema::create('sfs_nonces', function (Blueprint $t) {
            $t->uuid('device_id');
            $t->uuid('nonce');
            $t->timestamp('created_at')->index();
            $t->primary(['device_id', 'nonce']);
        });
        Schema::create('sfs_tokens', function (Blueprint $t) {
            $t->char('digest', 64)->primary();
            $t->timestamp('expires_at')->index();
        });
        Schema::create('sfs_logs', function (Blueprint $t) {
            $t->id();
            $t->uuid('device_id')->nullable();
            $t->string('action', 64);
            $t->string('actor', 64);
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['logs', 'tokens', 'nonces', 'messages', 'rules', 'devices', 'settings'] as $name) {
            Schema::dropIfExists('sfs_'.$name);
        }
    }
};
