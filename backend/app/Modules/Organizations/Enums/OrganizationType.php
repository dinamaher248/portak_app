<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Enums;

/** Confirmed organisation types only. storage_partner is intentionally absent until O34. */
enum OrganizationType: string
{
    case ChinaPartner = 'china_partner';
    case TransportCompany = 'transport_company';
    case CustomsOffice = 'customs_office';
}
