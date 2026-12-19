<?php

declare(strict_types=1);

/*
| Developer tool (Step 10): prints the endpoint tables of docs/15-flutter-api-handoff.md straight from the code.
|
|   php tools/api-handoff.php > /tmp/endpoints.md
|
| Source of truth = the router (`route:list`) + the controller method source (inline `validate([...])` rules, the
| success status, the Idempotency-Key header). Nothing here is a decision; it only reads. Read-only: no database access.
*/

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @return array{aud: list<string>, perms: list<string>, throttle: list<string>, sf: bool, auth: bool} */
function describeMiddleware(Route $route): array
{
    $out = ['aud' => [], 'perms' => [], 'throttle' => [], 'sf' => false, 'auth' => false];
    foreach (app('router')->gatherRouteMiddleware($route) as $m) {
        if (! is_string($m)) {
            continue;
        }
        if (str_contains($m, 'Authenticate:sanctum')) {
            $out['auth'] = true;
        } elseif (str_contains($m, 'EnsureTokenAudience')) {
            $out['aud'] = str_contains($m, ':') ? explode(',', substr($m, strpos($m, ':') + 1)) : ['*'];
        } elseif (str_contains($m, 'RequirePermission:')) {
            $out['perms'] = array_merge($out['perms'], explode(',', substr($m, strpos($m, ':') + 1)));
        } elseif (str_contains($m, 'RequireVerifiedSecondFactor')) {
            $out['sf'] = true;
        } elseif (str_contains($m, 'ThrottleRequests:')) {
            $out['throttle'][] = substr($m, strpos($m, ':') + 1);
        }
    }

    return $out;
}

/** @return array{body: string, status: int, idem: bool, query: bool, form_request: string} */
function describeAction(Route $route): array
{
    $res = ['body' => '', 'status' => 200, 'idem' => false, 'query' => false, 'form_request' => ''];
    $action = $route->getActionName();
    if (! str_contains($action, '@')) {
        return $res;
    }
    [$class, $method] = explode('@', $action);
    if (! class_exists($class) || ! method_exists($class, $method)) {
        return $res;
    }
    $rm = new ReflectionMethod($class, $method);
    $lines = array_slice(file((string) $rm->getFileName()), $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1);
    $src = implode('', $lines);

    $res['idem'] = str_contains($src, 'Idempotency-Key');
    foreach ($rm->getParameters() as $param) {
        $type = $param->getType();
        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), \Illuminate\Foundation\Http\FormRequest::class)) {
            try {
                $rules = (new ($type->getName()))->rules();
                $parts = [];
                foreach ($rules as $field => $rule) {
                    $parts[] = '`'.$field.'` '.str_replace('|', '\\|', is_array($rule) ? implode('|', array_map(fn ($r) => is_object($r) ? class_basename($r::class) : (string) $r, $rule)) : (string) $rule);
                }
                $res['form_request'] = implode('<br>', $parts);
            } catch (Throwable) {
                $res['form_request'] = '(see request class)';
            }
        }
    }
    if (preg_match('/ApiResponse::success\((?:[^;]*?),\s*(?:null|[^,;]*?),\s*(\d{3})/s', $src, $m)) {
        if (in_array((int) $m[1], [200, 201, 202, 204], true)) {
            $res['status'] = (int) $m[1];
        }
    }
    $pos = strpos($src, 'validate([');
    if ($pos !== false) {
        $i = $pos + strlen('validate(');
        $depth = 0;
        $buf = '';
        for ($n = strlen($src); $i < $n; $i++) {
            $ch = $src[$i];
            $buf .= $ch;
            if ($ch === '[') {
                $depth++;
            } elseif ($ch === ']') {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            }
        }
        $buf = trim(preg_replace('/\s+/', ' ', $buf));
        $res['body'] = $buf;
    }

    return $res;
}

/** Splits the body of a PHP array literal into top-level "key => value" pairs, honouring quotes and nested brackets. */
function topLevelPairs(string $literal): array
{
    $inner = trim($literal);
    $inner = substr($inner, 1, -1);
    $pairs = [];
    $depth = 0;
    $quote = null;
    $buf = '';
    for ($i = 0, $n = strlen($inner); $i < $n; $i++) {
        $ch = $inner[$i];
        if ($quote !== null) {
            $buf .= $ch;
            if ($ch === '\\') {
                $buf .= $inner[++$i] ?? '';
            } elseif ($ch === $quote) {
                $quote = null;
            }
            continue;
        }
        if ($ch === "'" || $ch === '"') {
            $quote = $ch;
            $buf .= $ch;
        } elseif ($ch === '[' || $ch === '(') {
            $depth++;
            $buf .= $ch;
        } elseif ($ch === ']' || $ch === ')') {
            $depth--;
            $buf .= $ch;
        } elseif ($ch === ',' && $depth === 0) {
            $pairs[] = trim($buf);
            $buf = '';
        } else {
            $buf .= $ch;
        }
    }
    if (trim($buf) !== '') {
        $pairs[] = trim($buf);
    }

    return $pairs;
}

/** Compact "field: rule|rule" view of a validate() array literal. */
function compactRules(string $literal): string
{
    if ($literal === '') {
        return '—';
    }
    $items = [];
    foreach (topLevelPairs($literal) as $pair) {
        if (! preg_match("/^'([^']+)'\\s*=>\\s*(.+)$/s", $pair, $m)) {
            continue;
        }
        $value = trim($m[2]);
        $rules = str_starts_with($value, '[') ? implode('|', array_map('trim', topLevelPairs($value))) : $value;
        $rules = str_replace(["'", '"'], '', $rules);
        $items[] = '`'.$m[1].'` '.str_replace('|', '\\|', trim($rules));
    }

    return $items === [] ? '(dynamic)' : implode('<br>', $items);
}

/** Endpoints whose rules live in a service/closure, so reflection cannot see them. Copied from the controller code. */
const OVERRIDES = [
    'POST /api/v1/customer/services/{service}/submissions' => '`form_version` required\|integer\|min:1<br>`answers` sometimes\|object (field key => value)<br>`files` sometimes\|array<br>`draft` sometimes\|boolean',
    'PUT /api/v1/customer/submissions/{submission}' => '`form_version` sometimes\|integer\|min:1<br>`answers` sometimes\|object<br>`files` sometimes\|array<br>`draft` sometimes\|boolean',
    'PUT /api/v1/admin/services/{service}/paths/{path}' => 'MODES',
];

function resolveTokens(string $text): string
{
    $map = [
        '.implode(,, ServiceCatalogue::PATHS)' => implode(',', \App\Modules\Services\Services\ServiceCatalogue::PATHS),
        '.implode(,, (array) config(portak_clearance.document_kinds))' => implode(',', (array) config('portak_clearance.document_kinds')),
        '.config(portak_sourcing.clarification.max_length)' => (string) config('portak_sourcing.clarification.max_length'),
    ];

    $text = str_replace('`audience` required\\|string\\|In', '`audience` required\\|in:'.implode(',', \App\Modules\Auth\Enums\Audience::values()), $text);

    return strtr($text, $map);
}

$rows = [];
foreach (RouteFacade::getRoutes() as $route) {
    /** @var Route $route */
    if (! str_starts_with($route->uri(), 'api/v1/')) {
        continue;
    }
    $mw = describeMiddleware($route);
    $act = describeAction($route);
    $uri = substr($route->uri(), strlen('api/v1'));
    $methods = array_values(array_diff($route->methods(), ['HEAD']));
    $segments = explode('/', trim($uri, '/'));
    $aud = $mw['aud'] === [] ? 'public' : implode(',', $mw['aud']);
    $rows[] = [
        'group' => $aud === '*' ? 'any_authenticated' : $aud,
        'seg' => $segments[0],
        'method' => implode('|', $methods),
        'uri' => '/api/v1'.$uri,
        'perm' => implode(', ', $mw['perms']),
        'sf' => $mw['sf'],
        'throttle' => implode(' ', $mw['throttle']),
        'body' => $act['form_request'] !== '' ? $act['form_request'] : compactRules($act['body']),
        'status' => $act['status'],
        'idem' => $act['idem'],
        'action' => class_basename(explode('@', $route->getActionName())[0]).'@'.(explode('@', $route->getActionName())[1] ?? ''),
    ];
}

usort($rows, fn ($a, $b) => [$a['group'], $a['uri'], $a['method']] <=> [$b['group'], $b['uri'], $b['method']]);

$titles = [
    'public' => 'Public (no token)',
    'any_authenticated' => 'Any signed-in audience (session, files, notifications, org)',
    'customer_app' => 'Customer app (`customer_app`)',
    'driver_app' => 'Driver app (`driver_app`)',
    'transport_portal' => 'Transport company portal (`transport_portal`)',
    'broker_app' => 'Customs broker app (`broker_app`)',
    'china_partner_portal' => 'China Partner portal (`china_partner_portal`)',
    'staff_dashboard' => 'Admin dashboard (`staff_dashboard`)',
];

if (in_array('--postman', $argv, true)) {
    $folders = [];
    foreach ($rows as $r) {
        $path = preg_replace('/\{(\w+)\}/', ':$1', substr($r['uri'], strlen('/api/v1')));
        $fields = [];
        if (preg_match_all('/`([a-z_]+)`/', (string) $r['body'], $mm)) {
            $fields = array_fill_keys(array_unique($mm[1]), '');
        }
        $isWrite = ! in_array($r['method'], ['GET', 'DELETE'], true);
        $headers = [['key' => 'Accept', 'value' => 'application/json'], ['key' => 'Accept-Language', 'value' => 'ar']];
        if ($r['group'] !== 'public') {
            $headers[] = ['key' => 'Authorization', 'value' => 'Bearer {{token}}'];
        }
        if ($r['idem']) {
            $headers[] = ['key' => 'Idempotency-Key', 'value' => '{{$guid}}'];
        }
        $item = [
            'name' => $r['method'].' '.$path,
            'request' => [
                'method' => explode('|', $r['method'])[0],
                'header' => $headers,
                'url' => ['raw' => '{{base_url}}'.$path, 'host' => ['{{base_url}}'], 'path' => array_values(array_filter(explode('/', $path)))],
            ],
        ];
        if ($isWrite && $r['uri'] !== '/api/v1/files') {
            $item['request']['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
            $item['request']['body'] = ['mode' => 'raw', 'raw' => json_encode($fields === [] ? new stdClass : $fields, JSON_PRETTY_PRINT)];
        }
        $folders[$r['group']][] = $item;
    }
    $collection = [
        'info' => ['name' => 'Portak API v1 (generated)', 'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json', 'description' => 'Generated by tools/api-handoff.php --postman. Set base_url (e.g. http://127.0.0.1:8000/api/v1) and token (from /auth/otp/verify). Bodies list the field names only.'],
        'variable' => [['key' => 'base_url', 'value' => 'http://127.0.0.1:8000/api/v1'], ['key' => 'token', 'value' => '']],
        'item' => array_map(fn ($g, $items) => ['name' => $g, 'item' => $items], array_keys($folders), array_values($folders)),
    ];
    echo json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    fwrite(STDERR, 'postman requests: '.count($rows)."\n");
    exit(0);
}

$count = 0;
$group = null;
foreach ($rows as $r) {
    if ($r['group'] !== $group) {
        $group = $r['group'];
        echo "\n### ".($titles[$group] ?? $group)."\n\n";
        echo "| Method | Path | Permission | Body / query rules (from code) | OK | Notes |\n|---|---|---|---|---|---|\n";
    }
    $notes = array_filter([
        $r['idem'] ? '`Idempotency-Key` required' : null,
        $r['sf'] ? 'second factor verified' : null,
        $r['throttle'] !== '' ? 'throttle '.$r['throttle'] : null,
    ]);
    $r['body'] = resolveTokens($r['body']);
    $r['body'] = OVERRIDES[$r['method'].' '.$r['uri']] ?? $r['body'];
    $r['body'] = $r['body'] === 'MODES' ? '`mode` required\\|in:'.implode(',', \App\Modules\Services\Services\ServiceCatalogue::MODES) : $r['body'];
    echo '| '.$r['method'].' | `'.$r['uri'].'` | '.($r['perm'] !== '' ? '`'.$r['perm'].'`' : '—').' | '.$r['body'].' | '.$r['status'].' | '.implode('; ', $notes)." |\n";
    $count++;
}
fwrite(STDERR, "rows: {$count}\n");
