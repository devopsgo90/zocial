<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email', 190)->unique();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->timestamps();
        });

        // ADM-01: exactly one administrator — enforced by the database
        // itself, not by application convention.
        DB::statement('alter table "owner_accounts" add constraint "owner_accounts_single_admin" check ("id" = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_accounts');
    }
};
