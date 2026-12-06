<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A day's platform numbers (platform:snapshot), for revenue history. */
class PlatformStat extends Model
{
    protected $table = 'platform_stats_daily';

    protected $primaryKey = 'date';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
