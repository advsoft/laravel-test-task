<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Position;
use App\Models\TradingAccount;
use App\Support\TradeLedgerConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ListPositionsRequest extends FormRequest
{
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
        $maxPerPage = app(TradeLedgerConfig::class)->positionsMaxPerPage();

        return [
            'symbol' => ['sometimes', 'nullable', 'string', 'regex:'.Position::SYMBOL_PATTERN],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.$maxPerPage],
        ];
    }

    public function symbol(): ?string
    {
        $symbol = $this->validated('symbol');

        if ($symbol === null) {
            return null;
        }

        if (! is_string($symbol)) {
            throw new LogicException('Validated symbol must be a string.');
        }

        return $symbol;
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        if ($perPage === null) {
            return app(TradeLedgerConfig::class)->positionsPerPage();
        }

        if (is_int($perPage)) {
            return $perPage;
        }

        if (is_string($perPage) && preg_match('/^\d+$/', $perPage) === 1) {
            return (int) $perPage;
        }

        throw new LogicException('Validated per_page must be an integer.');
    }
}
