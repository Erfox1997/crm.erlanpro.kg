<?php

namespace App\Services\WappiErfox;

use App\Models\CompanyIntegration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class WappiErfoxApiClient
{
    public function baseUrl(): string
    {
        return rtrim((string) config('services.wappi_erfox.base_url', 'https://wappi.erfox.kg'), '/');
    }

    /**
     * @param  array<string, scalar|null>  $query
     */
    public function get(CompanyIntegration $integration, string $path, array $query = []): Response
    {
        return $this->request($integration)
            ->withQueryParameters($query)
            ->get($this->url($path));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function postJson(CompanyIntegration $integration, string $path, array $body = []): Response
    {
        return $this->request($integration)
            ->post($this->url($path), $body);
    }

    /**
     * @param  array<string, scalar|null>  $query
     */
    public function getFile(CompanyIntegration $integration, string $path, array $query = []): Response
    {
        return $this->request($integration)
            ->timeout(60)
            ->withQueryParameters($query)
            ->get($this->url($path));
    }

    /**
     * @param  array<string, scalar|null>  $fields
     */
    public function postFile(
        CompanyIntegration $integration,
        string $path,
        array $fields,
        string $filePath,
        string $fileName,
        ?string $mimeType = null,
    ): Response {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new \RuntimeException(__('Не удалось прочитать файл.'));
        }

        $headers = [];
        if (is_string($mimeType) && trim($mimeType) !== '') {
            $headers['Content-Type'] = trim($mimeType);
        }

        try {
            return $this->request($integration)
                ->timeout(60)
                ->attach('file', $handle, $fileName, $headers)
                ->post($this->url($path), $fields);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    public function errorMessage(Response $response, string $fallback): string
    {
        $message = trim((string) ($response->json('message') ?? ''));

        return $message !== '' ? $message : $fallback;
    }

    protected function request(CompanyIntegration $integration): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout(3)
            ->timeout((int) config('services.wappi_erfox.timeout', 20))
            ->withToken(trim((string) $integration->api_token));
    }

    protected function url(string $path): string
    {
        return $this->baseUrl().'/'.ltrim($path, '/');
    }
}
