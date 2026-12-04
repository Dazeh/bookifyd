<?php

namespace App\Console\Commands;

use App\Services\BillingService;
use App\Services\StripeService;
use Illuminate\Console\Command;

/** Back-fill platform income from Stripe: invoices paid before the invoice.paid webhook was set up. */
class ImportInvoices extends Command
{
    protected $signature = 'billing:import-invoices';

    protected $description = 'Record paid shop subscription invoices from Stripe (safe to run more than once)';

    public function handle(BillingService $billing, StripeService $stripe): int
    {
        if (! $billing->enabled()) {
            $this->warn('Billing is not set up.');

            return self::SUCCESS;
        }

        $count = 0;
        foreach ($stripe->client()->invoices->all(['status' => 'paid', 'limit' => 100])->autoPagingIterator() as $invoice) {
            if ($billing->recordInvoice($invoice)) {
                $count++;
            }
        }

        $this->info("Recorded $count paid invoice(s).");

        return self::SUCCESS;
    }
}
