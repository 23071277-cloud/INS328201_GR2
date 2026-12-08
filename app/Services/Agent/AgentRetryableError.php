<?php

declare(strict_types=1);

namespace App\Services\Agent;

use RuntimeException;

/** Lỗi tạm thời (429/5xx/timeout) có thể thử lại nếu chưa phát nội dung cho người dùng. */
final class AgentRetryableError extends RuntimeException
{
    public function __construct(public readonly RuntimeException $inner, public readonly bool $emitted)
    {
        parent::__construct($inner->getMessage());
    }
}
