<?php
declare(strict_types=1);

namespace App\services;

use GuzzleHttp\Client;
use RuntimeException;

final class DataService
{
    private Client $cliente;

    public function __construct()
    {
        $archivo = '/run/secrets/internal_key';

        if (!is_readable($archivo)) {
            throw new RuntimeException('Falta clave interna');
        }

        $clave = trim(file_get_contents($archivo));

        $this->cliente = new Client([
            'base_uri' => rtrim(
                getenv('DATA_URL') ?: 'http://data',
                '/'
            ) . '/',
            'connect_timeout' => 5,
            'timeout' => 30,
            'http_errors' => false,
            'headers' => [
                'X-Internal-Key' => $clave,
                'Accept' => 'application/json'
            ]
        ]);
    }

    public function buscarUsuario(string $username): ?array
    {
        $respuesta = $this->cliente->post(
            'internal/auth/usuario',
            [
                'json' => [
                    'username' => $username
                ]
            ]
        );

        return $this->procesar($respuesta);
    }

    public function buscarIdentidad(int $id): ?array
    {
        $respuesta = $this->cliente->get(
            'internal/auth/identidad/' . $id
        );

        return $this->procesar($respuesta);
    }

    public function solicitar(
        string $metodo,
        string $ruta,
        array $opciones = []
    ): array {
        $respuesta = $this->cliente->request(
            $metodo,
            ltrim($ruta, '/'),
            $opciones
        );

        $contenido = json_decode(
            (string) $respuesta->getBody(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($contenido)) {
            throw new RuntimeException('Respuesta interna invalida');
        }

        return [
            'status' => $respuesta->getStatusCode(),
            'body' => $contenido
        ];
    }
    private function procesar($respuesta): ?array
    {
        $codigo = $respuesta->getStatusCode();

        if ($codigo === 404) {
            return null;
        }

        if ($codigo !== 200) {
            throw new RuntimeException(
                'Error de comunicacion con Data: ' . $codigo
            );
        }

        $datos = json_decode(
            (string) $respuesta->getBody(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($datos['data'] ?? null)) {
            throw new RuntimeException('Respuesta de Data invalida');
        }

        return $datos['data'];
    }
}

