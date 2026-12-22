<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales') && !Schema::hasColumn('sales', 'description')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->text('description')->nullable()->after('reference');
            });
        }

        if (Schema::hasTable('sales_returns') && !Schema::hasColumn('sales_returns', 'description')) {
            Schema::table('sales_returns', function (Blueprint $table) {
                $table->text('description')->nullable()->after('reference');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'description')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }

        if (Schema::hasTable('sales_returns') && Schema::hasColumn('sales_returns', 'description')) {
            Schema::table('sales_returns', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
