<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

/**
 * What differs between the three entry paths (docs/06); everything after intake (quote, acceptance, shipment,
 * lifecycle) is shared. A strategy answers only: is this path open, and which request-type service carries its root form.
 */
interface IntakeStrategy
{
    public function path(): string;

    /** Open for new requests today? (config portak_shipments.enabled_paths AND the strategy's own readiness) */
    public function isAvailable(): bool;

    /** Key of the request-type service whose form is the request's root form. */
    public function rootServiceKey(): string;

    /** Extra path-specific rule on the selected fulfilment service keys; throw a ValidationException to refuse. @param list<string> $serviceKeys */
    public function assertSelection(array $serviceKeys): void;

    /** Does the customer have to select at least one fulfilment service? (false when services are derived, Path 1) */
    public function requiresServiceSelection(): bool;

    /** Path-specific gate before a quote may be ISSUED (B/L verified, partner price adopted). Throws ApiDomainException. */
    public function assertQuotable(object $request, object $quote): void;
}
