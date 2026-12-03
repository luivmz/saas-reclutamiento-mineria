<?php

namespace App\Http\Requests\Administration;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fase 2A: alta de una cuenta interna. Solo se leen nombre, correo, rol y contraseña: la organización es siempre la
 * del administrador y cualquier otro dato enviado por el cliente se descarta (UserAdministrationService::create).
 */
class StoreManagedUserRequest extends FormRequest
{
    use NormalizesAccountEmail, PasswordValidationRules, ProfileValidationRules;

    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules(),
            'role' => ['required', Rule::enum(UserRole::class)->only(UserRole::assignableByAdministrator())],
            'password' => $this->passwordRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Ya existe una cuenta con este correo. Las cuentas existentes no se convierten en cuentas internas.',
            'role.enum' => 'Elija Administrador o Recursos Humanos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'role' => 'rol',
            'password' => 'contraseña',
        ];
    }
}
