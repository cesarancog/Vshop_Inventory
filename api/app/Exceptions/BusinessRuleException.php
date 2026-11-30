<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request that is well formed but breaks a business rule
 * (insufficient stock, unauthorized discount, ...). Rendered as HTTP 422.
 */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, private readonly ?string $field = null, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        $body = ['message' => $this->getMessage()];

        if ($this->field !== null) {
            $body['errors'] = [$this->field => [$this->getMessage()]];
        }

        return response()->json($body, $this->status);
    }

    /** Expected user errors are not logged as application failures. */
    public function report(): bool
    {
        return true;
    }
}
