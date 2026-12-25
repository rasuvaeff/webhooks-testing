<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Tests\Support;

use Rasuvaeff\Webhooks\NonceStorage;

/**
 * A nonce storage that meets the contract unless it is built with a
 * {@see NonceDefect}.
 */
final class DefectiveNonceStorage implements NonceStorage
{
    /** @var array<string, true> */
    private array $nonces = [];

    public function __construct(
        private readonly ?NonceDefect $defect = null,
    ) {}

    #[\Override]
    public function has(string $nonce): bool
    {
        return match ($this->defect) {
            NonceDefect::HasAlwaysAnswersTrue => true,
            NonceDefect::HasAlwaysAnswersFalse => false,
            NonceDefect::HasMatchesByPrefix => array_filter(array_keys($this->nonces), static fn(string $known): bool => str_starts_with($known, $nonce)) !== [],
            default => isset($this->nonces[$this->key($nonce)]),
        };
    }

    #[\Override]
    public function add(string $nonce): bool
    {
        $key = $this->key($nonce);
        $known = isset($this->nonces[$key]);

        if ($this->defect === NonceDefect::AddForgetsTheOthers) {
            $this->nonces = [];
        }

        if ($this->defect !== NonceDefect::AddDoesNotStore) {
            $this->nonces[$key] = true;
        }

        if ($known && $this->defect === NonceDefect::RefusedAddForgetsTheNonce) {
            unset($this->nonces[$key]);
        }

        return match ($this->defect) {
            NonceDefect::AddAlwaysAnswersTrue => true,
            NonceDefect::AddAlwaysAnswersFalse => false,
            default => !$known,
        };
    }

    private function key(string $nonce): string
    {
        return match ($this->defect) {
            NonceDefect::FoldsCase => strtolower($nonce),
            NonceDefect::IgnoresTrailingSpaces => rtrim($nonce, ' '),
            NonceDefect::IgnoresLeadingSpaces => ltrim($nonce, ' '),
            NonceDefect::FoldsAccents => strtr($nonce, ['ö' => 'o', 'é' => 'e']),
            NonceDefect::CutsAt254 => substr($nonce, 0, 254),
            NonceDefect::CutsAt200 => substr($nonce, 0, 200),
            default => $nonce,
        };
    }
}
