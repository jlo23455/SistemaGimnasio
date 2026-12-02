<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

function sgRespuesta(
    Response $response,
    array $datos,
    int $codigo = 200
): Response {
    $response->getBody()->write(
        json_encode($datos, JSON_UNESCAPED_UNICODE)
    );

    return $response
        ->withHeader('Content-Type', 'application/json')
        ->withStatus($codigo);
}


function sgClaveInterna(Request $request): bool {
    $archivo = getenv('INTERNAL_KEY_FILE') ?: (
        is_readable('/run/secrets/internal_key')
            ? '/run/secrets/internal_key'
            : '/etc/secrets/internal_key'
    );

    if (!is_readable($archivo)) {
        return false;
    }

    $esperada = trim(file_get_contents($archivo));
    $recibida = $request->getHeaderLine('X-Internal-Key');

    return $esperada !== ''
        && hash_equals($esperada, $recibida);
}


$app->post(
    '/internal/auth/usuario',
    function (Request $request, Response $response)
        use ($container): Response {

        if (!sgClaveInterna($request)) {
            return sgRespuesta($response, [
                'success' => false,
                'message' => 'Acceso denegado'
            ], 403);
        }

        $datos = $request->getParsedBody();
        $username = $datos['username'] ?? null;

        if (!is_string($username) ||
            trim($username) === '' ||
            strlen($username) > 50) {
            return sgRespuesta($response, [
                'success' => false,
                'message' => 'Username invalido'
            ], 400);
        }

        try {
            $bd = $container->get('eloquent');

            $usuario = $bd->getConnection()
                ->table('usuarios as u')
                ->join(
                    'gimnasios as g',
                    'g.id',
                    '=',
                    'u.gimnasio_id'
                )
                ->join(
                    'roles as r',
                    'r.id',
                    '=',
                    'u.rol_id'
                )
                ->where('u.username', trim($username))
                ->select(
                    'u.id',
                    'u.gimnasio_id',
                    'u.rol_id',
                    'u.username',
                    'u.password_hash',
                    'u.nombre_completo',
                    'u.activo as usuario_activo',
                    'g.activo as gimnasio_activo',
                    'r.nombre as rol'
                )
                ->first();

            if (!$usuario) {
                return sgRespuesta($response, [
                    'success' => false
                ], 404);
            }

            return sgRespuesta($response, [
                'success' => true,
                'data' => (array) $usuario
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            return sgRespuesta($response, [
                'success' => false,
                'message' => 'Error interno'
            ], 500);
        }
    }
);

$app->get(
    '/internal/auth/identidad/{id}',
    function (Request $request, Response $response, array $args)
        use ($container): Response {

        if (!sgClaveInterna($request)) {
            return sgRespuesta($response, [
                'success' => false
            ], 403);
        }

        $id = $args['id'] ?? '';

        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            return sgRespuesta($response, [
                'success' => false
            ], 400);
        }

        try {
            $bd = $container->get('eloquent');

            $usuario = $bd->getConnection()
                ->table('usuarios as u')
                ->join('gimnasios as g', 'g.id', '=', 'u.gimnasio_id')
                ->join('roles as r', 'r.id', '=', 'u.rol_id')
                ->where('u.id', (int) $id)
                ->select(
                    'u.id',
                    'u.gimnasio_id',
                    'u.rol_id',
                    'u.username',
                    'u.nombre_completo',
                    'u.activo as usuario_activo',
                    'g.activo as gimnasio_activo',
                    'r.nombre as rol'
                )
                ->first();

            if (!$usuario) {
                return sgRespuesta($response, [
                    'success' => false
                ], 404);
            }

            return sgRespuesta($response, [
                'success' => true,
                'data' => (array) $usuario
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            return sgRespuesta($response, [
                'success' => false,
                'message' => 'Error interno'
            ], 500);
        }
    }
);
