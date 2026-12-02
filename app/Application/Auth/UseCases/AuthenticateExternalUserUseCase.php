<?php

namespace App\Application\Auth\UseCases;

use App\Domain\Auth\Contracts\ExternalUserRepositoryInterface;
use App\Domain\Auth\Contracts\PasswordVerifierInterface;

/**
 * Capa Application: CASO DE USO.
 * Reproduce la autenticación del servlet Java (tools/login-php del equipo):
 * normalizar credenciales -> buscar usuario -> validar password (Jasypt) ->
 * estatus -> vigencia por política -> restricción de IP.
 * No conoce Eloquent ni MariaDB ni Jasypt, solo habla con puertos (interfaces).
 */
final class AuthenticateExternalUserUseCase
{
    /** Caracteres que FCom.injectionFree() quita (igual que el servlet). */
    private const FILTERED_CHARS = ["'", '"', '--'];

    public function __construct(
        private readonly ExternalUserRepositoryInterface $users,
        private readonly PasswordVerifierInterface $passwords,
    ) {}

    /**
     * @return array{ok: bool, reason: string, user_id: ?int, authenticatable: mixed}
     */
    public function handle(string $login, string $plainPassword, string $ip = ''): array
    {
        // El servlet convierte el usuario a mayúsculas y quita estos
        // caracteres en ambos campos, antes de cualquier validación.
        $login = $this->injectionFree(mb_strtoupper(trim($login), 'UTF-8'));
        $plainPassword = $this->injectionFree($plainPassword);

        if ($login === '' || $plainPassword === '') {
            return $this->fail('Credenciales inválidas.');
        }

        $entity = $this->users->findByLogin($login);

        if ($entity === null) {
            return $this->fail('Usuario no encontrado.');
        }

        // Una cuenta inactiva no puede abrir sesión.
        if ($entity->estatus === 'IN') {
            return $this->fail('Cuenta inactiva.');
        }

        $stored = $this->users->getPasswordHash($login);

        if ($stored === null || ! $this->passwords->verify($plainPassword, $stored)) {
            return $this->fail('Credenciales inválidas.');
        }

        // Java mide la vigencia en periodos completos de 24 horas desde
        // core_usuario.vigencia, contra la política de core_seg_contrasena
        // (hoy: 90 días). No es una fecha de expiración.
        $maxDays = $this->users->passwordMaxAgeDays();

        if ($maxDays === null || $entity->vigencia === null) {
            return $this->fail('Vigencia no configurada.');
        }

        $daysSinceChange = intdiv(time() - $entity->vigencia->getTimestamp(), 86400);

        if ($daysSinceChange >= $maxDays) {
            return $this->fail('Contraseña vencida.');
        }

        // Para cuentas con restricción, se exige un permiso activo para la IP.
        // Una acción de bloqueo prevalece si hay permisos duplicados.
        if ($entity->ipRestriccion) {
            $actions = $this->users->ipActions($entity->id, $ip);

            if ($actions === [] || in_array('BL', $actions, true)) {
                return $this->fail('Sin permiso para esta IP.');
            }
        }

        return [
            'ok' => true,
            'reason' => 'ok',
            'user_id' => $entity->id,
            'authenticatable' => $this->users->findAuthenticatable($login),
        ];
    }

    private function injectionFree(string $value): string
    {
        return str_replace(self::FILTERED_CHARS, '', $value);
    }

    /** @return array{ok: false, reason: string, user_id: null, authenticatable: null} */
    private function fail(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason, 'user_id' => null, 'authenticatable' => null];
    }
}
