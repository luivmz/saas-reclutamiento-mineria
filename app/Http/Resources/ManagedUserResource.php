<?php

namespace App\Http\Resources;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fase 2A: cuenta interna tal como la ve su administrador. Lista blanca de campos: nunca contraseña, hash, secretos
 * de segundo factor ni token de «recordarme».
 *
 * @mixin User
 */
class ManagedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->present(),
            'legacy_role' => $this->role->isLegacy(),
            'status' => AccountStatus::of($this->resource)->present(),
            'deactivated_at' => $this->deactivated_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'is_self' => $request->user()?->is($this->resource) ?? false,
        ];
    }
}
