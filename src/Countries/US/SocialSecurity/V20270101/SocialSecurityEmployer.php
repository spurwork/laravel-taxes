<?php

namespace Appleton\Taxes\Countries\US\SocialSecurity\V20270101;

use Appleton\Taxes\Countries\US\SocialSecurity\SocialSecurityEmployer as BaseSocialSecurityEmployer;
use Illuminate\Database\Eloquent\Collection;

class SocialSecurityEmployer extends BaseSocialSecurityEmployer
{
    public const TAX_RATE = SocialSecurity::TAX_RATE;
    public const WAGE_BASE = SocialSecurity::WAGE_BASE;

    public function compute(Collection $tax_areas): float
    {
        return $this->recordRoundedTax(min($this->payroll->getEarnings(), $this->getEarnings()) * self::TAX_RATE);
    }
}
