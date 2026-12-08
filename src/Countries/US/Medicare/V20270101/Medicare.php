<?php

namespace Appleton\Taxes\Countries\US\Medicare\V20270101;

use Appleton\Taxes\Countries\US\Medicare\Medicare as BaseMedicare;
use Illuminate\Database\Eloquent\Collection;

class Medicare extends BaseMedicare
{
    public const TAX_RATE = 0.0145;
    public const ADDITIONAL_TAX_RATE = 0.009;

    // IRS Topic 560 uses employer-paid wages regardless of the employee's filing status.
    public function getAdditionalTaxAmount(): float
    {
        $remaining = max(200000 - $this->payroll->getYtdTaxableWages(BaseMedicare::class), 0);
        return max($this->payroll->getEarnings() - $remaining, 0) * self::ADDITIONAL_TAX_RATE;
    }

    public function compute(Collection $tax_areas)
    {
        $amount = $this->payroll->getEarnings() * self::TAX_RATE + $this->getAdditionalTaxAmount();
        $this->tax_total = $this->payroll->withholdTax($amount);
        return round($this->tax_total, 2);
    }
}
