<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('id');
            $table->string('role')->default('viewer')->after('email'); // admin | officer | viewer
            $table->string('phone')->nullable()->after('role');
            $table->smallInteger('status')->default(1)->after('phone');
            $table->foreignId('cost_center_id')->nullable()->after('status')->constrained('cost_centers')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_center_id');
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'role', 'phone', 'status']);
        });
    }
};
