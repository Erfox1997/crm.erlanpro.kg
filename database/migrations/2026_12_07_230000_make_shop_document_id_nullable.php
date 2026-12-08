<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_sales', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'shop_document_id']);
        });

        Schema::table('shop_sales', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_document_id')->nullable()->change();
        });

        Schema::table('shop_sales', function (Blueprint $table) {
            $table->unique(['company_id', 'shop_document_id']);
        });
    }

    public function down(): void
    {
        Schema::table('shop_sales', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'shop_document_id']);
        });

        Schema::table('shop_sales', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_document_id')->nullable(false)->change();
        });

        Schema::table('shop_sales', function (Blueprint $table) {
            $table->unique(['company_id', 'shop_document_id']);
        });
    }
};
