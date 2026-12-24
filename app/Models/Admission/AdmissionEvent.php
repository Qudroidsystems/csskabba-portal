<?php

namespace App\Models\Admission;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One line of an application's history. */
class AdmissionEvent extends Model
{
    protected $fillable = ['application_id', 'type', 'title', 'body', 'email_result', 'is_public', 'user_id'];

    protected $casts = ['is_public' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
