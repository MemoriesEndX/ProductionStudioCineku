<?php

use App\Http\Middleware\BrowserOrigin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: explode(',', $proxies));
        }
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->web(prepend: [BrowserOrigin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
        $exceptions->respond(function (Response $response) {
            $status = $response->getStatusCode();
            $response->headers->set('Content-Type', 'application/json');
            $errors = $status === 422 ? (json_decode($response->getContent(), true)['errors'] ?? []) : [];
            $response->setContent(json_encode(($errors ? ['errors' => $errors] : []) + ['error' => [
                'code' => 'HTTP_'.$status,
                'message' => Response::$statusTexts[$status] ?? 'Request failed',
            ]]));

            return $response;
        });
    })->create();
