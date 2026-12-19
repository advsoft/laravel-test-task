<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\PricingFailureReason;
use RuntimeException;
use Throwable;

final class PricingUnavailableException extends RuntimeException
{
    public function __construct(
        private readonly PricingFailureReason $reason,
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function reason(): PricingFailureReason
    {
        return $this->reason;
    }

    public static function fault(string $faultCode, string $faultString): self
    {
        $message = $faultString !== '' ? $faultString : 'SOAP Fault';

        if ($faultCode !== '') {
            $message .= ' ['.$faultCode.']';
        }

        return new self(PricingFailureReason::Fault, $message);
    }

    public static function timeout(?Throwable $previous = null): self
    {
        return new self(PricingFailureReason::Timeout, 'Pricing request timed out.', 0, $previous);
    }

    public static function connection(?Throwable $previous = null): self
    {
        return new self(PricingFailureReason::Connection, 'Pricing service could not be reached.', 0, $previous);
    }

    public static function transport(int $status): self
    {
        return new self(PricingFailureReason::Transport, "Pricing service returned HTTP {$status}.");
    }

    public static function malformed(string $why): self
    {
        return new self(PricingFailureReason::MalformedResponse, $why);
    }

    public static function lockTimeout(?Throwable $previous = null): self
    {
        return new self(
            PricingFailureReason::LockTimeout,
            'Timed out waiting for the quote cache fill lock.',
            0,
            $previous,
        );
    }

    public static function cacheUnavailable(?Throwable $previous = null): self
    {
        return new self(PricingFailureReason::CacheUnavailable, 'Quote cache is unavailable.', 0, $previous);
    }
}
