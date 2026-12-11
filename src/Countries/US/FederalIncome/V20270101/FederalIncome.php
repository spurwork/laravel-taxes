<?php

namespace Appleton\Taxes\Countries\US\FederalIncome\V20270101;

use Appleton\Taxes\Countries\US\FederalIncome\FederalIncome as BaseFederalIncome;
use Illuminate\Database\Eloquent\Collection;

class FederalIncome extends BaseFederalIncome
{
    // 2027 IRS Publication 15-T, Worksheet 1A (p. 10) and the annual schedules (p. 12).
    // https://www.irs.gov/pub/irs-prior/p15t--2027.pdf
    public const SUPPLEMENTAL_TAX_RATE = 0;
    public const CREDIT_STEP_2_MARRIED = 12900;
    public const CREDIT_STEP_2_NOT_MARRIED = 8600;
    public const CREDIT_VERSION_PRIOR_2020 = 4300;

    public const BRACKETS_MARRIED = [
        [0, 0, 0],
        [20300, 0.1, 0],
        [45900, 0.12, 2560],
        [124350, 0.22, 11974],
        [238550, 0.24, 37098],
        [436950, 0.32, 84714],
        [549400, 0.35, 120698],
        [813950, 0.37, 213290.5],
    ];

    public const BRACKETS_MARRIED_STEP_2 = [
        [0, 0, 0],
        [16600, 0.1, 0],
        [29400, 0.12, 1280],
        [68625, 0.22, 5987],
        [125725, 0.24, 18549],
        [224925, 0.32, 42357],
        [281150, 0.35, 60349],
        [413425, 0.37, 106645.25],
    ];

    public const BRACKETS_SINGLE = [
        [0, 0, 0],
        [8000, 0.1, 0],
        [20800, 0.12, 1280],
        [60025, 0.22, 5987],
        [117125, 0.24, 18549],
        [216325, 0.32, 42357],
        [272550, 0.35, 60349],
        [669375, 0.37, 199237.75],
    ];

    public const BRACKETS_SINGLE_STEP_2 = [
        [0, 0, 0],
        [8300, 0.1, 0],
        [14700, 0.12, 640],
        [34313, 0.22, 2993.5],
        [62863, 0.24, 9274.5],
        [112463, 0.32, 21178.5],
        [140575, 0.35, 30174.5],
        [338988, 0.37, 99618.88],
    ];

    public const BRACKETS_HEAD_OF_HOUSEHOLD = [
        [0, 0, 0],
        [16325, 0.1, 0],
        [34575, 0.12, 1825],
        [85975, 0.22, 7993],
        [125425, 0.24, 16672],
        [224625, 0.32, 40480],
        [280875, 0.35, 58480],
        [677675, 0.37, 197360],
    ];

    public const BRACKETS_HEAD_OF_HOUSEHOLD_STEP_2 = [
        [0, 0, 0],
        [12463, 0.1, 0],
        [21588, 0.12, 912.5],
        [47288, 0.22, 3996.5],
        [67013, 0.24, 8336],
        [116613, 0.32, 20240],
        [144738, 0.35, 29240],
        [343138, 0.37, 98680],
    ];

    public function compute(Collection $tax_areas): float
    {
        if ($this->isUserClaimingExemption()) {
            return 0.0;
        }

        $annualTax = $this->bracketAmount($this->adjustedAnnualWages(), $this->bracket());
        $annualCredit = $this->tax_information->is2020Version()
            ? max(0, $this->tax_information->getDependentsDeductionAmount())
            : 0;
        $perPeriod = max(0, $annualTax - $annualCredit) / $this->payroll->pay_periods;
        $amount = round($perPeriod + $this->tax_information->getExtraWithholding(), 2);
        $this->tax_total = $this->payroll->withholdTax($amount);

        return $this->tax_total;
    }
}
