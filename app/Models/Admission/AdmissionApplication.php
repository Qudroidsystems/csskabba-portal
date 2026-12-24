<?php

namespace App\Models\Admission;

use App\Models\Schoolsession;
use App\Models\Student;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Model;

/** An application for admission. */
class AdmissionApplication extends Model
{
    /** status => [label, badge colour, icon, what the applicant reads] */
    public const STATUSES = [
        'submitted'    => ['Submitted', 'info', 'ri-inbox-line', 'We have received your application. The admissions office will look at it soon.'],
        'under_review' => ['Under review', 'primary', 'ri-search-eye-line', 'The admissions office is reviewing your application.'],
        'more_info'    => ['More information needed', 'warning', 'ri-question-line', 'We need a little more from you before we can continue.'],
        'assessment'   => ['Invited for assessment', 'secondary', 'ri-calendar-check-line', 'You are invited for the entrance assessment / interview.'],
        'waitlisted'   => ['Waiting list', 'warning', 'ri-time-line', 'Your application is on our waiting list. We will write to you if a place opens.'],
        'offered'      => ['Admission offered', 'success', 'ri-award-line', 'Congratulations! A place has been offered. Please accept or decline it below.'],
        'accepted'     => ['Offer accepted', 'success', 'ri-check-double-line', 'You have accepted the offer. The school will complete the registration.'],
        'enrolled'     => ['Enrolled', 'success', 'ri-graduation-cap-line', 'Registration is complete. Welcome to the school!'],
        'declined'     => ['Offer declined', 'dark', 'ri-close-circle-line', 'The offer was declined.'],
        'rejected'     => ['Not admitted', 'danger', 'ri-close-circle-line', 'We are sorry, we are unable to offer a place this time.'],
        'withdrawn'    => ['Withdrawn', 'dark', 'ri-arrow-go-back-line', 'This application was withdrawn.'],
    ];

    /** Finished: nothing more happens unless staff reopen it. */
    public const CLOSED = ['enrolled', 'declined', 'rejected', 'withdrawn'];

    protected $fillable = [
        'number', 'token', 'submission_id', 'status', 'name', 'class_sought', 'email', 'phone', 'session_id', 'answers',
        'requested', 'public_note', 'exam_date', 'exam_time', 'exam_venue', 'exam_score', 'offered_class', 'offer_deadline',
        'fee_amount', 'payment_status', 'payment_reference', 'student_id', 'site_url', 'ip', 'decided_at', 'seen_at',
    ];

    protected $hidden = ['token'];

    protected $casts = [
        'answers' => 'array', 'requested' => 'array', 'exam_date' => 'date', 'offer_deadline' => 'date',
        'decided_at' => 'datetime', 'seen_at' => 'datetime', 'fee_amount' => 'float', 'exam_score' => 'float',
    ];

    /** Every word must match, in any order: "doe john jss1" finds John Doe for JSS1. */
    public function scopeMatching($query, ?string $words)
    {
        return ListFilter::search($query, (string) $words, [
            'admission_applications.name', 'admission_applications.number', 'admission_applications.email',
            'admission_applications.phone', 'admission_applications.class_sought', 'admission_applications.offered_class',
        ]);
    }

    public function files()
    {
        return $this->hasMany(AdmissionFile::class, 'application_id')->orderBy('id');
    }

    public function events()
    {
        return $this->hasMany(AdmissionEvent::class, 'application_id')->orderByDesc('id');
    }

    public function session()
    {
        return $this->belongsTo(Schoolsession::class, 'session_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function label(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function colour(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    /** The answer to one question, by field key. */
    public function answer(string $key, $default = null)
    {
        foreach ($this->answers ?? [] as $a) {
            if ($a['key'] === $key) return ($a['value'] ?? '') === '' ? $default : $a['value'];
        }
        return $default;
    }

    public function displayName(): string
    {
        return $this->name ?: 'Applicant ' . $this->number;
    }

    public function trackUrl(): string
    {
        return rtrim($this->site_url ?: url('/'), '/') . '/admissions/application/' . $this->token;
    }

    public function offerExpired(): bool
    {
        return $this->status === 'offered' && $this->offer_deadline && $this->offer_deadline->copy()->endOfDay()->isPast();
    }
}
