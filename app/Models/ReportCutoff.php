<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportCutoff extends Model
{
    protected $fillable = [
        'cutoff_end_date',
        'enabled_reports',
        'is_active',
        'updated_by',
    ];

    protected $casts = [
        'cutoff_end_date' => 'date',
        'enabled_reports' => 'array',
        'is_active' => 'boolean',
    ];

    public static function instance(): self
    {
        return static::firstOrCreate([], [
            'is_active' => false,
            'enabled_reports' => [],
        ]);
    }
}
