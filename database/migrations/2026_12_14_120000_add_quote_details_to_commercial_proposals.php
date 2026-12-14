<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_proposals', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0)->after('total_amount');
            $table->date('issued_on')->nullable()->after('discount_percent');
            $table->foreignId('manager_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
        });

        DB::table('commercial_proposals')->update([
            'issued_on' => DB::raw('DATE(created_at)'),
            'manager_user_id' => DB::raw('user_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('commercial_proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_user_id');
            $table->dropColumn(['discount_percent', 'issued_on']);
        });
    }
};
