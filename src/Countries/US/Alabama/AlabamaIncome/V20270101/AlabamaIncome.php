<?php

namespace Appleton\Taxes\Countries\US\Alabama\AlabamaIncome\V20270101;

use Appleton\Taxes\Countries\US\Alabama\AlabamaIncome\V20230101\AlabamaIncome as AlabamaIncome2023;
use Illuminate\Database\Eloquent\Collection;

// The temporary overtime exclusion expired June 30, 2025. Use taxable wages,
// including overtime, prospectively and leave previous payrolls reproducible.
// https://www.revenue.alabama.gov/notice-overtime-exemption-ends-june-30-2025/
class AlabamaIncome extends AlabamaIncome2023
{
    // Alabama withholding booklet, pp. 7–8. The lower tiers include both limits.
    // https://www.revenue.alabama.gov/wp-content/uploads/2026/01/whbooklet_0126.pdf
    public const DEPENDENT_EXEMPTION_BRACKETS = [
        [0, 1000],
        [50000.01, 500],
        [100000.01, 300],
    ];

    public function getAnnualGross(): float
    {
        // determineEarnings already separated supplemental wages.
        return $this->payroll->getEarnings() * $this->payroll->pay_periods;
    }

    public function getStandardDeduction(): int
    {
        // ALDOR 810-3-71-.02(1)(b)3 permits nearest-dollar GI for this lookup.
        // This draft uses half-up at ties. Keep actual wages and dependent tiers in cents.
        // https://admincode.alaleg.gov/api/chapter/810-3-71#page=4
        $schedule = static::STANDARD_DEDUCTIONS[$this->tax_information->getFilingStatus()];
        $annualCents = (int) round($this->getAnnualGross() * 100);
        $lookup = intdiv(max(0, $annualCents) + 50, 100);
        $firstStep = (int) ceil($schedule['base']);
        $steps = $lookup < $firstStep ? 0 : 1 + intdiv($lookup - $firstStep, $schedule['modifier']['per']);

        return max($schedule['floor'], $schedule['amount'] - $steps * $schedule['modifier']['amount']);
    }

    protected function getDependentExemption(): float
    {
        if (!$this->tax_information->hasDependents()) {
            return 0.0;
        }

        // Compare annual ordinary pay in cents after any pretax subtraction.
        $bracket = $this->getTaxBracket(round($this->getAnnualGross(), 2), static::DEPENDENT_EXEMPTION_BRACKETS);

        return $bracket[1] * $this->tax_information->getDependents();
    }

    public function compute(Collection $tax_areas): float
    {
        if ($this->isUserClaimingExemption()) {
            return 0.0;
        }

        $annual = $this->getTaxAmountFromTaxBrackets($this->getAdjustedEarnings(), $this->getTaxBrackets());

        // Cent wages and whole-percent rates give hundredths of a cent.
        // Keep that precision so an exact half-cent survives proration.
        $periods = $this->payroll->pay_periods;
        $extra = $this->getSupplementalIncomeTax() + $this->getAdditionalWithholding();
        $scaled = round(($annual + $extra * $periods) * 10000);
        $cents = round($scaled / (100 * $periods));

        return $this->recordRoundedTax($cents / 100);
    }
}
