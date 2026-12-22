<?php

namespace App\Support;

use App\Models\BankTransaction;
use App\Models\CreditNote;
use App\Models\Deposit;
use App\Models\DepositRule;
use App\Models\DiscountRule;
use App\Models\FeeItem;
use App\Models\Invoice;
use App\Models\MarketingCampaign;
use App\Models\Payment;
use App\Models\ReenrolmentCycle;
use App\Models\Sis\FeeSnapshot;
use App\Models\Sis\FeeVerification;

/**
 * A school's currency is locked once any amount is stored in it. Every query relies on the school scope,
 * so call this with the school set as the tenant.
 */
class MoneyLock
{
    public static function hasMoneyRows(): bool
    {
        return Invoice::exists()
            || Payment::exists()
            || Deposit::exists()
            || DepositRule::exists()
            || CreditNote::exists()
            || BankTransaction::exists()
            || DiscountRule::exists()
            || FeeSnapshot::exists()
            || FeeItem::where('amount_minor', '>', 0)->exists()
            || FeeVerification::where('amount_minor', '>', 0)->exists()
            || ReenrolmentCycle::where('deposit_minor', '>', 0)->exists()
            || MarketingCampaign::where('spend_minor', '>', 0)->exists();
    }
}
