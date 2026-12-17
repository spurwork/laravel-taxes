<?php

namespace Appleton\Taxes\Tests\Unit;

use Appleton\Taxes\Classes\WorkerTaxes\AreaIncome;
use Appleton\Taxes\Classes\WorkerTaxes\GeoPoint;
use Appleton\Taxes\Classes\WorkerTaxes\Payroll;
use Appleton\Taxes\Classes\WorkerTaxes\TaxableIncome;
use Appleton\Taxes\Classes\WorkerTaxes\TaxableWage;
use Appleton\Taxes\Classes\WorkerTaxes\Wage;
use Appleton\Taxes\Classes\WorkerTaxes\WageType;
use Appleton\Taxes\Countries\US\Alabama\AlabamaIncome\AlabamaIncome;
use Appleton\Taxes\Countries\US\FederalIncome\FederalIncome;
use Appleton\Taxes\Countries\US\Indiana\IndianaIncome\IndianaIncome;
use Appleton\Taxes\Countries\US\Medicare\Medicare;
use Appleton\Taxes\Countries\US\Medicare\MedicareEmployer;
use Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\NewYorkIncome;
use Appleton\Taxes\Countries\US\SocialSecurity\SocialSecurity;
use Appleton\Taxes\Countries\US\SocialSecurity\SocialSecurityEmployer;
use Appleton\Taxes\Models\Countries\US\Alabama\AlabamaIncomeTaxInformation;
use Appleton\Taxes\Models\Countries\US\FederalIncomeTaxInformation;
use Appleton\Taxes\Models\Countries\US\Indiana\IndianaIncomeTaxInformation;
use Appleton\Taxes\Models\Countries\US\NewYork\NewYorkIncomeTaxInformation;
use Appleton\Taxes\Models\GovernmentalUnitArea;
use Appleton\Taxes\Models\Tax;
use Appleton\Taxes\Providers\TaxServiceProvider;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Orchestra\Testbench\TestCase;

class PaydayRolloverTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [TaxServiceProvider::class];
    }

    private function pay(string $date, float $gross, array $prior = [], int $periods = 52, array $areas = []): void
    {
        $this->app->instance(Payroll::class, $this->app->make(Payroll::class, ['parameters' => [
            'user' => null,
            'start_date' => Carbon::parse('2026-12-20'),
            'end_date' => Carbon::parse('2026-12-26'),
            'pay_date' => Carbon::parse($date),
            'earnings' => $gross,
            'total_earnings' => $gross,
            'pay_periods' => $periods,
            'annual_taxable_wages' => collect($prior),
            'area_incomes' => collect($areas),
        ]]));
    }

    public function test_december_payment_for_january_work_keeps_historical_rules(): void
    {
        $this->app->instance(Payroll::class, $this->app->make(Payroll::class, ['parameters' => [
            'user' => null,
            'start_date' => Carbon::parse('2027-01-05'),
            'end_date' => Carbon::parse('2027-01-11'),
            'pay_date' => Carbon::parse('2026-12-31'),
            'earnings' => 1000,
            'total_earnings' => 1000,
        ]]));
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());

        $this->assertSame(168600, app(SocialSecurity::class)::WAGE_BASE);
        $this->assertSame(168600, app(SocialSecurityEmployer::class)::WAGE_BASE);
        $this->assertInstanceOf(\Appleton\Taxes\Countries\US\FederalIncome\V20240101\FederalIncome::class, app(FederalIncome::class));
    }

    public function test_same_december_work_switches_on_payday_and_resets_the_cap(): void
    {
        $prior = [SocialSecurity::class => collect([
            new TaxableWage(16850000, Carbon::parse('2026-12-18'), SocialSecurity::class),
        ])];
        $this->pay('2026-12-31', 1000, $prior);
        $this->assertSame(6.20, app(SocialSecurity::class)->compute(new Collection()));
        $this->pay('2027-01-01', 1000, $prior);
        $this->assertSame(62.0, app(SocialSecurity::class)->compute(new Collection()));

        // A December check must never see January's implementation, even late on December 31.
        $this->app->instance(Payroll::class, $this->app->make(Payroll::class, ['parameters' => [
            'user' => null,
            'start_date' => Carbon::parse('2026-12-31 23:59:59'),
        ]]));
        $this->assertSame(168600, app(SocialSecurity::class)::WAGE_BASE);

        // SSA contribution and benefit base example, both sides.
        $this->pay('2027-01-01', 200000);
        foreach ([SocialSecurity::class, SocialSecurityEmployer::class] as $tax) {
            $this->assertSame(192300, app($tax)::WAGE_BASE);
            $this->assertSame(11922.60, app($tax)->compute(new Collection()));
        }
    }

    public function test_additional_medicare_only_withholds_employee_excess(): void
    {
        $this->pay('2027-02-01', 1000, [Medicare::class => collect([
            new TaxableWage(19950000, Carbon::parse('2027-01-15'), Medicare::class),
        ])]);
        $this->assertSame(19.0, app(Medicare::class)->compute(new Collection()));
        $this->assertSame(14.50, app(MedicareEmployer::class)->compute(new Collection()));
    }

    public function test_new_york_method_two_weekly_examples_and_top_rate(): void
    {
        foreach ([[0, 3, 400, 7.80], [2, 4, 400, 6.52], [0, 0, 30142.30, 3135.0]] as [$status, $count, $gross, $tax]) {
            $this->pay('2027-01-01', $gross);
            $form = NewYorkIncomeTaxInformation::getDefault();
            $form->filing_status = $status;
            $form->ny_allowances = $count;
            $this->app->instance(NewYorkIncomeTaxInformation::class, $form);
            $this->assertSame($tax, app(NewYorkIncome::class)->compute(new Collection()));
        }
    }

    public function test_federal_worksheet_on_december_work_paid_in_january(): void
    {
        // Pub. 15-T (2027), Worksheet 1A applied to the six schedules on page 12.
        foreach ([
            [FederalIncome::FILING_SINGLE, false, 1000, 76.77],
            [FederalIncome::FILING_SINGLE, true, 1000, 132.40],
            [FederalIncome::FILING_JOINTLY, false, 1500, 93.54],
            [FederalIncome::FILING_JOINTLY, true, 1500, 154.80],
            [FederalIncome::FILING_HEAD_OF_HOUSEHOLD, false, 1300, 91.46],
            [FederalIncome::FILING_HEAD_OF_HOUSEHOLD, true, 1300, 163.02],
        ] as [$status, $checked, $gross, $expected]) {
            $this->pay('2027-01-08', $gross);
            $form = FederalIncomeTaxInformation::getDefault();
            $form->filing_status = $status;
            $form->step_2_checked = $checked;
            $this->app->instance(FederalIncomeTaxInformation::class, $form);
            $this->assertSame($expected, app(FederalIncome::class)->compute(new Collection()));
        }

        $this->pay('2026-12-31', 1000);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());
        $this->assertInstanceOf(\Appleton\Taxes\Countries\US\FederalIncome\V20240101\FederalIncome::class, app(FederalIncome::class));
    }

    public function test_federal_boundary_credits_extra_and_legacy_allowances(): void
    {
        $form = FederalIncomeTaxInformation::getDefault();
        $this->app->instance(FederalIncomeTaxInformation::class, $form);

        // With one payment per year, subtract $8,600. At $20,800 the rate becomes 12%.
        foreach ([[29399.94, 1279.99], [29400.00, 1280.00], [29400.05, 1280.01]] as [$gross, $tax]) {
            $this->pay('2027-01-08', $gross, [], 1);
            $this->assertSame($tax, app(FederalIncome::class)->compute(new Collection()));
        }

        $form->dependents_deduction_amount = 5200;
        $form->extra_withholding = 15;
        $this->pay('2027-01-08', 1000);
        $this->assertSame(15.0, app(FederalIncome::class)->compute(new Collection()));

        $form->form_version = '2019';
        $form->exemptions = 2;
        $form->additional_withholding = 7;
        $this->pay('2027-01-08', 1000);
        $this->assertSame(83.77, app(FederalIncome::class)->compute(new Collection()));
    }

    public function test_indiana_rate_starts_on_payday(): void
    {
        $this->app->instance(IndianaIncomeTaxInformation::class, IndianaIncomeTaxInformation::getDefault());
        $this->pay('2027-01-01', 1000);
        $this->assertSame(29.0, app(IndianaIncome::class)->compute(new Collection()));
    }

    public function test_rounded_amounts_match_withholding_and_remaining_net(): void
    {
        $this->app->instance(IndianaIncomeTaxInformation::class, IndianaIncomeTaxInformation::getDefault());
        $this->pay('2027-01-08', 1.00);
        foreach ([
            [Medicare::class, 0.01, 0.99],
            [MedicareEmployer::class, 0.01, 0.99],
            [SocialSecurity::class, 0.06, 0.93],
            [SocialSecurityEmployer::class, 0.06, 0.93],
            [IndianaIncome::class, 0.03, 0.90],
        ] as [$class, $amount, $remaining]) {
            $tax = app($class);
            $this->assertSame($amount, $tax->compute(new Collection()), $class);
            $this->assertSame($amount, $tax->getAmount(), $class);
            $this->assertEqualsWithDelta($remaining, app(Payroll::class)->getNetEarnings(), 1e-10, $class);
        }
    }

    public function test_social_security_records_only_the_available_cent_after_other_deductions(): void
    {
        $this->pay('2027-01-08', 1.00);
        app(Payroll::class)->withholdTax(0.99);
        $tax = app(SocialSecurity::class);
        $this->assertSame(0.01, $tax->compute(new Collection()));
        $this->assertSame(0.01, $tax->getAmount());
        $this->assertSame(0.0, app(Payroll::class)->getNetEarnings());
    }

    public function test_income_taxes_keep_whole_cents_through_sequential_deductions(): void
    {
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());
        $this->app->instance(AlabamaIncomeTaxInformation::class, AlabamaIncomeTaxInformation::getDefault());
        $this->app->instance(NewYorkIncomeTaxInformation::class, NewYorkIncomeTaxInformation::getDefault());
        foreach ([AlabamaIncome::class, NewYorkIncome::class] as $state) {
            $this->pay('2027-01-08', 850.45);
            $remaining = 85045;
            foreach ([FederalIncome::class, $state] as $class) {
                $tax = app($class);
                $amount = $tax->compute(new Collection());
                $this->app->instance($class, $tax);
                $this->assertGreaterThan(0, $amount);
                $this->assertSame(round($amount, 2), $tax->getAmount());
                $this->assertSame($amount, $tax->getAmount());
                $remaining -= (int) round($amount * 100);
                $this->assertEqualsWithDelta($remaining / 100, app(Payroll::class)->getNetEarnings(), 1e-10);
            }
            $this->app->forgetInstance(FederalIncome::class);
        }
    }

    public function test_alabama_uses_all_taxable_shift_wages_and_actual_federal_withholding(): void
    {
        // Alabama withholding booklet, p. 7, M-2 at $850 weekly with $35.19 federal.
        $alabama = AlabamaIncomeTaxInformation::getDefault();
        $alabama->filing_status = AlabamaIncome::FILING_MARRIED;
        $alabama->dependents = 2;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $alabama);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());
        $area = new GovernmentalUnitArea();
        $area->name = 'US';
        $date = Carbon::parse('2026-12-23');
        $location = new GeoPoint(32.36, -86.30);
        $wages = collect([
            new Wage(WageType::SHIFT, $date, $location, 75000, 0, 0, 2400, collect()),
            new Wage(WageType::SHIFT, $date, $location, 10000, 0, 0, 240, collect(), null, true),
        ]);
        foreach (['2026-12-31', '2027-01-08'] as $payday) {
            $this->pay($payday, 850, areas: ['US' => new AreaIncome($area, $wages, collect())]);
            $federal = app(FederalIncome::class);
            $federal->tax_total = 35.19;
            $this->app->instance(FederalIncome::class, $federal);
            $tax = app(AlabamaIncome::class);
            if ($payday === '2026-12-31') {
                $this->assertSame(39000.0, $tax->getAnnualGross());
                $this->app->forgetInstance(FederalIncome::class);
                continue;
            }
            $this->assertSame(44200.0, $tax->getAnnualGross());
            $this->assertSame(29.59, $tax->compute(new Collection()));
            $this->assertSame(58.77, $federal->compute(new Collection()));
            $this->assertSame(28.41, app(AlabamaIncome::class)->compute(new Collection()));
        }
    }

    public function test_alabama_rounds_only_the_standard_deduction_lookup_on_january_paydays(): void
    {
        $form = AlabamaIncomeTaxInformation::getDefault();
        $form->filing_status = AlabamaIncome::FILING_SEPERATE;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());

        $area = new GovernmentalUnitArea();
        $area->name = 'US';
        $date = Carbon::parse('2026-12-23');
        $wage = new Wage(WageType::SHIFT, $date, new GeoPoint(32.36, -86.30), 25480, 0, 0, 2400, collect());
        $this->pay('2026-12-31', 254.80, areas: ['US' => new AreaIncome($area, collect([$wage]), collect())]);
        $this->assertEquals(4162, app(AlabamaIncome::class)->getStandardDeduction());

        // With zero federal withholding, $254.80 × 52 leaves $7,675.60 taxable after $4,074 and $1,500.
        foreach ([
            [254.79, 4162, 7587.08, 6.53],
            [254.80, 4074, 7675.60, 6.61],
            [254.81, 4074, 7676.12, 6.61],
        ] as [$gross, $deduction, $adjusted, $expected]) {
            $this->pay('2027-01-08', $gross);
            $tax = app(AlabamaIncome::class);
            $this->assertEqualsWithDelta($gross * 52, $tax->getAnnualGross(), 1e-10);
            $this->assertEquals($deduction, $tax->getStandardDeduction());
            $this->assertEqualsWithDelta($adjusted, $tax->getAdjustedEarnings(), 1e-10);
            $this->assertSame($expected, $tax->compute(new Collection()));
            $this->assertSame($expected, $tax->getAmount());
            $this->assertEqualsWithDelta($gross - $expected, app(Payroll::class)->getNetEarnings(), 1e-10);
        }

        // The revised $6.61 calculation must still respect the remaining cash.
        $this->pay('2027-01-08', 254.80);
        $payroll = app(Payroll::class);
        $payroll->withholdTax(248.25);
        $tax = app(AlabamaIncome::class);
        $this->assertSame(6.55, $tax->compute(new Collection()));
        $this->assertSame(6.55, $tax->getAmount());
        $this->assertEqualsWithDelta(0.0, $payroll->getNetEarnings(), 1e-10);
    }

    public function test_alabama_standard_deduction_half_dollars_and_minimums_by_filing_status(): void
    {
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());
        // January 2026 employer booklet, printed p. 8. The draft tests half-up at ties.
        foreach ([
            [AlabamaIncome::FILING_ZERO, 26000, 3000, 2975, 35500, 2500],
            [AlabamaIncome::FILING_SINGLE, 26000, 3000, 2975, 35500, 2500],
            [AlabamaIncome::FILING_HEAD_OF_HOUSEHOLD, 26000, 5200, 5065, 35500, 2500],
            [AlabamaIncome::FILING_MARRIED, 26000, 8500, 8325, 35500, 5000],
            [AlabamaIncome::FILING_SEPERATE, 13000, 4250, 4162, 17750, 2500],
        ] as [$status, $first, $maximum, $next, $last, $floor]) {
            $form = AlabamaIncomeTaxInformation::getDefault();
            $form->filing_status = $status;
            $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
            foreach ([
                [$first - 0.51, $maximum],
                [$first - 0.50, $next],
                [$first - 0.49, $next],
                [$last - 0.50, $floor],
                [$last + 1000, $floor],
            ] as [$gross, $expected]) {
                $this->pay('2027-01-01', $gross, [], 1);
                $this->assertEquals($expected, app(AlabamaIncome::class)->getStandardDeduction(), "$status at $gross");
            }
        }
    }

    public function test_alabama_separate_filer_boundaries_use_the_same_schedule_across_pay_periods(): void
    {
        $form = AlabamaIncomeTaxInformation::getDefault();
        $form->filing_status = AlabamaIncome::FILING_SEPERATE;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());

        foreach ([
            [16499.98, 1, 2930], [16499.99, 1, 2930], [16500.00, 1, 2930],
            [16749.99, 1, 2842], [620.37, 27, 2842], // Same $16,749.99 annual gross.
            [16999.99, 1, 2754], [17249.99, 1, 2666], [17499.99, 1, 2578],
            [17749.49, 1, 2578], [17749.50, 1, 2500], [17749.99, 1, 2500],
        ] as [$gross, $periods, $expected]) {
            $this->pay('2027-01-08', $gross, [], $periods);
            $this->assertEquals($expected, app(AlabamaIncome::class)->getStandardDeduction(), "$gross x $periods");
        }
    }

    public function test_alabama_rounds_exact_half_cents_after_proration(): void
    {
        $form = AlabamaIncomeTaxInformation::getDefault();
        $form->filing_status = AlabamaIncome::FILING_SINGLE;
        $form->dependents = 2;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());

        // $165.44 weekly leaves $273 taxable annually. $5.46 / 52 is exactly $0.105.
        foreach ([[165.43, 52, 0.10], [165.44, 52, 0.11], [165.45, 52, 0.11], [294.94, 26, 0.20]] as [$gross, $periods, $expected]) {
            $this->pay('2027-01-08', $gross, [], $periods);
            $payroll = app(Payroll::class);
            $federal = app(FederalIncome::class);
            $federal->tax_total = $payroll->withholdTax(35.19);
            $this->app->instance(FederalIncome::class, $federal);
            $tax = app(AlabamaIncome::class);
            $this->assertSame($expected, $tax->compute(new Collection()));
            $this->assertSame($expected, $tax->getAmount());
            $this->assertEqualsWithDelta($gross - 35.19 - $expected, $payroll->getNetEarnings(), 1e-10);
            $this->app->forgetInstance(FederalIncome::class);
        }
    }

    public function test_alabama_does_not_subtract_separated_supplemental_wages_twice(): void
    {
        $form = AlabamaIncomeTaxInformation::getDefault();
        $form->filing_status = AlabamaIncome::FILING_MARRIED;
        $form->dependents = 2;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());

        $date = Carbon::parse('2026-12-23');
        $location = new GeoPoint(32.36, -86.30);
        $wages = collect([
            new Wage(WageType::SHIFT, $date, $location, 85000, 0, 0, 2400, collect()),
            new Wage(WageType::SUPPLEMENTAL, $date, $location, 10000, 0, 0, 0, collect()),
        ]);
        $this->pay('2027-01-08', 850);
        $payroll = app(Payroll::class);
        $payroll->determineEarnings(new TaxableIncome(new Tax(), $wages, collect(), 0));
        $this->assertSame(850.0, $payroll->getEarnings());
        $this->assertSame(100.0, $payroll->getSupplementalEarnings());
        $federal = app(FederalIncome::class);
        $federal->tax_total = $payroll->withholdTax(35.19);
        $this->app->instance(FederalIncome::class, $federal);

        $before = $payroll->getNetEarnings();
        $tax = app(AlabamaIncome::class);
        $this->assertSame(44200.0, $tax->getAnnualGross());
        $this->assertSame(34.59, $tax->compute(new Collection()));
        $this->assertSame(34.59, $tax->getAmount());
        $this->assertEqualsWithDelta($before - 34.59, $payroll->getNetEarnings(), 1e-10);
    }

    public function test_alabama_pretax_cents_preserve_dependent_thresholds(): void
    {
        $form = AlabamaIncomeTaxInformation::getDefault();
        $form->filing_status = AlabamaIncome::FILING_MARRIED;
        $form->dependents = 2;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());

        $date = Carbon::parse('2026-12-23');
        $location = new GeoPoint(32.36, -86.30);
        $cases = [
            [5000001, 1, 40000.0, 1920.0],
            [5000002, 1, 41000.01, 1970.0],
            [10000001, 1, 91000.0, 4470.0],
            [10000002, 1, 91400.01, 4490.0],
            [13107205, 3107204, 91400.01, 4490.0],
        ];
        foreach ($cases as [$cents, $pretax, $adjusted, $expected]) {
            $this->pay('2027-01-08', $cents / 100, [], 1);
            $wages = collect([new Wage(WageType::SHIFT, $date, $location, $cents, 0, 0, 2400, collect())]);
            app(Payroll::class)->determineEarnings(new TaxableIncome(new Tax(), $wages, collect(), $pretax));
            $tax = app(AlabamaIncome::class);
            $this->assertEqualsWithDelta($adjusted, $tax->getAdjustedEarnings(), 1e-10);
            $this->assertSame($expected, $tax->compute(new Collection()));
        }
    }

    public function test_alabama_dependent_allowances_include_the_upper_dollar_limit(): void
    {
        $this->app->instance(FederalIncomeTaxInformation::class, FederalIncomeTaxInformation::getDefault());
        $form = AlabamaIncomeTaxInformation::getDefault();
        $form->filing_status = AlabamaIncome::FILING_MARRIED;
        $form->dependents = 2;
        $this->app->instance(AlabamaIncomeTaxInformation::class, $form);
        foreach ([[50000, 40000], [50000.01, 41000.01], [100000, 91000], [100000.01, 91400.01]] as [$gross, $expected]) {
            $this->pay('2027-01-08', $gross, [], 1);
            $this->assertEqualsWithDelta($expected, app(AlabamaIncome::class)->getAdjustedEarnings(), 0.001);
        }
    }
}
