<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tbl_storage_accounts', function (Blueprint $table) {
            $table->id('storage_account_id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name', 50);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::table('tbl_spaces', function (Blueprint $table) {
            $table->unsignedBigInteger('storage_account_id')->nullable();
            $table->foreign('storage_account_id')
                ->references('storage_account_id')
                ->on('tbl_storage_accounts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_spaces', function (Blueprint $table) {
            $table->dropForeign(['storage_account_id']);
            $table->dropColumn('storage_account_id');
        });
        Schema::dropIfExists('tbl_storage_accounts');
    }
};
