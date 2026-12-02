<?php
declare(strict_types=1);

namespace App\services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;

final class AuthService
{
    public function __construct(
        private DataService $datos
    ) {}

    private function claveJWT(): string
    {
        $archivo = '/run/secrets/jwt_key';

        if (!is_readable($archivo)) {
            throw new RuntimeException('Falta clave JWT');
        }

        $clave = trim(file_get_contents($archivo));

        if (strlen($clave) < 32) {
            throw new RuntimeException('Clave JWT insuficiente');
        }

        return $clave;
    }

    public function login(
        string $username,
        string $password
    ): ?array {

        $usuario = $this->datos->buscarUsuario($username);

        if (
            !$usuario ||
            !password_verify(
                $password,
                (string) $usuario['password_hash']
            ) ||
            (int) $usuario['usuario_activo'] !== 1 ||
            (int) $usuario['gimnasio_activo'] !== 1
        ) {
            return null;
        }

        $ahora = time();

        $payload = [
            'iss' => 'SistemaGimnasio',
            'aud' => 'SistemaGimnasioWebMovil',
            'sub' => (string) $usuario['id'],
            'gimnasio_id' => (int) $usuario['gimnasio_id'],
            'rol_id' => (int) $usuario['rol_id'],
            'iat' => $ahora,
            'nbf' => $ahora,
            'exp' => $ahora + 900
        ];

        return [
            'token' => JWT::encode(
                $payload,
                $this->claveJWT(),
                'HS256'
            ),
            'expires_in' => 900,
            'usuario' => $this->publico($usuario)
        ];
    }

    public function identificar(string $token): ?array
    {
        try {
            $payload = JWT::decode(
                $token,
                new Key($this->claveJWT(), 'HS256')
            );

            if (
                ($payload->iss ?? '') !== 'SistemaGimnasio' ||
                ($payload->aud ?? '') !== 'SistemaGimnasioWebMovil' ||
                !ctype_digit((string) ($payload->sub ?? '')) ||
                (int) $payload->sub <= 0
            ) {
                return null;
            }

            $usuario = $this->datos->buscarIdentidad(
                (int) $payload->sub
            );

            if (
                !$usuario ||
                (int) $usuario['usuario_activo'] !== 1 ||
                (int) $usuario['gimnasio_activo'] !== 1 ||
                (int) $usuario['gimnasio_id'] !==
                    (int) ($payload->gimnasio_id ?? -1) ||
                (int) $usuario['rol_id'] !==
                    (int) ($payload->rol_id ?? -1)
            ) {
                return null;
            }

            return $this->publico($usuario);

        } catch (Throwable $e) {
            return null;
        }
    }

    private function publico(array $usuario): array
    {
        return [
            'id' => (int) $usuario['id'],
            'gimnasio_id' => (int) $usuario['gimnasio_id'],
            'rol_id' => (int) $usuario['rol_id'],
            'username' => (string) $usuario['username'],
            'nombre_completo' => (string) $usuario['nombre_completo'],
            'rol' => (string) $usuario['rol']
        ];
    }
}
