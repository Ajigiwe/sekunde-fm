<?php
declare(strict_types=1);

namespace App;

/**
 * Tiny regex router. Patterns use {name} placeholders, e.g.
 *   /{yyyy}/{mm}/{dd}/{slug}   with   ['yyyy' => '\d{4}', ...]
 */
final class Router
{
    /** @var array<int, array{method:string, regex:string, params:array<string,string>, handler:array}> */
    private array $routes = [];

    public function get(string $pattern, array $handler, array $where = []): void
    {
        $this->add('GET', $pattern, $handler, $where);
    }

    public function post(string $pattern, array $handler, array $where = []): void
    {
        $this->add('POST', $pattern, $handler, $where);
    }

    private function add(string $method, string $pattern, array $handler, array $where): void
    {
        $params = [];
        $regex = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use (&$params, $where): string {
            $params[] = $m[1];
            $constraint = $where[$m[1]] ?? '[^/]+';
            return '(?P<' . $m[1] . '>' . $constraint . ')';
        }, $pattern);

        $this->routes[] = [
            'method'  => $method,
            'regex'   => '#^' . $regex . '/?$#',
            'params'  => $params,
            'handler' => $handler,
        ];
    }

    public function dispatch(string $method, string $path): bool
    {
        $path = '/' . trim(parse_url($path, PHP_URL_PATH) ?? '/', '/');

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            $args = [];
            foreach ($route['params'] as $name) {
                $args[$name] = $matches[$name] ?? null;
            }
            [$class, $action] = $route['handler'];
            (new $class())->{$action}($args);
            return true;
        }

        return false;
    }
}
