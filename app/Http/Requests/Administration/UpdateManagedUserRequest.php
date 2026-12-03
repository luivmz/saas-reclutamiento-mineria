<?php

namespace App\Http\Requests\Administration;

use App\Concerns\ProfileValidationRules;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Users\UserAdministrationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fase 2A: edición de una cuenta interna (nombre, correo y rol). El rol es opcional porque las cuentas heredadas no
 * lo cambian; las reglas de rol (asignables, heredados, el propio y el último administrador) las aplica el servicio.
 * La cuenta se resuelve dentro de la organización del administrador antes de validar: una ajena responde 404.
 */
class UpdateManagedUserRequest extends FormRequest
{
    use NormalizesAccountEmail, ProfileValidationRules;

    private ?User $managedUser = null;

    public function managedUser(): User
    {
        return $this->managedUser ??= app(UserAdministrationService::class)
            ->find($this->user(), (string) $this->route('managedUser'));
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->managedUser());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($this->managedUser()->id),
            'role' => ['sometimes', 'required', Rule::enum(UserRole::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Ya existe otra cuenta con este correo.',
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
        ];
    }
}
