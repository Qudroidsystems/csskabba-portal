<?php

namespace App\Models\Admission;

use Illuminate\Database\Eloquent\Model;

/** A step of the application form (Applicant details, Parent / guardian, ...). */
class AdmissionSection extends Model
{
    protected $fillable = ['title', 'description', 'sort'];

    public function fields()
    {
        return $this->hasMany(AdmissionField::class, 'section_id')->orderBy('sort')->orderBy('id');
    }
}
