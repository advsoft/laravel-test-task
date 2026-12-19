<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\TradingAccount;
use App\Support\TradeLedgerConfig;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SummaryRequest extends FormRequest
{
    private const string DATE_FORMAT = 'Y-m-d';

    public function authorize(): bool
    {
        $account = $this->route('account');

        if (! $account instanceof TradingAccount) {
            throw new NotFoundHttpException;
        }

        Gate::authorize('view', $account);

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:'.self::DATE_FORMAT],
            'to' => ['sometimes', 'nullable', 'date_format:'.self::DATE_FORMAT],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('from') || $validator->errors()->has('to')) {
                    return;
                }

                $to = $this->inputDateOrDefault(
                    'to',
                    $validator,
                    CarbonImmutable::now('UTC')->startOfDay()->addDay(),
                );

                if ($to === null) {
                    return;
                }

                $from = $this->inputDateOrDefault(
                    'from',
                    $validator,
                    $to->subDays(app(TradeLedgerConfig::class)->summaryDefaultDays()),
                );

                if ($from === null) {
                    return;
                }

                $maxDays = app(TradeLedgerConfig::class)->summaryMaxDays();

                if (! $to->greaterThan($from)) {
                    $validator->errors()->add('to', 'The to date must be after from.');
                }

                if ($from->addDays($maxDays)->lessThan($to)) {
                    $validator->errors()->add('to', 'The date range may not exceed '.$maxDays.' days.');
                }
            },
        ];
    }

    public function from(): CarbonImmutable
    {
        return $this->resolvedRange()[0];
    }

    public function to(): CarbonImmutable
    {
        return $this->resolvedRange()[1];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolvedRange(): array
    {
        $to = $this->parsedValidatedDate('to') ?? CarbonImmutable::now('UTC')->startOfDay()->addDay();
        $from = $this->parsedValidatedDate('from') ?? $to->subDays(app(TradeLedgerConfig::class)->summaryDefaultDays());

        return [$from, $to];
    }

    private function parsedValidatedDate(string $key): ?CarbonImmutable
    {
        $value = $this->validated($key);

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new LogicException("Validated {$key} must be a date string.");
        }

        $parsed = $this->parseDate($value);

        if ($parsed === null) {
            throw new LogicException("Validated {$key} must match ".self::DATE_FORMAT.'.');
        }

        return $parsed;
    }

    private function inputDateOrDefault(string $key, Validator $validator, CarbonImmutable $default): ?CarbonImmutable
    {
        $value = $this->input($key);

        if ($value === null || $value === '') {
            return $default;
        }

        if (! is_string($value)) {
            $validator->errors()->add($key, 'The '.$key.' must be a date in '.self::DATE_FORMAT.'.');

            return null;
        }

        $parsed = $this->parseDate($value);

        if ($parsed === null) {
            $validator->errors()->add($key, 'The '.$key.' must be a date in '.self::DATE_FORMAT.'.');

            return null;
        }

        return $parsed;
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!'.self::DATE_FORMAT, $value, 'UTC');
        } catch (InvalidFormatException) {
            return null;
        }

        if (! $parsed instanceof CarbonImmutable || $parsed->format(self::DATE_FORMAT) !== $value) {
            return null;
        }

        return $parsed->startOfDay();
    }
}
