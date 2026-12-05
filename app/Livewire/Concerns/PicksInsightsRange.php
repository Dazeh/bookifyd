<?php

namespace App\Livewire\Concerns;

use App\Services\InsightsService;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;

/**
 * The period filter on the Insights pages: a preset (7 days … 12 months) or a custom
 * from/to range. Kept in the URL so a view can be bookmarked or shared.
 */
trait PicksInsightsRange
{
    #[Url(except: '30d')]
    public string $range = '30d';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** Whether the custom date fields are showing. */
    public bool $picking = false;

    /** Today in the timezone the page reports in. */
    abstract protected function insightsTimezone(): string;

    public function choosePreset(string $range): void
    {
        $this->range = array_key_exists($range, InsightsService::RANGES) ? $range : '30d';
        $this->reset('from', 'to', 'picking');
        $this->resetErrorBag();
    }

    public function startPicking(): void
    {
        // Start from whatever is on screen, so tweaking one end is quick.
        if ($this->range !== 'custom') {
            $p = app(InsightsService::class)->period($this->range, $this->insightsTimezone());
            $this->from = $p['start']->toDateString();
            $this->to = $p['end']->toDateString();
        }
        $this->picking = true;
    }

    public function applyDates(): void
    {
        $today = CarbonImmutable::now($this->insightsTimezone())->toDateString();

        $this->validate([
            'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'from.required' => 'Choose a start date.',
            'from.before_or_equal' => "The start can't be in the future.",
            'to.required' => 'Choose an end date.',
            'to.after_or_equal' => 'The end must be on or after the start.',
        ]);

        if (CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) >= InsightsService::MAX_CUSTOM_DAYS) {
            $this->addError('to', 'Choose a range of up to 3 years.');

            return;
        }

        $this->range = 'custom';
        $this->picking = false;
    }

    public function cancelPicking(): void
    {
        $this->picking = false;
        $this->resetErrorBag();
        if ($this->range !== 'custom') {
            $this->reset('from', 'to');
        }
    }

    /** "shop-insights-2026-11-05-to-2026-12-04.csv" */
    protected function exportName(string $prefix, array $period): string
    {
        return $prefix.'-'.$period['start']->toDateString().'-to-'.$period['end']->toDateString().'.csv';
    }

    /** [range, from, to] to report on; anything odd in the URL falls back to 30 days. */
    protected function insightsPeriod(): array
    {
        if ($this->range === 'custom') {
            $valid = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
            if ($valid($this->from) && $valid($this->to) && $this->from <= $this->to
                && $this->from <= CarbonImmutable::now($this->insightsTimezone())->toDateString()
                && CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) < InsightsService::MAX_CUSTOM_DAYS) {
                return ['custom', $this->from, $this->to];
            }
        }

        if (! array_key_exists($this->range, InsightsService::RANGES)) {
            $this->range = '30d';
            $this->reset('from', 'to');
        }

        return [$this->range, null, null];
    }
}
