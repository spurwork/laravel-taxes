<?php

namespace Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\V20270101;

use Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\NewYorkIncome as BaseNewYorkIncome;
use Illuminate\Database\Eloquent\Collection;

// NYS-50-T-NYS (1/27), Methods 2 and 3.
// Use the weekly tables for weekly checks and the annual schedule otherwise.
class NewYorkIncome extends BaseNewYorkIncome
{
    private const WEEKLY_SINGLE = [
        [0, 0.0380, 0],
        [163, 0.0430, 6.21],
        [225, 0.0505, 8.87],
        [267, 0.0530, 11.00],
        [1551, 0.0580, 79.02],
        [1862, 0.0694, 97.04],
        [2070, 0.0744, 111.52],
        [3032, 0.0630, 183.02],
        [4142, 0.1187, 252.98],
        [5104, 0.0735, 367.13],
    ];

    private const ANNUAL_SINGLE = [
        [0, 0.0380, 0],
        [8500, 0.0430, 323.00],
        [11700, 0.0505, 461.00],
        [13900, 0.0530, 572.00],
        [80650, 0.0580, 4109.00],
        [96800, 0.0694, 5046.00],
        [107650, 0.0744, 5799.00],
        [157650, 0.0630, 9517.00],
        [215400, 0.1187, 13155.00],
        [265400, 0.0735, 19091.00],
    ];

    private const WEEKLY_MARRIED = [
        [0, 0.0380, 0],
        [163, 0.0430, 6.21],
        [225, 0.0505, 8.87],
        [267, 0.0530, 11.00],
        [1551, 0.0580, 79.02],
        [1862, 0.0647, 97.04],
        [2070, 0.0697, 110.54],
        [3032, 0.0792, 177.52],
        [4068, 0.0630, 259.56],
        [6215, 0.1414, 394.83],
        [7177, 0.0735, 530.75],
        [20722, 0.0765, 1526.33],
    ];

    private const ANNUAL_MARRIED = [
        [0, 0.0380, 0],
        [8500, 0.0430, 323.00],
        [11700, 0.0505, 461.00],
        [13900, 0.0530, 572.00],
        [80650, 0.0580, 4109.00],
        [96800, 0.0647, 5046.00],
        [107650, 0.0697, 5748.00],
        [157650, 0.0792, 9231.00],
        [211550, 0.0630, 13497.00],
        [323200, 0.1414, 20531.00],
        [373200, 0.0735, 27599.00],
        [1077550, 0.0765, 79369.00],
    ];

    private function married(): bool
    {
        return (int)$this->tax_information->filing_status === self::FILING_MARRIED;
    }

    public function getTaxBrackets(): array
    {
        if ($this->payroll->pay_periods === 52) {
            return $this->married() ? self::WEEKLY_MARRIED : self::WEEKLY_SINGLE;
        }
        return $this->married() ? self::ANNUAL_MARRIED : self::ANNUAL_SINGLE;
    }

    public function getAdjustedEarnings(): float
    {
        $allowances = $this->tax_information->ny_allowances;
        // Combine regular and supplemental wages for withholding on this payment.
        $gross = $this->payroll->getEarnings();
        if ($this->payroll->pay_periods === 52) {
            return max(0, $gross - ($this->married() ? 152.90 : 142.30) - 19.25 * $allowances);
        }
        return max(0, $gross * $this->payroll->pay_periods - ($this->married() ? 7950 : 7400) - 1000 * $allowances);
    }

    public function getAdditionalWithholding()
    {
        return max(0, $this->tax_information->ny_additional_withholding);
    }

    public function compute(Collection $tax_areas)
    {
        if ($this->isUserClaimingExemption()) {
            return 0.0;
        }

        $periods = $this->payroll->pay_periods;
        $net = $this->getAdjustedEarnings();
        $weekly = $periods === 52;
        $annual = $weekly ? $net * $periods : $net;
        $minimum = $this->married() ? 2155350 : 1077550;
        if ($annual >= $minimum || ($weekly && $net >= ($this->married() ? 41449 : 20722))) {
            $annual = max($annual, $minimum);
            $rate = $annual >= 25000000 ? 0.117 : ($annual >= 5000000 ? 0.111 : 0.1045);
            $amount = $annual * $rate / $periods;
        } else {
            $amount = $this->getTaxAmountFromTaxBrackets($net, $this->getTaxBrackets()) / ($weekly ? 1 : $periods);
        }

        $this->tax_total = $this->payroll->withholdTax(round($amount + $this->getAdditionalWithholding(), 2));
        return round($this->tax_total, 2);
    }
}
