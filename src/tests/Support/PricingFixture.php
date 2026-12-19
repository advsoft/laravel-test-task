<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Pricing\PricingXml;
use RuntimeException;

final class PricingFixture
{
    public static function success(): string
    {
        return self::read(PricingXml::SUCCESS_FIXTURE);
    }

    public static function fault(): string
    {
        return self::read(PricingXml::FAULT_FIXTURE);
    }

    private static function read(string $relativePath): string
    {
        $path = resource_path($relativePath);
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Unable to read pricing fixture [{$relativePath}].");
        }

        return $contents;
    }
}
