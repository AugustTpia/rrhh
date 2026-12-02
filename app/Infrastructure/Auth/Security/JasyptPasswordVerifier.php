<?php

namespace App\Infrastructure\Auth\Security;

use App\Domain\Auth\Contracts\PasswordVerifierInterface;
use RuntimeException;

/**
 * Capa Infrastructure: ADAPTADOR Jasypt PBEWithMD5AndDES (SunJCE).
 *
 * Reproduce el cifrado real del sistema legacy de El Gigante (no el AES del
 * JavaScript de transporte, que solo cifra el password en el navegador):
 *  - Valor guardado: Base64(sal de 8 bytes + texto cifrado en bloques de 8).
 *  - Derivación PBKDF1: MD5(clave + sal) y 999 rondas más de MD5, 1000 en total.
 *  - DES key = primeros 8 bytes de la derivación, IV = siguientes 8 bytes.
 *  - Triple DES con tres claves iguales equivale a DES (OpenSSL des-ede3-cbc).
 *
 * La clave maestra es SEC_ENCRYP (core_parametros_generales). El proveedor
 * la resuelve (BD primero, .env como respaldo); aquí solo se usa.
 *
 * Referencia: tools/login-php/AutenticacionGiganteAzul.php del equipo de
 * Sistemas, verificado por ellos contra valores generados con los JAR de Java.
 */
final class JasyptPasswordVerifier implements PasswordVerifierInterface
{
    public function __construct(
        private readonly string $key,
    ) {}

    public function verify(string $plainPassword, string $storedValue): bool
    {
        $storedValue = trim($storedValue);

        if ($storedValue === '' || $plainPassword === '') {
            return false;
        }

        // El cifrado Jasypt usa sal aleatoria por valor: cifrar de nuevo nunca
        // daría el mismo texto, así que el único camino es descifrar y comparar.
        $decrypted = $this->decrypt($storedValue);

        return $decrypted !== null && hash_equals($decrypted, $plainPassword);
    }

    /**
     * Descifra un valor Jasypt. Devuelve null si el formato es inválido o
     * el relleno no valida (clave incorrecta o valor corrupto).
     */
    private function decrypt(string $base64): ?string
    {
        $raw = base64_decode($base64, strict: true);

        if ($raw === false || strlen($raw) < 16 || strlen($raw) % 8 !== 0) {
            return null;
        }

        $salt = substr($raw, 0, 8);
        $ciphertext = substr($raw, 8);

        // SunJCE exige clave ASCII imprimible.
        if (preg_match('/\A[\x20-\x7E]+\z/', $this->key) !== 1) {
            throw new RuntimeException('SEC_ENCRYP tiene un formato incompatible con SunJCE.');
        }

        // PBKDF1 con MD5, 1000 rondas en total.
        $derived = md5($this->key.$salt, true);

        for ($round = 1; $round < 1000; $round++) {
            $derived = md5($derived, true);
        }

        $desKey = substr($derived, 0, 8);
        $iv = substr($derived, 8, 8);

        $plain = openssl_decrypt($ciphertext, 'des-ede3-cbc', str_repeat($desKey, 3), OPENSSL_RAW_DATA, $iv);

        return $plain === false ? null : $plain;
    }
}
