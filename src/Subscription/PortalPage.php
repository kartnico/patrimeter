<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** Page of the customer portal to open first; the values are the flows of Stripe (none for its home page: invoices). */
enum PortalPage: string
{
    case Home = '';
    case Card = 'payment_method_update';
    case Cancel = 'subscription_cancel';
}
