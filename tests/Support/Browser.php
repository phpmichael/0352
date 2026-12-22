<?php

declare(strict_types=1);

namespace ShopTests\Support;

use CurlHandle;
use CURLFile;
use RuntimeException;

/** A small HTTP client that keeps cookies and follows redirects within the test site. */
final class Browser
{
    private CurlHandle $curl;

    public function __construct(private readonly string $baseUrl)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_COOKIEFILE     => '', // keep cookies in memory
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => 'shop-tests',
            CURLOPT_TIMEOUT        => 60,
        ]);
    }

    public function get(string $path, array $headers = []): Response
    {
        return $this->send($path, null, $headers);
    }

    /** Fields are sent as a form; a CURLFile among them makes it a file upload. */
    public function post(string $path, array $fields, array $headers = []): Response
    {
        $hasFile = array_filter($fields, static fn ($value) => $value instanceof CURLFile);

        return $this->send($path, $hasFile ? $fields : http_build_query($fields), $headers);
    }

    private function send(string $path, array|string|null $body, array $headers): Response
    {
        $url = $this->baseUrl . ltrim($path, '/');

        for ($redirects = 0; $redirects < 5; $redirects++) {
            curl_setopt($this->curl, CURLOPT_URL, $url);
            curl_setopt($this->curl, CURLOPT_HTTPHEADER, [...$headers, 'Expect:']);
            if ($body === null) {
                curl_setopt($this->curl, CURLOPT_HTTPGET, true);
            } else {
                curl_setopt($this->curl, CURLOPT_POSTFIELDS, $body);
            }

            $content = curl_exec($this->curl);
            if ($content === false) {
                throw new RuntimeException("Request for $url failed: " . curl_error($this->curl));
            }

            $status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
            $next   = curl_getinfo($this->curl, CURLINFO_REDIRECT_URL);

            // Stop at anything that would leave the test site.
            if (!$next || !str_starts_with($next, $this->baseUrl)) {
                return new Response($status, $content, substr($url, strlen($this->baseUrl)), (string) $next);
            }
            $url  = $next;
            $body = null;
        }

        throw new RuntimeException("Too many redirects for $path");
    }
}
