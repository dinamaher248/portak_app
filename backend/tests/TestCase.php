<?php

namespace Tests;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Developer aid (Step 10): when PORTAK_CAPTURE_SHAPES=/path/file.jsonl is set, every handled API request appends one
     * line {method, uri, status, shape}. `shape` is the type tree of the JSON body (no values), so docs/15 can state the
     * real response shape of each endpoint. Inert unless the variable is set; never used by assertions.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $file = getenv('PORTAK_CAPTURE_SHAPES');
        if (is_string($file) && $file !== '') {
            $this->app['events']->listen(RequestHandled::class, function (RequestHandled $e) use ($file): void {
                $route = $e->request->route();
                if ($route === null || ! str_starts_with($route->uri(), 'api/v1/')) {
                    return;
                }
                $body = json_decode((string) $e->response->getContent(), true);
                file_put_contents($file, json_encode([
                    'method' => $e->request->method(),
                    'uri' => '/'.$route->uri(),
                    'status' => $e->response->getStatusCode(),
                    'shape' => is_array($body) ? self::shapeOf($body, 0) : gettype($body),
                    'code' => is_array($body) ? ($body['code'] ?? null) : null,
                ], JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);
            });
        }
    }

    /** @return mixed type tree: scalars become their type name, lists become [shapeOfFirstItems], maps keep keys. */
    protected static function shapeOf(mixed $v, int $depth): mixed
    {
        if (! is_array($v)) {
            return $v === null ? 'null' : get_debug_type($v);
        }
        if ($depth >= 6) {
            return 'array';
        }
        if ($v === [] || array_is_list($v)) {
            $merged = [];
            foreach (array_slice($v, 0, 3) as $item) {
                $s = self::shapeOf($item, $depth + 1);
                $merged = is_array($s) && is_array($merged) ? array_replace($merged, $s) : $s;
            }

            return $v === [] ? [] : [$merged];
        }
        $out = [];
        foreach ($v as $k => $item) {
            $out[$k] = self::shapeOf($item, $depth + 1);
        }

        return $out;
    }
}
