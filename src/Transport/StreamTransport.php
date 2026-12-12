<?php

namespace LeonardoDev\Monitoring\Transport;

/**
 * Default transport based on PHP streams (`file_get_contents` +
 * `stream_context_create`), without depending on the `curl` extension.
 */
class StreamTransport implements Transport
{
    /** @var int */
    private $timeoutSeconds;

    public function __construct(int $timeoutSeconds = 2)
    {
        $this->timeoutSeconds = $timeoutSeconds;
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string}|null
     */
    public function send(string $url, string $body, array $headers): ?array
    {
        $headerLines = '';
        foreach ($headers as $name => $value) {
            $headerLines .= "{$name}: {$value}\r\n";
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $headerLines,
                'content' => $body,
                'timeout' => $this->timeoutSeconds,
                // Allows reading the status even on 4xx/5xx responses
                // instead of fopen() returning false.
                'ignore_errors' => true,
            ],
        ]);

        // fopen() + stream_get_meta_data() instead of file_get_contents() +
        // $http_response_header: that variable is deprecated in PHP 8.5, and this works
        // the same on every version.
        $handle = @fopen($url, 'r', false, $context);

        if ($handle === false) {
            return null;
        }

        $meta = stream_get_meta_data($handle);
        $response = stream_get_contents($handle);
        fclose($handle);

        return [
            'status' => $this->parseStatus(isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : []),
            'body' => $response === false ? '' : $response,
        ];
    }

    /**
     * @param string[] $responseHeaders
     */
    private function parseStatus(array $responseHeaders): int
    {
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return 0;
    }
}
