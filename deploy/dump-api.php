<?php

// TASK-184: generator scaffold for docs/api.md — dumps every route with its
// middleware and the validation rules of the FormRequest / inline validate()
// calls detected in the controller method. Output consumed by the docs writer.

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Route;

$rows = [];
foreach (Route::getRoutes() as $r) {
    $action = $r->getAction('uses');
    if (! is_string($action) || ! str_contains($action, '@')) {
        if ($r->getAction('controller')) {
            $action = $r->getAction('controller');
        }
    }
    if (! is_string($action) || ! str_contains($action, '@')) {
        continue; // closures/framework routes
    }
    [$class, $method] = explode('@', $action);
    if (! class_exists($class)) {
        continue;
    }
    $mw = array_values(array_filter($r->gatherMiddleware(), fn ($m) => ! str_starts_with($m, 'web') && ! str_starts_with($m, 'bindings')));

    $ref = new ReflectionMethod($class, $method);
    $rules = [];
    foreach ($ref->getParameters() as $p) {
        $type = $p->getType()?->getName();
        if ($type && is_subclass_of($type, Illuminate\Foundation\Http\FormRequest::class)) {
            $req = new $type;
            $refReq = new ReflectionMethod($type, 'rules');
            // rules() of some requests touch $this->user(); guard with a null-safe shim
            try {
                $fake = $type::createFromRequest(Illuminate\Http\Request::create('/'));
                $fake->setUserResolver(fn () => new App\Models\User(['id' => 1]));
                $rules = $refReq->invoke($fake);
            } catch (Throwable $e) {
                $rules = ['__note' => 'dynamic rule: '.$e::class];
            }
            $rules['_via'] = class_short($type);
        }
    }

    if ($rules === []) {
        // inline $request->validate([...]) extraction
        $src = file_get_contents((new ReflectionClass($class))->getFileName());
        if ($src && preg_match('/public function '.$method.'\((?:[^)]*)\)\s*:\s*[\w\\\\|]+\s*\{(.{0,1500}?)->validate\(\s*(\[[^\]]*\])\s*\)/s', $src, $m)) {
            $rules = ['_inline' => trim($m[2])];
        }
    }

    $rows[] = [
        'rules_clean' => sanitize($rules),
        'method' => implode('|', array_diff($r->methods(), ['HEAD'])),
        'uri' => '/'.$r->uri(),
        'name' => $r->getName(),
        'middleware' => $mw,
        'action' => $action,
        'rules' => $rules,
    ];
}

function sanitize(mixed $v): mixed
{
    if ($v instanceof Closure) {
        return 'closure';
    }
    if (is_object($v)) {
        return 'rule:'.substr(strrchr(get_class($v), '\\') ?: $v, 1);
    }
    if (is_array($v)) {
        return array_map('sanitize', $v);
    }

    return $v;
}

function class_short(string $fqcn): string
{
    return substr($fqcn, strrpos($fqcn, '\\') + 1);
}

echo json_encode($rows, JSON_PRETTY_PRINT);
