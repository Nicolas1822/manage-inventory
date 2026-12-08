<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rol del usuario dentro del negocio. Los miembros nuevos entran como vendedor;
     * los que ya existían conservan lo que podían hacer, así que pasan a administrador.
     */
    public function up(): void
    {
        Schema::table('sesion_usuario', function (Blueprint $table) {
            $table->string('rol', 20)->default('vendedor')->after('id_user')
                ->comment('administrador, vendedor, observador');
        });

        DB::table('sesion_usuario')->update(['rol' => 'administrador']);
    }

    public function down(): void
    {
        Schema::table('sesion_usuario', function (Blueprint $table) {
            $table->dropColumn('rol');
        });
    }
};
