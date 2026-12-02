<?php

namespace App\Domain\Auth\Entities;

/**
 * Capa Domain: entidad pura, sin Eloquent, sin Laravel.
 * Solo datos + reglas mínimas que no dependen de framework.
 */
final class ExternalUser
{
    public function __construct(
        public readonly int $id,
        public readonly string $usuario,
        public readonly string $email,
        public readonly string $nombre,
        public readonly string $apellidos,
        public readonly string $estatus,
        public readonly string $esSuper,
        public readonly ?\DateTimeImmutable $vigencia,
        public readonly bool $ipRestriccion,
    ) {}

    public function fullName(): string
    {
        return trim($this->nombre.' '.$this->apellidos);
    }

    // Nota: la vigencia NO es una fecha de expiración. El caso de uso la
    // valida como fecha del último cambio contra la política de
    // core_seg_contrasena (hoy: 90 días), igual que el servlet Java.
}
