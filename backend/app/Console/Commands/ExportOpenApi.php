<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EndpointController;
use App\Http\Controllers\Api\KeyController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\ProjectController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

class ExportOpenApi extends Command
{
    protected $signature = 'pulse:openapi {--path=../docs/openapi.json}';

    protected $description = 'Export the versioned API contract as OpenAPI 3.0';

    public function handle(): int
    {
        $string = fn ($max = 255) => ['type' => 'string', 'maxLength' => $max];
        $number = fn ($min, $max) => ['type' => 'integer', 'minimum' => $min, 'maximum' => $max];
        $enum = fn ($v) => ['type' => 'string', 'enum' => $v];
        $schemas = [
            'Project' => ['required' => ['name', 'environment'], 'properties' => ['name' => $string(120), 'description' => $string(2000), 'environment' => $enum(['development', 'staging', 'production'])]],
            'Endpoint' => ['required' => ['project_id', 'name', 'url', 'method', 'expected_status', 'interval_seconds', 'timeout_seconds', 'slow_threshold_ms', 'failure_threshold', 'active'], 'properties' => ['project_id' => ['type' => 'integer'], 'name' => $string(120), 'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Public HTTP(S) URL on port 80 or 443. No credentials, fragments, reserved IPs or private DNS answers. Redirects disabled.'], 'method' => $enum(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']), 'headers' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'writeOnly' => true], 'body' => ['type' => 'string', 'writeOnly' => true], 'expected_status' => $number(100, 599), 'interval_seconds' => $number(60, 86400), 'timeout_seconds' => $number(1, 30), 'slow_threshold_ms' => $number(1, 30000), 'failure_threshold' => $number(1, 20), 'active' => ['type' => 'boolean']]],
            'Login' => ['required' => ['email', 'password'], 'properties' => ['email' => ['type' => 'string', 'format' => 'email'], 'password' => ['type' => 'string', 'format' => 'password']]],
            'Register' => ['required' => ['name', 'email', 'password', 'password_confirmation'], 'properties' => ['name' => $string(120), 'email' => ['type' => 'string', 'format' => 'email'], 'password' => ['type' => 'string', 'minLength' => 12, 'description' => 'Uppercase, lowercase and number required.'], 'password_confirmation' => $string()]],
            'Profile' => ['required' => ['name'], 'properties' => ['name' => $string(120), 'password' => ['type' => 'string', 'minLength' => 12], 'password_confirmation' => $string(), 'current_password' => $string()]],
            'Forgot' => ['required' => ['email'], 'properties' => ['email' => ['type' => 'string', 'format' => 'email']]],
            'Reset' => ['required' => ['email', 'token', 'password', 'password_confirmation'], 'properties' => ['email' => ['type' => 'string', 'format' => 'email'], 'token' => $string(), 'password' => ['type' => 'string', 'minLength' => 12], 'password_confirmation' => $string()]],
            'Key' => ['required' => ['name', 'scopes'], 'properties' => ['name' => $string(120), 'scopes' => ['type' => 'array', 'items' => $enum(['read', 'write']), 'minItems' => 1, 'uniqueItems' => true], 'expires_at' => ['type' => 'string', 'format' => 'date-time']]],
            'IncidentUpdate' => ['required' => ['status', 'message'], 'properties' => ['status' => $enum(['investigating', 'identified', 'monitoring', 'resolved']), 'message' => $string(2000)]],
            'Notification' => ['required' => ['name', 'channel', 'events', 'active', 'failure_threshold', 'slow_threshold_ms'], 'properties' => ['name' => $string(120), 'channel' => $enum(['email', 'webhook']), 'destination' => ['type' => 'string', 'writeOnly' => true, 'description' => 'Email address or public HTTPS webhook. Required on creation; omit on update to preserve.'], 'api_endpoint_id' => ['type' => 'integer', 'nullable' => true], 'events' => ['type' => 'array', 'items' => $enum(['downtime', 'recovery', 'slow', 'repeated_failure'])], 'active' => ['type' => 'boolean'], 'failure_threshold' => $number(1, 20), 'slow_threshold_ms' => $number(1, 30000)]],
            'AdminUser' => ['required' => ['name', 'role_id'], 'properties' => ['name' => $string(120), 'role_id' => ['type' => 'integer', 'enum' => [1, 2]]]],
            'SystemConfiguration' => ['required' => ['allowed_hosts', 'max_response_bytes'], 'properties' => ['allowed_hosts' => ['type' => 'array', 'items' => ['type' => 'string']], 'max_response_bytes' => $number(65536, 2097152)]],
        ];
        foreach ($schemas as &$schema) {
            $schema = ['type' => 'object', ...$schema];
        } unset($schema);
        $paths = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $uri = '/'.str_replace(['{project}', '{endpoint}'], ['{id}', '{id}'], $route->uri());
            $action = class_basename($route->getControllerClass()).'_'.$route->getActionMethod();
            $actionMethod = $route->getActionMethod();
            $public = in_array($actionMethod, ['login', 'register', 'sessionLogin', 'sessionRegister', 'forgot', 'reset'], true);
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $sessionSecurity = ['sessionCookie' => []];
                if ($method !== 'GET') {
                    $sessionSecurity['csrfToken'] = [];
                }
                $security = in_array($actionMethod, ['sessionLogin', 'sessionRegister'], true)
                    ? [['csrfToken' => []]]
                    : ($public
                        ? []
                        : ($actionMethod === 'sessionLogout'
                            ? [$sessionSecurity]
                            : [['bearerAuth' => []], ['apiKey' => []], $sessionSecurity]));
                $op = ['operationId' => $action.'_'.$method, 'tags' => [explode('/', substr($uri, 8))[0]], 'summary' => ucwords(str_replace('_', ' ', $action)), 'security' => $security, 'responses' => []];
                foreach ([200 => 'Success', 201 => 'Created', 202 => 'Queued', 401 => 'Unauthenticated', 403 => 'Forbidden or key scope denied', 404 => 'Resource not found', 419 => 'CSRF token or stateful browser session missing', 422 => 'Validation failed', 429 => 'Rate limit exceeded', 500 => 'Unexpected error'] as $code => $description) {
                    $op['responses'][(string) $code] = ['description' => $description, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['description' => 'Resource, analytics or paginator. Paginated data includes data, current_page, last_page, per_page and total.'], 'message' => ['type' => 'string'], 'errors' => ['type' => 'object']]]]]];
                }
                if (str_contains($uri, '{id}')) {
                    $op['parameters'][] = ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]];
                }
                if ($method === 'GET') {
                    foreach (['page', 'per_page', 'search', 'endpoint_id', 'project_id', 'status_code', 'status', 'from', 'to', 'days'] as $parameter) {
                        $op['parameters'][] = ['name' => $parameter, 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => match ($parameter) {
                            'per_page' => '1–100; default 20','days' => '1–90; default 7 (analytics)','from','to' => 'ISO date/time for logs; to must follow from',default => 'Supported on relevant list or analytics routes; see README.'
                        }];
                    }
                }
                $schema = match ($route->getControllerClass()) {
                    ProjectController::class => 'Project',EndpointController::class => 'Endpoint',KeyController::class => 'Key',NotificationController::class => 'Notification',OperationsController::class => 'IncidentUpdate',AdminController::class => $route->getActionMethod() === 'saveConfiguration' ? 'SystemConfiguration' : 'AdminUser',AuthController::class => match ($route->getActionMethod()) {
                        'register', 'sessionRegister' => 'Register','login', 'sessionLogin' => 'Login','profile' => 'Profile','forgot' => 'Forgot','reset' => 'Reset',default => null
                    },default => null
                };
                if (in_array($method, ['POST', 'PUT', 'PATCH'], true) && $schema && ! in_array($route->getActionMethod(), ['test', 'retry', 'logout'])) {
                    $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$schema]]]];
                }
                $paths[$uri][strtolower($method)] = $op;
            }
        }
        $document = ['openapi' => '3.0.3', 'info' => ['title' => 'PulseAPI', 'version' => '1.0.0', 'description' => 'Versioned monitoring API. JSON envelopes use data; failures use message and errors. Dashboard sessions use Sanctum cookies and CSRF protection. API keys use X-API-Key, scoped read/write, with no account/admin/key management access. Bearer-token login and registration remain available to programmatic clients.'], 'servers' => [['url' => 'http://localhost:8000'], ['url' => 'http://localhost:8080']], 'paths' => $paths, 'components' => ['securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer'], 'apiKey' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'], 'sessionCookie' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => config('session.cookie'), 'description' => 'Sanctum dashboard session cookie. Obtain the CSRF cookie from /sanctum/csrf-cookie for state-changing requests.'], 'csrfToken' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-XSRF-TOKEN']], 'schemas' => $schemas]];
        $path = base_path($this->option('path'));
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        $this->info('Exported '.count($paths).' paths.');

        return self::SUCCESS;
    }
}
