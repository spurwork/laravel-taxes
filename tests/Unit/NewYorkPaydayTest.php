<?php

namespace Appleton\Taxes\Tests\Unit;

use Appleton\Taxes\Classes\WorkerTaxes\GeoPoint;
use Appleton\Taxes\Classes\WorkerTaxes\Payroll;
use Appleton\Taxes\Classes\WorkerTaxes\TaxableIncome;
use Appleton\Taxes\Classes\WorkerTaxes\Wage;
use Appleton\Taxes\Classes\WorkerTaxes\WageType;
use Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\NewYorkIncome;
use Appleton\Taxes\Models\Countries\US\NewYork\NewYorkIncomeTaxInformation;
use Appleton\Taxes\Models\Tax;
use Appleton\Taxes\Providers\TaxServiceProvider;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Orchestra\Testbench\TestCase;

class NewYorkPaydayTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [TaxServiceProvider::class];
    }

    private function income(int $periods, int $status, int $allowances, float $gross): NewYorkIncome
    {
        $this->app->instance(Payroll::class, $this->app->make(Payroll::class, ['parameters' => [
            'user' => null,
            'start_date' => Carbon::parse('2026-12-20'),
            'pay_date' => Carbon::parse('2027-01-08'),
            'pay_periods' => $periods,
            'earnings' => $gross,
            'total_earnings' => $gross,
        ]]));
        $form = NewYorkIncomeTaxInformation::getDefault();
        $form->filing_status = $status;
        $form->ny_allowances = $allowances;
        $this->app->instance(NewYorkIncomeTaxInformation::class, $form);

        return app(NewYorkIncome::class);
    }

    public function test_weekly_limits_are_inclusive_after_allowances(): void
    {
        foreach ([
            [2, 0, 315.89, 162.99, 6.19],
            [2, 0, 315.90, 163.00, 6.21],
            [2, 0, 315.91, 163.01, 6.21],
            [2, 4, 392.90, 163.00, 6.21],
            [0, 6, 524.80, 267.00, 11.00],
            [1, 6, 524.80, 267.00, 11.00],
            [2, 0, 4220.90, 4068.00, 259.56],
        ] as [$status, $count, $gross, $adjusted, $expected]) {
            $tax = $this->income(52, $status, $count, $gross);
            self::assertSame($adjusted, $tax->getAdjustedEarnings());
            self::assertSame($expected, $tax->compute(new Collection()));
            self::assertSame($expected, $tax->getAmount());
            self::assertEqualsWithDelta($gross - $expected, app(Payroll::class)->getNetEarnings(), 1e-9);
        }
    }

    public function test_method_two_matches_the_published_pay_period_examples(): void
    {
        // NYS-50-T-NYS (1/27), Method 2, single and married examples 1–4.
        foreach ([
            [52, 0, 3, 400, 7.80],
            [52, 2, 4, 400, 6.52],
            [24, 0, 1, 5000, 253.91],
            [24, 2, 3, 5000, 243.60],
            [12, 0, 3, 50000, 3576.63],
            [12, 2, 3, 50000, 3622.01],
            [260, 0, 2, 750, 43.39],
            [260, 2, 2, 750, 43.87],
        ] as [$periods, $status, $count, $gross, $expected]) {
            $tax = $this->income($periods, $status, $count, $gross);
            self::assertSame($expected, $tax->compute(new Collection()), "$periods/$status");
        }
    }

    public function test_biweekly_more_than_ten_allowances_and_annual_fallback(): void
    {
        $biweekly = $this->income(26, 0, 11, 1158.10);
        self::assertSame(450.0, $biweekly->getAdjustedEarnings());
        self::assertSame(17.73, $biweekly->compute(new Collection()));

        $quarterly = $this->income(4, 0, 1, 4225);
        self::assertSame(8500.0, $quarterly->getAdjustedEarnings());
        self::assertSame(80.75, $quarterly->compute(new Collection()));
    }

    public function test_method_three_honors_the_period_and_annual_thresholds(): void
    {
        // The single weekly cutoff annualizes slightly below the minimum.
        $single = $this->income(52, 0, 0, 20864.30);
        self::assertSame(round(1077550 * 0.1045 / 52, 2), $single->compute(new Collection()));

        // Married monthly reaches the annual minimum before 179,613.
        $married = $this->income(12, 2, 0, 180275.00);
        self::assertSame(round(179612.50 * 0.1045, 2), $married->compute(new Collection()));
        foreach ([[5000000, 0.111], [25000000, 0.117]] as [$net, $rate]) {
            $annual = $this->income(1, 0, 0, $net + 7400);
            self::assertSame(round($net * $rate, 2), $annual->compute(new Collection()));
        }
    }

    public function test_half_cents_round_up_in_both_methods(): void
    {
        // 548.13 + (9025 - 8975) × 0.1187 = 554.065.
        $period = $this->income(24, 0, 0, 9333.35);
        self::assertSame(554.07, $period->compute(new Collection()));
        // 1077550 × 0.1045 = 112603.975.
        $annual = $this->income(1, 0, 0, 1084950);
        self::assertSame(112603.98, $annual->compute(new Collection()));
    }

    public function test_combined_payments_include_supplemental_wages_only_once(): void
    {
        $tax = $this->income(52, 0, 0, 500);
        self::assertSame(0.0, $tax->getSupplementalIncomeTax());
        $date = Carbon::parse('2026-12-21');
        $location = new GeoPoint(42.65, -73.76);
        $wages = collect([
            new Wage(WageType::SHIFT, $date, $location, 40000, 0, 0, 2400, collect()),
            new Wage(WageType::SUPPLEMENTAL, $date, $location, 10000, 0, 0, 0, collect()),
        ]);
        app(Payroll::class)->determineEarnings(new TaxableIncome(new Tax(), $wages, collect(), 0));
        self::assertSame(400.0, app(Payroll::class)->getEarnings());
        self::assertSame(100.0, app(Payroll::class)->getSupplementalEarnings());
        self::assertEqualsWithDelta(11.70, $tax->getSupplementalIncomeTax(), 1e-10);
        self::assertSame(15.81, $tax->compute(new Collection()));
        self::assertSame(500.0, $tax->getEarnings());
        self::assertSame(484.19, app(Payroll::class)->getNetEarnings());
    }
}
