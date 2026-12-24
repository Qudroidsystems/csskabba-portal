<?php

namespace App\Providers;

use App\Services\HybridSubjects;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Render pagination with the Bootstrap 5 theme (matches the Velzon UI).
        Paginator::useBootstrapFive();

        $this->bootHybridSubjects();

        // Financial audit: record user-made changes to money-related records.
        if (\Illuminate\Support\Facades\Schema::hasTable('financial_audit_logs')) {
            $audited = [
                \App\Models\ExpenseVoucher::class, \App\Models\JournalEntry::class,
                \App\Models\LoanAdvance::class, \App\Models\PayoutItem::class,
                \App\Models\StudentBillPaymentRecord::class, \App\Models\OnlineFeePayment::class,
                \App\Models\StatutoryRemittance::class, \App\Models\DiscountAssignment::class,
                \App\Models\ScholarshipAssignment::class, \App\Models\Budget::class,
                \App\Models\FixedAsset::class, \App\Models\PurchaseRequest::class,
                \App\Models\CoopTransaction::class,
            ];
            foreach ($audited as $model) {
                if (class_exists($model)) {
                    try { $model::observe(\App\Observers\FinancialAuditObserver::class); } catch (\Throwable $e) {}
                }
            }
        }

        // Module feature flags: @feature('key') ... @endfeature (combine with @can).
        if (class_exists(\App\Models\FeatureFlag::class)) {
            Blade::if('feature', fn (string $key) => \App\Models\FeatureFlag::enabled($key));
            Blade::if('featureany', fn (array $keys) => \App\Models\FeatureFlag::anyEnabled($keys));
        }
    }

    /**
     * Hybrid subjects: the ->withoutHybridSources() query macro, and keeping
     * hybrid results in step with the scores they are worked out from.
     */
    protected function bootHybridSubjects(): void
    {
        \Illuminate\Database\Query\Builder::macro('withoutHybridSources', function (string $b = 'broadsheets', ?string $br = 'broadsheet_records') {
            return HybridSubjects::excludeSources($this, $b, $br);
        });
        \Illuminate\Database\Query\Builder::macro('withoutHybrids', function (string $b = 'broadsheets') {
            return HybridSubjects::excludeHybrids($this, $b);
        });

        $sheet = fn ($row) => HybridSubjects::touchRecord($row->broadsheet_record_id, $row->term_id);
        \App\Models\Broadsheets::saved($sheet);
        \App\Models\Broadsheets::deleted($sheet);

        $part = fn ($row) => HybridSubjects::touchBroadsheet($row->broadsheet_id);
        foreach ([\App\Models\BroadsheetAssessmentScore::class, \App\Models\BroadsheetSubAssessmentScore::class] as $model) {
            $model::saved($part);
            $model::deleted($part);
        }

        $this->app->terminating(fn () => HybridSubjects::flush());
        \Illuminate\Support\Facades\Queue::after(fn () => HybridSubjects::flush());
    }
}
