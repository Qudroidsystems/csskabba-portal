<?php

namespace App\Models\Admission;

use Illuminate\Database\Eloquent\Model;

/** One question on the application form. */
class AdmissionField extends Model
{
    /** type => label shown to the admin */
    public const TYPES = [
        'text' => 'Short text', 'textarea' => 'Long text', 'email' => 'E-mail address', 'phone' => 'Phone number',
        'number' => 'Number', 'date' => 'Date', 'select' => 'Dropdown (choose one)', 'radio' => 'Buttons (choose one)',
        'checkbox' => 'Tick boxes (choose many)', 'class' => 'Class applying for', 'state' => 'State (Nigeria)',
        'lga' => 'Local government (follows State)', 'photo' => 'Photo upload', 'file' => 'Document upload (PDF or photo)',
    ];

    public const WITH_OPTIONS = ['select', 'radio', 'checkbox'];
    public const UPLOADS = ['photo', 'file'];

    protected $fillable = ['section_id', 'key', 'label', 'type', 'options', 'help', 'width', 'enabled', 'required', 'is_system', 'sort'];

    protected $casts = ['options' => 'array', 'enabled' => 'boolean', 'required' => 'boolean', 'is_system' => 'boolean'];

    public function section()
    {
        return $this->belongsTo(AdmissionSection::class, 'section_id');
    }

    public function isUpload(): bool
    {
        return in_array($this->type, self::UPLOADS, true);
    }
}
