<?php
declare(strict_types=1);

use App\services\AuthService;
use App\services\DataService;
use App\middleware\JwtMiddleware;
use Respect\Validation\Validator as v;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

$authService = new AuthService(new DataService());

$app->post(
    '/api/auth/login',
    function (Request $request, Response $response)
        use ($authService): Response {

        $datos = $request->getParsedBody();

        if (!is_array($datos)) {
            $datos = [];
        }

        $username = $datos['username'] ?? null;
        $password = $datos['password'] ?? null;

        if (
            !is_string($username) ||
            !is_string($password) ||
            !v::stringType()->notEmpty()->length(1, 50)
                ->validate(trim($username)) ||
            !v::stringType()->notEmpty()->validate($password)
        ) {
            $respuesta = [
                'success' => false,
                'message' => 'Datos de acceso invalidos'
            ];

            $codigo = 400;

        } else {
            try {
                $resultado = $authService->login(
                    trim($username),
                    $password
                );

                if (!$resultado) {
                    $respuesta = [
                        'success' => false,
                        'message' => 'Credenciales invalidas'
                    ];

                    $codigo = 401;

                } else {
                    $respuesta = [
                        'success' => true,
                        'data' => $resultado
                    ];

                    $codigo = 200;
                }

            } catch (Throwable $e) {
                error_log($e->getMessage());

                $respuesta = [
                    'success' => false,
                    'message' => 'Servicio no disponible'
                ];

                $codigo = 503;
            }
        }

        $response->getBody()->write(
            json_encode($respuesta, JSON_UNESCAPED_UNICODE)
        );

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($codigo);
    }
);

$app->get(
    '/api/auth/me',
    function (Request $request, Response $response): Response {

        $response->getBody()->write(
            json_encode([
                'success' => true,
                'data' => $request->getAttribute('usuario')
            ], JSON_UNESCAPED_UNICODE)
        );

        return $response->withHeader(
            'Content-Type',
            'application/json'
        );
    }
)->add(new JwtMiddleware($authService));
