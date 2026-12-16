<?php

namespace Appleton\Taxes\Countries\US\SocialSecurity\V20270101;

use Appleton\Taxes\Countries\US\SocialSecurity\SocialSecurity as BaseSocialSecurity;
use Illuminate\Database\Eloquent\Collection;

class SocialSecurity extends BaseSocialSecurity
{
    public const TAX_RATE = 0.062;
    public const WAGE_BASE = 192300;

    public function compute(Collection $tax_areas): float
    {
        return $this->recordRoundedTax(min($this->payroll->getEarnings(), $this->getEarnings()) * self::TAX_RATE);
    }
}
