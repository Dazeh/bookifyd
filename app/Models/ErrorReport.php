<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** One kind of error the app hit, with how often and when. Recorded by App\Support\ErrorMonitor. */
class ErrorReport extends Model
{
    use Prunable;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'emailed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    /** Errors not seen for 30 days are forgotten (model:prune, daily). */
    public function prunable(): Builder
    {
        return static::where('last_seen_at', '<', now()->subDays(30));
    }

    /** "app/Services/BillingService.php:120", from the project folder. */
    public function location(): ?string
    {
        return $this->file ? ltrim(str_replace([base_path(), '\\'], ['', '/'], $this->file), '/').':'.$this->line : null;
    }
}
