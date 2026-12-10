<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring_results', fn (Blueprint $t) => $t->boolean('slow')->default(false));
    }

    public function down(): void
    {
        Schema::table('monitoring_results', fn (Blueprint $t) => $t->dropColumn('slow'));
    }
};
