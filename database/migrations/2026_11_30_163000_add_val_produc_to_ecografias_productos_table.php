<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Agrega la columna val_produc a ecografias_productos para persistir el valor del procedimiento.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('ecografias_productos', 'val_produc')) {
            Schema::table('ecografias_productos', function (Blueprint $table) {
                $table->decimal('val_produc', 12, 2)->default(0)->after('producto_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('ecografias_productos', 'val_produc')) {
            Schema::table('ecografias_productos', function (Blueprint $table) {
                $table->dropColumn('val_produc');
            });
        }
    }
};
