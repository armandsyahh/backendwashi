<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Pelanggaran aturan bisnis yang pesannya aman ditampilkan ke pengguna. */
class BusinessException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $errorCode = 'business_error',
        private readonly int $status = 422,
        private readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function report(): bool
    {
        return true; // Sudah ditangani; jangan penuhi log error.
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode, ...$this->extra], $this->status);
    }
}
