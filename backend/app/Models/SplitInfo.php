<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SplitInfo extends Model
{
    protected $table = 'split_info';

    protected $primaryKey = 'application_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'application_id',
        'parent_app_no',
        'parent_filing_date',
        'parent_internal_id',
    ];

    protected $casts = [
        'parent_filing_date' => 'date',
    ];

    /**
     * Get the child application.
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    /**
     * Get the parent application.
     */
    public function parentApplication(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'parent_internal_id');
    }
}
