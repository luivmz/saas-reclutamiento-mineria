<?php

namespace Database\Seeders\Support;

use App\Models\Organization;

/**
 * La organización propia de El Castor, distinta de la organización demo heredada (el colegio). Se identifica por su
 * slug, un atributo persistente y único; nunca por su nombre. Se crea si falta, también sobre una base nueva.
 */
final class ElCastorOrganization
{
    public const SLUG = 'el-castor';

    public const NAME = 'El Castor';

    public static function ensure(): Organization
    {
        $organization = Organization::query()->where('slug', self::SLUG)->first();

        if ($organization !== null) {
            return $organization;
        }

        $organization = new Organization;
        $organization->forceFill(['name' => self::NAME, 'slug' => self::SLUG, 'is_active' => true])->save();

        return $organization;
    }
}
