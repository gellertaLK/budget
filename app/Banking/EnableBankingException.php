<?php

namespace App\Banking;

use RuntimeException;

/**
 * Raised for any failed Enable Banking call.
 *
 * Non-2xx responses carry the HTTP status and the API's `error` code. A connection failure or
 * timeout that survives the retries is reported with httpStatus 0 and no error code. The
 * message never contains the response body, because it may hold bank data.
 */
final class EnableBankingException extends RuntimeException
{
    private const SESSION_GONE_CODES = [
        'EXPIRED_SESSION',
        'CLOSED_SESSION',
        'REVOKED_SESSION',
        'SESSION_DOES_NOT_EXIST',
        'WRONG_SESSION_STATUS',
    ];

    /** Error codes after which asking for a shorter history window may succeed. */
    private const SHORTER_WINDOW_CODES = [
        'WRONG_TRANSACTIONS_PERIOD',
        'PAGINATION_LIMIT',
    ];

    public function __construct(
        public readonly int $httpStatus,
        public readonly ?string $errorCode,
        string $message = '',
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function isSessionGone(): bool
    {
        return in_array($this->errorCode, self::SESSION_GONE_CODES, true);
    }

    public function isShorterWindowRetryable(): bool
    {
        return in_array($this->errorCode, self::SHORTER_WINDOW_CODES, true);
    }
}
