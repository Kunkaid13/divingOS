<?php

declare(strict_types=1);

namespace DivingOS\Core\Http;

final class Response
{
    private function __construct(
        private int $status,
        private array $headers,
        private string $body,
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'application/json'], (string) json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self($status, ['Location' => $url], '');
    }

    public static function view(string $view, array $data = [], ?string $layout = 'layouts/app', int $status = 200): self
    {
        return self::html(View::render($view, $data, $layout), $status);
    }

    /** Binary body (media streaming) — $inline=true renders in-browser, false forces a download. */
    public static function file(string $contents, string $mimeType, string $filename, bool $inline = true): self
    {
        $disposition = ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $filename) . '"';

        return new self(200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) strlen($contents),
            'Cache-Control' => 'private, max-age=3600',
        ], $contents);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        echo $this->body;
    }
}
