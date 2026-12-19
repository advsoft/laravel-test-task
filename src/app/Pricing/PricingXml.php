<?php

declare(strict_types=1);

namespace App\Pricing;

final class PricingXml
{
    public const string SOAP_ENVELOPE_NS = 'http://schemas.xmlsoap.org/soap/envelope/';

    public const string PRICING_NS = 'urn:legacy-pricing:v1';

    public const string SOAP_ACTION = 'urn:legacy-pricing:v1/GetQuotes';

    public const string CONTENT_TYPE = 'text/xml; charset=utf-8';

    public const string SUCCESS_FIXTURE = 'fixtures/pricing/get-quotes-success.xml';

    public const string FAULT_FIXTURE = 'fixtures/pricing/get-quotes-fault.xml';

    public const string FAKE_PATH = '/_fake/legacy-pricing';
}
