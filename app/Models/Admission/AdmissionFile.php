<?php

namespace App\Models\Admission;

use Illuminate\Database\Eloquent\Model;

/** A document sent with an application. Kept on the private disk; only staff with admissions access can open it. */
class AdmissionFile extends Model
{
    protected $fillable = ['application_id', 'field_key', 'label', 'path', 'original_name', 'mime', 'size'];

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
