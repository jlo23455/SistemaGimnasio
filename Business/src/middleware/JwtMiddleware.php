<?php
declare(strict_types=1);

namespace App\middleware;

use App\services\AuthService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

final class JwtMiddleware implements MiddlewareInterface
{
    public function __construct(
        private AuthService $auth
    ) {}

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {

        $cabecera = $request->getHeaderLine('Authorization');

        if (!preg_match('/^Bearer\s+(\S+)$/i', $cabecera, $partes)) {
            return $this->noAutorizado();
        }

        $usuario = $this->auth->identificar($partes[1]);

        if (!$usuario) {
            return $this->noAutorizado();
        }

        return $handler->handle(
            $request->withAttribute('usuario', $usuario)
        );
    }

    private function noAutorizado(): ResponseInterface
    {
        $response = new Response(401);

        $response->getBody()->write(
            json_encode([
                'success' => false,
                'message' => 'Sesion invalida o expirada'
            ])
        );

        return $response->withHeader(
            'Content-Type',
            'application/json'
        );
    }
}
