<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OperationTokenService
{
    private const SESSION_KEY = 'operation_tokens';

    // Resolve per request through the container; do not register as a singleton.
    public function __construct(private readonly Request $request) {}

    public function issue(string $operation, string $uuid, ?string $source = null, ?int $slot = null): string
    {
        if (! Str::isUuid($uuid) || ! $this->validContext($operation, $source, $slot)) {
            throw new InvalidArgumentException('Invalid operation token context.');
        }

        $now = now()->getTimestamp();
        $entries = array_filter($this->entries(), fn ($entry) => $this->validEntry($entry, $now)
            && $now < $entry['issued_at'] + config('bottles.operation_token_ttl_seconds'));

        foreach ($entries as $token => $entry) {
            if ($entry['operation'] === $operation && $entry['uuid'] === $uuid
                && $entry['source'] === $source && $entry['slot'] === $slot) {
                $this->request->session()->put(self::SESSION_KEY, $entries);

                return $token;
            }
        }

        do {
            $token = bin2hex(random_bytes(32));
        } while (isset($entries[$token]));

        $entries[$token] = ['operation' => $operation, 'uuid' => $uuid, 'source' => $source, 'slot' => $slot, 'issued_at' => $now];
        $this->request->session()->put(self::SESSION_KEY, $entries);

        return $token;
    }

    public function resolve(string $operation, string $token): array
    {
        $entry = $this->findEntry($operation, $token);

        if (now()->getTimestamp() >= $entry['issued_at'] + config('bottles.operation_token_ttl_seconds')) {
            throw $this->denied();
        }

        return ['uuid' => $entry['uuid'], 'source' => $entry['source'], 'slot' => $entry['slot'], 'issued_at' => $entry['issued_at']];
    }

    public function consume(string $operation, string $token): void
    {
        // The caller resolves before its DB transaction, then consumes after commit.
        // Do not reject a successful operation just because the TTL elapsed during it.
        $this->findEntry($operation, $token);
        $entries = $this->entries();
        unset($entries[$token]);
        $this->request->session()->put(self::SESSION_KEY, $entries);
    }

    private function findEntry(string $operation, string $token): array
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw $this->denied();
        }

        $entry = $this->entries()[$token] ?? null;

        if (! $this->validEntry($entry, now()->getTimestamp()) || $entry['operation'] !== $operation) {
            throw $this->denied();
        }

        return $entry;
    }

    private function entries(): array
    {
        $entries = $this->request->session()->get(self::SESSION_KEY, []);

        return is_array($entries) ? $entries : [];
    }

    private function validEntry(mixed $entry, int $now): bool
    {
        return is_array($entry)
            && is_string($entry['operation'] ?? null)
            && is_string($entry['uuid'] ?? null) && Str::isUuid($entry['uuid'])
            && array_key_exists('source', $entry) && ($entry['source'] === null || is_string($entry['source']))
            && array_key_exists('slot', $entry) && ($entry['slot'] === null || is_int($entry['slot']))
            && is_int($entry['issued_at'] ?? null) && $entry['issued_at'] <= $now
            && $this->validContext($entry['operation'], $entry['source'], $entry['slot']);
    }

    private function validContext(string $operation, ?string $source, ?int $slot): bool
    {
        return match ($operation) {
            'open' => ($source === 'home' && $slot >= 1 && $slot <= 4)
                || ($source === 'pier' && $slot === null),
            'reaction' => $source === null && $slot === null,
            'collect' => $source === 'home' && $slot === null,
            default => false,
        };
    }

    private function denied(): AuthorizationException
    {
        return (new AuthorizationException('Invalid or expired operation token.'))->withStatus(403);
    }
}
