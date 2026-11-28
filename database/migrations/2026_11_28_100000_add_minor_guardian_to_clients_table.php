<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Cliente menor de idade e o responsável legal (LGPD, art. 14): os contatos
     * de e-mail e celular do cadastro passam a ser os do responsável.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('is_minor')->default(false)->after('name')
                ->comment('Cliente menor de idade');
            $table->string('guardian_name')->nullable()->after('is_minor')
                ->comment('Responsável legal, quando menor de idade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['is_minor', 'guardian_name']);
        });
    }
};
