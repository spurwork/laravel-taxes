<?php

namespace Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\V20270101;

use Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\NewYorkIncome as BaseNewYorkIncome;
use Illuminate\Database\Eloquent\Collection;

// NYS-50-T-NYS (1/27), Tables A–C, Methods 2 and 3.
// https://www.tax.ny.gov/forms/publications/2027/wt/nys50-t-nys-127.htm
class NewYorkIncome extends BaseNewYorkIncome
{
    // For the separate supplemental-rate accessor. Combined pay uses the tables once.
    public const SUPPLEMENTAL_TAX_RATE = 0.1170;

    // Periods => [single deduction, married deduction, allowance, single and married top cutoffs].
    // Use the annual schedule for intervals without their own rows.
    private const PARAMETERS = [
        52 => [142.30, 152.90, 19.25, 20722, 41449],
        26 => [284.60, 305.80, 38.50, 41444, 82898],
        24 => [308.35, 331.25, 41.65, 44898, 89806],
        12 => [616.70, 662.50, 83.30, 89796, 179613],
        260 => [28.45, 30.60, 3.85, 4144, 8290],
        1 => [7400.00, 7950.00, 1000.00, 1077550, 2155350],
    ];

    // Each row is [inclusive lower limit, rate on excess, base tax].
    private const SINGLE = [
        52 => [
            [0, 0.0380, 0.00],
            [163, 0.0430, 6.21],
            [225, 0.0505, 8.87],
            [267, 0.0530, 11.00],
            [1551, 0.0580, 79.02],
            [1862, 0.0694, 97.04],
            [2070, 0.0744, 111.52],
            [3032, 0.0630, 183.02],
            [4142, 0.1187, 252.98],
            [5104, 0.0735, 367.13],
        ],
        26 => [
            [0, 0.0380, 0.00],
            [327, 0.0430, 12.42],
            [450, 0.0505, 17.73],
            [535, 0.0530, 22.00],
            [3102, 0.0580, 158.04],
            [3723, 0.0694, 194.08],
            [4140, 0.0744, 223.04],
            [6063, 0.0630, 366.04],
            [8285, 0.1187, 505.96],
            [10208, 0.0735, 734.27],
        ],
        24 => [
            [0, 0.0380, 0.00],
            [354, 0.0430, 13.46],
            [488, 0.0505, 19.21],
            [579, 0.0530, 23.83],
            [3360, 0.0580, 171.21],
            [4033, 0.0694, 210.25],
            [4485, 0.0744, 241.63],
            [6569, 0.0630, 396.54],
            [8975, 0.1187, 548.13],
            [11058, 0.0735, 795.46],
        ],
        12 => [
            [0, 0.0380, 0.00],
            [708, 0.0430, 26.92],
            [975, 0.0505, 38.42],
            [1158, 0.0530, 47.67],
            [6721, 0.0580, 342.42],
            [8067, 0.0694, 420.50],
            [8971, 0.0744, 483.25],
            [13138, 0.0630, 793.08],
            [17950, 0.1187, 1096.25],
            [22117, 0.0735, 1590.92],
        ],
        260 => [
            [0, 0.0380, 0.00],
            [33, 0.0430, 1.24],
            [45, 0.0505, 1.77],
            [53, 0.0530, 2.20],
            [310, 0.0580, 15.80],
            [372, 0.0694, 19.41],
            [414, 0.0744, 22.30],
            [606, 0.0630, 36.60],
            [828, 0.1187, 50.60],
            [1021, 0.0735, 73.43],
        ],
        1 => [
            [0, 0.0380, 0.00],
            [8500, 0.0430, 323.00],
            [11700, 0.0505, 461.00],
            [13900, 0.0530, 572.00],
            [80650, 0.0580, 4109.00],
            [96800, 0.0694, 5046.00],
            [107650, 0.0744, 5799.00],
            [157650, 0.0630, 9517.00],
            [215400, 0.1187, 13155.00],
            [265400, 0.0735, 19091.00],
        ],
    ];

    private const MARRIED = [
        52 => [
            [0, 0.0380, 0.00],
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
        ],
        26 => [
            [0, 0.0380, 0.00],
            [327, 0.0430, 12.42],
            [450, 0.0505, 17.73],
            [535, 0.0530, 22.00],
            [3102, 0.0580, 158.04],
            [3723, 0.0647, 194.08],
            [4140, 0.0697, 221.08],
            [6063, 0.0792, 355.04],
            [8137, 0.0630, 519.12],
            [12431, 0.1414, 789.65],
            [14354, 0.0735, 1061.50],
            [41444, 0.0765, 3052.65],
        ],
        24 => [
            [0, 0.0380, 0.00],
            [354, 0.0430, 13.46],
            [488, 0.0505, 19.21],
            [579, 0.0530, 23.83],
            [3360, 0.0580, 171.21],
            [4033, 0.0647, 210.25],
            [4485, 0.0697, 239.50],
            [6569, 0.0792, 384.63],
            [8815, 0.0630, 562.38],
            [13467, 0.1414, 855.46],
            [15550, 0.0735, 1149.96],
            [44898, 0.0765, 3307.04],
        ],
        12 => [
            [0, 0.0380, 0.00],
            [708, 0.0430, 26.92],
            [975, 0.0505, 38.42],
            [1158, 0.0530, 47.67],
            [6721, 0.0580, 342.42],
            [8067, 0.0647, 420.50],
            [8971, 0.0697, 479.00],
            [13138, 0.0792, 769.25],
            [17629, 0.0630, 1124.75],
            [26933, 0.1414, 1710.92],
            [31100, 0.0735, 2299.92],
            [89796, 0.0765, 6614.08],
        ],
        260 => [
            [0, 0.0380, 0.00],
            [33, 0.0430, 1.24],
            [45, 0.0505, 1.77],
            [53, 0.0530, 2.20],
            [310, 0.0580, 15.80],
            [372, 0.0647, 19.41],
            [414, 0.0697, 22.11],
            [606, 0.0792, 35.50],
            [814, 0.0630, 51.91],
            [1243, 0.1414, 78.97],
            [1435, 0.0735, 106.15],
            [4144, 0.0765, 305.27],
        ],
        1 => [
            [0, 0.0380, 0.00],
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
        ],
    ];

    private function married(): bool
    {
        return (int)$this->tax_information->filing_status === self::FILING_MARRIED;
    }

    private function schedule(): int
    {
        $periods = $this->payroll->pay_periods;
        return isset(self::PARAMETERS[$periods]) ? $periods : 1;
    }

    public function getTaxBrackets(): array
    {
        $schedule = $this->schedule();
        return $this->married() ? self::MARRIED[$schedule] : self::SINGLE[$schedule];
    }

    public function getEarnings(): float
    {
        // WageManager splits a combined payment into two disjoint sets.
        return round($this->payroll->getEarnings() + $this->payroll->getSupplementalEarnings(), 2);
    }

    public function getAdjustedEarnings(): float
    {
        $schedule = $this->schedule();
        [$single, $married, $allowance] = self::PARAMETERS[$schedule];
        $gross = $this->getEarnings() * ($schedule === 1 ? $this->payroll->pay_periods : 1);
        $deduction = $this->married() ? $married : $single;
        // A cent-aligned boundary such as 315.90 - 152.90 must reach the $163 row.
        return max(0, round($gross - $deduction - $allowance * $this->tax_information->ny_allowances, 2));
    }

    public function getAdditionalWithholding()
    {
        return max(0, $this->tax_information->ny_additional_withholding);
    }

    private function periodTax(float $excess, float $rate, float $base, int $periods): float
    {
        // All schedules use cent amounts and four-decimal rates. Retain
        // fractional cents through proration, then round half up once.
        $cents = (int)round($excess * 100);
        $basisPoints = (int)round($rate * 10000);
        $scaled = $cents * $basisPoints + (int)round($base * 100) * 10000;
        return intdiv($scaled + 5000 * $periods, 10000 * $periods) / 100;
    }

    public function compute(Collection $tax_areas)
    {
        if ($this->isUserClaimingExemption()) {
            return 0.0;
        }

        $schedule = $this->schedule();
        $periods = $this->payroll->pay_periods;
        $net = $this->getAdjustedEarnings();
        $annual = $schedule === 1 ? $net : round($net * $periods, 2);
        $column = $this->married() ? 4 : 3;
        $minimum = self::PARAMETERS[1][$column];
        // The rounded period limit can be on either side of the annual threshold.
        if ($annual >= $minimum || $net >= self::PARAMETERS[$schedule][$column]) {
            $annual = max($annual, $minimum);
            $rate = $annual >= 25000000 ? 0.117 : ($annual >= 5000000 ? 0.111 : 0.1045);
            $amount = $this->periodTax($annual, $rate, 0, $periods);
        } else {
            [$lower, $rate, $base] = $this->getTaxBracket($net, $this->getTaxBrackets());
            $amount = $this->periodTax($net - $lower, $rate, $base, $schedule === 1 ? $periods : 1);
        }

        return $this->recordRoundedTax($amount + $this->getAdditionalWithholding());
    }
}
