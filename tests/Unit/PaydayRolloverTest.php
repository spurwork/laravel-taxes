<?php

namespace Appleton\Taxes\Tests\Unit;

use Appleton\Taxes\Classes\WorkerTaxes\Payroll;
use Appleton\Taxes\Classes\WorkerTaxes\TaxableWage;
use Appleton\Taxes\Countries\US\Indiana\IndianaIncome\IndianaIncome;
use Appleton\Taxes\Countries\US\Medicare\Medicare;
use Appleton\Taxes\Countries\US\Medicare\MedicareEmployer;
use Appleton\Taxes\Countries\US\NewYork\NewYorkIncome\NewYorkIncome;
use Appleton\Taxes\Countries\US\SocialSecurity\SocialSecurity;
use Appleton\Taxes\Countries\US\SocialSecurity\SocialSecurityEmployer;
use Appleton\Taxes\Models\Countries\US\Indiana\IndianaIncomeTaxInformation;
use Appleton\Taxes\Models\Countries\US\NewYork\NewYorkIncomeTaxInformation;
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

    private function pay(string $date, float $gross, array $prior = []): void
    {
        $this->app->instance(Payroll::class, $this->app->make(Payroll::class, ['parameters' => [
            'user' => null,
            'start_date' => Carbon::parse('2026-12-20'),
            'end_date' => Carbon::parse('2026-12-26'),
            'pay_date' => Carbon::parse($date),
            'earnings' => $gross,
            'total_earnings' => $gross,
            'annual_taxable_wages' => collect($prior),
        ]]));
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

    public function test_indiana_rate_starts_on_payday(): void
    {
        $this->app->instance(IndianaIncomeTaxInformation::class, IndianaIncomeTaxInformation::getDefault());
        $this->pay('2027-01-01', 1000);
        $this->assertSame(29.0, app(IndianaIncome::class)->compute(new Collection()));
    }
}
