<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
        $exceptions->respond(function (Response $response) {
            $status = $response->getStatusCode();
            $response->headers->set('Content-Type', 'application/json');
            $response->setContent(json_encode(['error' => [
                'code' => 'HTTP_'.$status,
                'message' => Response::$statusTexts[$status] ?? 'Request failed',
            ]]));

            return $response;
        });
    })->create();
