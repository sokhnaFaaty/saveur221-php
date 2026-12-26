<?php

declare(strict_types=1);

namespace Core;

use App\Middleware\Middleware;
use Exceptions\AppException;

class Router
{
    private array $routes = [];

    public function __construct(private Container $container) {}

    public function get(string $path, array $action, array $middleware = []): void
    {
        $this->add('GET', $path, $action, $middleware);
    }

    public function post(string $path, array $action, array $middleware = []): void
    {
        $this->add('POST', $path, $action, $middleware);
    }

    private function add(string $method, string $path, array $action, array $middleware): void
    {
        $this->routes[] = [
            'method'     => $method,
            'path'       => $path,
            'action'     => $action,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(string $method, string $path): void
    {
        // HEAD = GET sans le corps (moteurs de recherche, outils de surveillance).
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $params = $this->match($route['path'], $path);
            if ($params === null) {
                continue;
            }

            try {
                if ($method === 'POST') {
                    $this->verifyCsrf();
                }

                $this->runMiddleware($route['middleware']);

                [$class, $action] = $route['action'];
                $controller = $this->container->make($class);
                $output = $controller->{$action}(...$params);

                if (is_string($output)) {
                    echo $output;
                }
                return;
            } catch (AppException $e) {
                $this->handleException($e);
                return;
            }
        }

        http_response_code(404);
        echo View::render('errors/404', ['title' => 'Page introuvable'], null);
    }

    private function match(string $pattern, string $path): ?array
    {
        $regex = preg_replace('#\{[a-zA-Z_]+\}#', '(\d+)', $pattern);
        $regex = '#^' . $regex . '$#';

        if (!preg_match($regex, $path, $matches)) {
            return null;
        }

        array_shift($matches);
        return array_map('intval', $matches);
    }

    private function runMiddleware(array $middleware): void
    {
        foreach ($middleware as $entry) {
            if (is_string($entry)) {
                if (str_contains($entry, ':')) {
                    [$name, $args] = array_pad(explode(':', $entry, 2), 2, '');
                    Middleware::$name(...explode(',', $args));
                } else {
                    Middleware::$entry();
                }
            }
        }
    }

    private function verifyCsrf(): void
    {
        $attendu = $_SESSION['csrf'] ?? '';
        $recu = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        // Un jeton vide n'est jamais valable : sinon il suffirait de ne rien envoyer.
        if (!is_string($recu) || $attendu === '' || !hash_equals($attendu, $recu)) {
            $message = 'Votre session a expiré, veuillez réessayer.';
            if (attendJson()) {
                repondreJson(['erreur' => $message], 419);
            }
            flash('error', $message);
            View::redirectBack();
        }
    }

    private function handleException(AppException $e): void
    {
        if ($e instanceof \Exceptions\NotFoundException) {
            http_response_code(404);
            echo View::render('errors/404', ['title' => 'Page introuvable'], null);
            return;
        }

        if ($e instanceof \Exceptions\AuthException) {
            flash('error', $e->getMessage());
            View::redirect('/connexion');
        }

        flash('error', $e->getMessage());
        View::redirectBack('/');
    }
}
