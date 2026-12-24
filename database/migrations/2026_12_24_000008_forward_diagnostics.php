<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sfs_diagnostics', function (Blueprint $t) {
            $t->id();
            $t->uuid('device_id');
            $t->uuid('event_id');
            $t->string('type', 16);
            $t->string('outcome', 24);
            $t->timestamp('occurred_at');
            $t->timestamp('created_at')->index();
            $t->unique(['device_id','event_id']);
            $t->index(['device_id','occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sfs_diagnostics');
    }
};
