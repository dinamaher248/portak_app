<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/** Step 10 (F-05): an `int` controller parameter without a route constraint turns a malformed id into a 500 instead of a 404. */
final class RouteParameterConstraintsTest extends TestCase
{
    public function test_every_int_route_parameter_is_constrained_to_digits(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_starts_with($route->uri(), 'api/') || ! str_contains($action, '@')) {
                continue;
            }
            [$class, $method] = explode('@', $action);
            if (! method_exists($class, $method)) {
                continue;
            }
            foreach ((new ReflectionMethod($class, $method))->getParameters() as $param) {
                $type = $param->getType();
                if ($type instanceof ReflectionNamedType && $type->getName() === 'int' && in_array($param->getName(), $route->parameterNames(), true)) {
                    $where = $route->wheres[$param->getName()] ?? null;
                    if ($where === null || ! in_array($where, ['[0-9]+', '\d+'], true)) {
                        $missing[] = $route->uri().' {'.$param->getName().'}';
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'add ->whereNumber() to these routes');
    }
}
