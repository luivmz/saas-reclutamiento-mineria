<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Lote funcional (R-08): el límite de intentos fallidos de acceso sale de la configuración explícita
 * (config/castor.php), porque el informe no aprobó un umbral. Al superarlo, ni la contraseña correcta entra hasta que
 * pase el bloqueo.
 */
class LoginThrottleConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_is_blocked_after_the_configured_number_of_failures(): void
    {
        config(['castor.login.max_attempts' => 3, 'castor.login.decay_minutes' => 1]);
        RateLimiter::clear('login');
        $user = User::factory()->create(['email' => 'limite@correo.test']);

        foreach (range(1, 3) as $attempt) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrecta'])->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_the_default_threshold_is_five_attempts_per_minute(): void
    {
        $this->assertSame(5, config('castor.login.max_attempts'));
        $this->assertSame(1, config('castor.login.decay_minutes'));
    }
}
