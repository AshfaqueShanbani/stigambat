<?php
namespace App\Core;

/**
 * Router for the public front controller (index.php).
 * Pretty URLs (/course/12-name, /history, /sitemap.xml, /robots.txt) are rewritten by .htaccess to index.php?r=<route>.
 */
final class Router
{
    /** @var array<string, array{0:class-string,1:string}> */
    private array $routes = [];

    public function add(string $name, string $controller, string $method): self
    {
        $this->routes[strtolower($name)] = [$controller, $method];
        return $this;
    }

    public function resolve(string $name): ?array
    {
        $name = strtolower(trim($name, '/'));
        return $this->routes[$name] ?? null;
    }

    public function dispatch(string $name): void
    {
        $r = $this->resolve($name);
        if (!$r) { http_response_code(404); $r = $this->routes['404'] ?? null; if (!$r) { echo 'Not found'; return; } }
        [$cls, $m] = $r;
        (new $cls())->$m();
    }

    /** Run one controller action (the app/*.php entry files use this, so old links and bookmarks keep working). */
    public static function run(string $controller, string $method = 'index'): void
    {
        (new $controller())->$method();
    }
}
