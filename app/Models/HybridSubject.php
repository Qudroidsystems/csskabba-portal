<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A report-card subject worked out from two or more taught subjects. */
class HybridSubject extends Model
{
    public const DISPLAYS = [
        'scores' => 'Show the combined subjects with their scores',
        'names'  => 'Show the names of the combined subjects only',
        'none'   => 'Do not show the combined subjects',
    ];

    protected $fillable = [
        'subject_id', 'session_id', 'term_id', 'divisor', 'show_tag', 'report_display', 'is_active', 'created_by',
    ];

    protected $casts = [
        'subject_id' => 'integer',
        'session_id' => 'integer',
        'term_id'    => 'integer',
        'divisor'    => 'float',
        'show_tag'   => 'boolean',
        'is_active'  => 'boolean',
    ];

    public function subject()
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function sources()
    {
        return $this->belongsToMany(Subject::class, 'hybrid_subject_sources', 'hybrid_subject_id', 'subject_id')
            ->orderBy('subject.subject');
    }

    public function classes()
    {
        return $this->belongsToMany(Schoolclass::class, 'hybrid_subject_classes', 'hybrid_subject_id', 'schoolclass_id');
    }
}
