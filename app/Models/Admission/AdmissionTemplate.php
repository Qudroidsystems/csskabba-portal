<?php

namespace App\Models\Admission;

use Illuminate\Database\Eloquent\Model;

/** The e-mail sent when an application reaches a stage (key = status, or payment_confirmed). */
class AdmissionTemplate extends Model
{
    protected $fillable = ['key', 'enabled', 'subject', 'body'];

    protected $casts = ['enabled' => 'boolean'];
}
