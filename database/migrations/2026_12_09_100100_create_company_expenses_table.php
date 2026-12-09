<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->decimal('amount', 14, 2);
            $table->date('spent_on');
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_expenses');
    }
};
