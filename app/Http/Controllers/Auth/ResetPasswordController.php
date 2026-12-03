<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\PasswordRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Support\Facades\Hash;

class ResetPasswordController extends Controller
{
    use ResetsPasswords;

    protected $redirectTo = '/dashboard';

    /**
     * Inicializa el controlador permitiendo el restablecimiento incluso con sesión activa.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    public function __construct() {}

    /**
     * Reglas de validación para el restablecimiento de contraseñas.
     *
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-19
     */
    protected function rules()
    {
        return [
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRules::nueva()],
        ];
    }

    /**
     * Mensajes de error personalizados para la validación de contraseñas.
     *
     * @return array<string, string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-19
     */
    protected function validationErrorMessages()
    {
        return [
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ] + PasswordRules::mensajes();
    }

    /**
     * Asigna la contraseña cifrada al usuario y actualiza password_changed_at y estado.
     *
     * @param  User  $user
     * @param  string  $password
     * @return void
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-19
     */
    protected function setUserPassword($user, $password)
    {
        $user->password = Hash::make($password);
        $user->password_changed_at = now();
        $user->estado = true;
    }
}
