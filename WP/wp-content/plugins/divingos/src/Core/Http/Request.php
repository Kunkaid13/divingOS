<?php

declare(strict_types=1);

namespace DivingOS\Core\Http;

/**
 * Thin wrapper over the superglobals for the current request. `user` and
 * `accountId` are populated once by DivingOS\Core\Auth\AuthContext during
 * bootstrap, before routing — every controller/middleware reads them from
 * here rather than touching $_SESSION directly.
 */
final class Request
{
    public array $params = [];
    public ?array $user = null;
    public ?int $accountId = null;

    private function __construct(
        public string $method,
        public string $path,
        private array $query,
        private array $body,
        private array $headers,
    ) {
    }

    /**
     * $basePath is the front controller's own directory (e.g. "/divingOS/public"
     * when there's no vhost pointing straight at public/) — stripped so route
     * patterns can stay clean root-relative strings like "/login" regardless
     * of where the app is actually mounted. See app_url()/e() in helpers.php,
     * which every view/controller uses to build links back with the prefix.
     */
    public static function capture(string $basePath = ''): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

        $basePath = rtrim($basePath, '/');
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        if ($path === '') {
            $path = '/';
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($key, 5)));
                $headers[$name] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }

        $body = $_POST;
        $contentType = $headers['content-type'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        return new self($method, $path, $_GET, $body, $headers);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function header(string $key): ?string
    {
        return $this->headers[strtolower($key)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization');
        if ($auth !== null && preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return $m[1];
        }

        return null;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function isAuthenticated(): bool
    {
        return $this->user !== null;
    }

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Normalizes $_FILES[$key] into a flat list of
     * ['name','type','tmp_name','error','size'] entries, whether the form
     * field was a single <input type="file"> or a multi <input ... []>.
     * Uploads always arrive as multipart/form-data, never touching the
     * JSON/urlencoded body parsing above.
     *
     * @return array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}>
     */
    public function files(string $key): array
    {
        if (!isset($_FILES[$key])) {
            return [];
        }

        $field = $_FILES[$key];

        if (!is_array($field['name'])) {
            return $field['error'] === UPLOAD_ERR_NO_FILE ? [] : [$field];
        }

        $files = [];
        foreach (array_keys($field['name']) as $i) {
            if ($field['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $files[] = [
                'name' => $field['name'][$i],
                'type' => $field['type'][$i],
                'tmp_name' => $field['tmp_name'][$i],
                'error' => $field['error'][$i],
                'size' => $field['size'][$i],
            ];
        }

        return $files;
    }
}
