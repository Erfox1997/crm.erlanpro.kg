<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messenger_conversations', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('send_receipt');
            $table->timestamp('messages_cleared_at')->nullable()->after('archived_at');
            $table->index(['company_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::table('messenger_conversations', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'archived_at']);
            $table->dropColumn(['archived_at', 'messages_cleared_at']);
        });
    }
};
