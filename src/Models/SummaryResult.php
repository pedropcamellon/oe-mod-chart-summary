<?php

/**
 * Typed result of summary generation or retrieval.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Models;

class SummaryResult
{
    private bool $success;
    private ?string $summary;
    private ?string $message;
    private ?string $generatedAt;
    private bool $cached;

    private function __construct(
        bool $success,
        ?string $summary,
        ?string $message,
        ?string $generatedAt,
        bool $cached
    ) {
        $this->success = $success;
        $this->summary = $summary;
        $this->message = $message;
        $this->generatedAt = $generatedAt;
        $this->cached = $cached;
    }

    public static function success(string $summary, ?string $generatedAt = null, bool $cached = false): self
    {
        return new self(true, $summary, null, $generatedAt, $cached);
    }

    public static function failure(string $message): self
    {
        return new self(false, null, $message, null, false);
    }

    public function isSuccessful(): bool
    {
        return $this->success;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getGeneratedAt(): ?string
    {
        return $this->generatedAt;
    }

    public function isCached(): bool
    {
        return $this->cached;
    }

    /**
     * Keep the existing API keys and omit fields that were not present in the
     * corresponding legacy array result.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = ['success' => $this->success];
        if ($this->summary !== null) {
            $result['summary'] = $this->summary;
        }
        if ($this->message !== null) {
            $result['message'] = $this->message;
        }
        if ($this->success) {
            $result['timestamp'] = $this->generatedAt ?? date('Y-m-d H:i:s');
        }
        if ($this->cached) {
            $result['cached'] = true;
        }
        return $result;
    }
}
