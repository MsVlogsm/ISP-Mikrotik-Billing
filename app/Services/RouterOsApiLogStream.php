<?php

namespace App\Services;

use RuntimeException;

class RouterOsApiLogStream
{
    private string $buffer = '';

    private array $sentence = [];

    /**
     * Read complete RouterOS API sentences without blocking while the listener is idle.
     *
     * @param  resource  $socket
     * @param  callable|null  $shouldStop
     * @return array<int, array<int, string>>
     */
    public function readSentences($socket, int $waitSeconds = 1, ?callable $shouldStop = null): array
    {
        $read = [$socket];
        $write = null;
        $except = null;
        $ready = @stream_select($read, $write, $except, $waitSeconds);

        if ($ready === false) {
            if ($shouldStop !== null && $shouldStop()) {
                return [];
            }

            throw new RuntimeException('RouterOS API listener socket selection failed.');
        }

        if ($ready === 0) {
            return [];
        }

        $chunk = fread($socket, 8192);
        if ($chunk === false || ($chunk === '' && feof($socket))) {
            throw new RuntimeException('RouterOS API listener connection closed.');
        }

        if ($chunk === '') {
            return [];
        }

        $this->buffer .= $chunk;

        return $this->extractSentences();
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function extractSentences(): array
    {
        $sentences = [];

        while ($this->buffer !== '') {
            $decoded = $this->decodeWordLength($this->buffer);
            if ($decoded === null) {
                break;
            }

            [$length, $prefixLength] = $decoded;
            if (strlen($this->buffer) < $prefixLength + $length) {
                break;
            }

            $word = substr($this->buffer, $prefixLength, $length);
            $this->buffer = substr($this->buffer, $prefixLength + $length);

            if ($length === 0) {
                $sentences[] = $this->sentence;
                $this->sentence = [];

                continue;
            }

            $this->sentence[] = $word;
        }

        return $sentences;
    }

    /**
     * @return array{0:int,1:int}|null
     */
    private function decodeWordLength(string $buffer): ?array
    {
        $available = strlen($buffer);
        if ($available === 0) {
            return null;
        }

        $first = ord($buffer[0]);

        if (($first & 0x80) === 0) {
            return [$first, 1];
        }

        if (($first & 0xC0) === 0x80) {
            if ($available < 2) {
                return null;
            }

            return [(($first & 0x3F) << 8) | ord($buffer[1]), 2];
        }

        if (($first & 0xE0) === 0xC0) {
            if ($available < 3) {
                return null;
            }

            return [(($first & 0x1F) << 16) | (ord($buffer[1]) << 8) | ord($buffer[2]), 3];
        }

        if (($first & 0xF0) === 0xE0) {
            if ($available < 4) {
                return null;
            }

            return [
                (($first & 0x0F) << 24)
                    | (ord($buffer[1]) << 16)
                    | (ord($buffer[2]) << 8)
                    | ord($buffer[3]),
                4,
            ];
        }

        if (($first & 0xF8) === 0xF0) {
            if ($available < 5) {
                return null;
            }

            return [
                (($first & 0x07) << 32)
                    | (ord($buffer[1]) << 24)
                    | (ord($buffer[2]) << 16)
                    | (ord($buffer[3]) << 8)
                    | ord($buffer[4]),
                5,
            ];
        }

        throw new RuntimeException('Unsupported RouterOS API control byte received.');
    }

    public function parseLogEntry(array $sentence): ?array
    {
        if (($sentence[0] ?? null) === '!trap') {
            $details = $this->parseAttributes(array_slice($sentence, 1));
            throw new RuntimeException('RouterOS log listener rejected: '.($details['message'] ?? 'API trap'));
        }

        if (($sentence[0] ?? null) === '!fatal') {
            throw new RuntimeException('RouterOS API listener closed with a fatal response.');
        }

        if (($sentence[0] ?? null) === '!done') {
            throw new RuntimeException('RouterOS log listener ended unexpectedly.');
        }

        if (($sentence[0] ?? null) !== '!re') {
            return null;
        }

        return $this->parseAttributes(array_slice($sentence, 1));
    }

    private function parseAttributes(array $words): array
    {
        $attributes = [];

        foreach ($words as $word) {
            if (preg_match('/^=([^=]+)=(.*)$/s', $word, $match)) {
                $attributes[$match[1]] = $match[2];
            }
        }

        return $attributes;
    }
}

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]