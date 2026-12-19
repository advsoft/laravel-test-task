<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\TradeLedgerConfig;
use Illuminate\View\View;

final class PortalController extends Controller
{
    public function __invoke(TradeLedgerConfig $config): View
    {
        return view('portal', [
            'widgetPerPage' => $config->positionsWidgetPerPage(),
            'pollIntervalMs' => $config->positionsPollIntervalMs(),
            'reverbKey' => $config->reverbAppKey(),
            'reverbHost' => $config->reverbPublicHost(),
            'reverbPort' => $config->reverbPublicPort(),
            'reverbScheme' => $config->reverbPublicScheme(),
        ]);
    }
}
