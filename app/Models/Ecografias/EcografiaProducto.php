<?php

namespace App\Models\Ecografias;

use App\Models\Configuracion\ConfigProducto;
use App\Models\User;
use App\Models\Worklist\WorklistOrden;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $ecografia_id
 * @property int $producto_id
 * @property-read ConfigProducto|null $productos
 * @property-read ConfigProducto|null $producto
 */
class EcografiaProducto extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'ecografias_productos';

    protected $fillable = [
        "atencion_id",
        "ecografia_id",
        "usua_regis_id",
        "medico_id",
        "producto_id",
        "val_produc",
        "lectura",
        "opinion",
        "fechor_lectura",
        "estado",
        "estado_envio_sahi",
        "fechor_envio_sahi",
        "sahi_esquema_149",
        "sahi_esquema_150",
        "error_envio_sahi",
    ];

    protected $casts = [
        "val_produc" => "decimal:2",
    ];

    /**
     * Relaciones
     */
    public function ecografia(): BelongsTo
    {
        return $this->belongsTo(Ecografia::class, 'ecografia_id');
    }

    /**
     * Producto asociado a la ecografía.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function productos(): BelongsTo
    {
        return $this->belongsTo(ConfigProducto::class, 'producto_id');
    }

    /**
     * Alias por compatibilidad: algunos controladores usan `producto`.
     */
    public function producto(): BelongsTo
    {
        return $this->productos();
    }

    /**
     * Alias por convención: configuración del producto.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-17
     */
    public function configProducto()
    {
        return $this->productos();
    }

    /**
     * Médico asignado a la lectura del producto de ecografía.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-17
     */
    public function medico()
    {
        return $this->belongsTo(User::class, "medico_id");
    }

    /**
     * Usuario que registró el producto de la ecografía.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-18
     */
    public function usuarioRegistrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usua_regis_id');
    }

    /**
     * Alias de usuario que registró el producto de ecografía.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-18
     */
    public function usuaRegis(): BelongsTo
    {
        return $this->usuarioRegistrador();
    }

    /**
     * Orden de Worklist activa o asociada al producto ecográfico.
     *
     * @returns \Illuminate\Database\Eloquent\Relations\HasOne
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-12
     */
    public function worklistOrden()
    {
        return $this->hasOne(WorklistOrden::class, 'ecografia_producto_id');
    }
}
