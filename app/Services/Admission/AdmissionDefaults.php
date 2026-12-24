<?php

namespace App\Services\Admission;

use Illuminate\Support\Facades\DB;

/** The form, settings and e-mails a school starts with. The admin changes all of it under Admissions. */
class AdmissionDefaults
{
    public const SETTINGS = [
        'open' => '1', 'opens_on' => '', 'closes_on' => '', 'session_id' => '', 'classes' => '[]',
        'intro' => 'Fill in the form below. Items marked * are compulsory. You will get an e-mail with your application number, and another each time your application moves forward.',
        'closed_message' => 'Applications are closed at the moment. Please check back later or contact the school office.',
        'number_prefix' => 'ADM', 'notify_emails' => '',
        'fee_enabled' => '0', 'fee_amount' => '', 'fee_instructions' => '',
        'declaration' => 'I confirm that the information given is true and complete.',
        'offer_days' => '14', 'max_file_mb' => '5',
        'letter_body' => "Dear {name},\n\nOFFER OF PROVISIONAL ADMISSION\n\nWe are pleased to inform you that you have been offered provisional admission into {class} of {school} for the {session} academic session.\n\nPlease accept this offer on or before {offer_deadline}. On resumption, bring the originals of the documents you submitted, together with this letter.\n\nCongratulations, and welcome to {school}.",
        'letter_name' => '', 'letter_title' => 'Principal',
    ];

    /** section => [description, [key, label, type, required, enabled, width, options, help]] */
    public static function form(): array
    {
        $f = fn ($key, $label, $type, $required = false, $enabled = true, $width = 'half', $options = null, $help = null) => compact('key', 'label', 'type', 'required', 'enabled', 'width', 'options', 'help');

        return [
            'Applicant' => ['About the child applying for admission.', [
                $f('firstname', 'First name', 'text', true),
                $f('lastname', 'Last name (surname)', 'text', true),
                $f('othername', 'Other names', 'text'),
                $f('gender', 'Gender', 'select', true, true, 'half', ['Male', 'Female']),
                $f('dateofbirth', 'Date of birth', 'date', true),
                $f('placeofbirth', 'Place of birth', 'text', false, false),
                $f('nationality', 'Nationality', 'text', false),
                $f('state', 'State of origin', 'state', false),
                $f('local', 'Local government area', 'lga', false),
                $f('religion', 'Religion', 'select', false, true, 'half', ['Christianity', 'Islam', 'Others']),
                $f('home_address', 'Home address', 'text', true, true, 'full'),
                $f('city', 'Town / city', 'text', false, false),
                $f('mother_tongue', 'Mother tongue', 'text', false, false),
                $f('nin_number', 'NIN', 'text', false, false),
                $f('phone_number', "Applicant's phone number", 'phone', false, false),
                $f('email', "Applicant's own e-mail", 'email', false, false),
                $f('future_ambition', 'Future ambition', 'text', false, false, 'full'),
                $f('passport', 'Passport photograph', 'photo', true, true, 'full', null, 'A clear, recent photo of the child\'s face.'),
            ]],
            'Admission details' => ['The class you want and the last school attended.', [
                $f('class_sought', 'Class applying for', 'class', true),
                $f('student_category', 'Day or boarding', 'radio', false, true, 'half', ['Day', 'Boarding']),
                $f('last_school', 'Present / last school', 'text'),
                $f('last_class', 'Present / last class', 'text'),
                $f('reason_for_leaving', 'Reason for leaving', 'textarea', false, false, 'full'),
            ]],
            'Parent or guardian' => ['Who we should contact about this application.', [
                $f('contact_email', 'E-mail address', 'email', true, true, 'half', null, 'Updates on the application are sent here.'),
                $f('contact_phone', 'Phone number', 'phone', true),
                $f('father_name', "Father's name", 'text'),
                $f('father_phone', "Father's phone", 'phone'),
                $f('father_occupation', "Father's occupation", 'text', false, false),
                $f('mother_name', "Mother's name", 'text'),
                $f('mother_phone', "Mother's phone", 'phone'),
                $f('guardian_name', "Guardian's name (if not a parent)", 'text'),
                $f('guardian_relationship', 'Relationship to the child', 'text'),
                $f('guardian_phone', "Guardian's phone", 'phone', false, false),
                $f('whatsapp_number', 'WhatsApp number', 'phone', false, false),
                $f('parent_address', "Parent's address", 'text', false, false, 'full'),
            ]],
            'Health' => ['So that we can look after your child properly.', [
                $f('blood_group', 'Blood group', 'select', false, true, 'half', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']),
                $f('genotype', 'Genotype', 'select', false, true, 'half', ['AA', 'AS', 'SS', 'AC', 'SC', 'CC']),
                $f('allergies', 'Allergies or medical conditions', 'textarea', false, true, 'full'),
                $f('emergency_contact_name', 'Emergency contact name', 'text', false, false),
                $f('emergency_contact_phone', 'Emergency contact phone', 'phone', false, false),
            ]],
            'Documents' => ['PDF or a clear photo of each document.', [
                $f('birth_certificate', 'Birth certificate', 'file', false, true, 'full'),
                $f('last_result', 'Last school report', 'file', false, true, 'full'),
                $f('transfer_letter', 'Transfer letter', 'file', false, false, 'full'),
                $f('additional_info', 'Anything else we should know?', 'textarea', false, true, 'full'),
            ]],
        ];
    }

    /** key => [subject, body]. Placeholders are listed in AdmissionMailer::PLACEHOLDERS. */
    public const TEMPLATES = [
        'submitted' => ['We have received your application ({number})', "Dear Parent/Guardian,\n\nThank you for applying to {school} for {name} ({class}).\n\nYour application number is {number}. Please keep it safe. You can check progress at any time with the button below.\n\n{payment}"],
        'under_review' => ['Your application is being reviewed ({number})', "Dear Parent/Guardian,\n\nThe admissions office has started reviewing the application for {name} ({class}). We will write to you as soon as there is news.\n\n{message}"],
        'more_info' => ['We need more information ({number})', "Dear Parent/Guardian,\n\nBefore we can continue with the application for {name}, we need a little more from you:\n\n{message}\n\nPlease use the button below to send it."],
        'assessment' => ['Invitation to the entrance assessment ({number})', "Dear Parent/Guardian,\n\n{name} is invited for the entrance assessment into {class}.\n\nDate: {exam_date}\nTime: {exam_time}\nVenue: {exam_venue}\n\nPlease come with a printed copy of the application slip and writing materials.\n\n{message}"],
        'waitlisted' => ['Your application is on our waiting list ({number})', "Dear Parent/Guardian,\n\nThank you for your interest in {school}. {name} is on our waiting list for {class}. We will write to you as soon as a place opens.\n\n{message}"],
        'offered' => ['Congratulations! Admission offered to {name}', "Dear Parent/Guardian,\n\nCongratulations! We are pleased to offer {name} admission into {class} at {school}.\n\nPlease accept or decline the offer on or before {offer_deadline}, using the button below. You can also print the admission letter there.\n\n{message}"],
        'accepted' => ['You have accepted the offer ({number})', "Dear Parent/Guardian,\n\nThank you for accepting the offer of admission for {name} into {class}. The school will now complete the registration.\n\n{message}"],
        'enrolled' => ['Welcome to {school}!', "Dear Parent/Guardian,\n\n{name} is now registered in {class}.\n\nAdmission number: {admission_no}\n\nThe school will send the portal login details separately.\n\n{message}"],
        'declined' => ['You have declined the offer ({number})', "Dear Parent/Guardian,\n\nWe have noted that the offer of admission for {name} was declined. We wish you all the best.\n\n{message}"],
        'rejected' => ['Your application to {school} ({number})', "Dear Parent/Guardian,\n\nThank you for applying to {school}. After careful consideration, we are sorry that we cannot offer {name} a place in {class} this time.\n\n{message}\n\nWe wish {name} every success."],
        'withdrawn' => ['Application withdrawn ({number})', "Dear Parent/Guardian,\n\nThe application for {name} has been withdrawn. If this is a mistake, please contact the school.\n\n{message}"],
        'payment_confirmed' => ['Payment received ({number})', "Dear Parent/Guardian,\n\nWe have confirmed your application fee payment for {name}. Thank you.\n\n{message}"],
    ];

    /** Fills empty tables only, so running it again never touches the school's own changes. */
    public static function seed(): void
    {
        $now = now();
        foreach (self::SETTINGS as $k => $v) {
            DB::table('admission_settings')->insertOrIgnore(['key' => $k, 'value' => $v, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::TEMPLATES as $k => [$subject, $body]) {
            DB::table('admission_templates')->insertOrIgnore(['key' => $k, 'subject' => $subject, 'body' => $body, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        if (DB::table('admission_sections')->exists()) return;

        $s = 0;
        foreach (self::form() as $title => [$description, $fields]) {
            $sid = DB::table('admission_sections')->insertGetId(['title' => $title, 'description' => $description, 'sort' => ++$s, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($fields as $i => $f) {
                DB::table('admission_fields')->insert([
                    'section_id' => $sid, 'key' => $f['key'], 'label' => $f['label'], 'type' => $f['type'],
                    'options' => $f['options'] ? json_encode($f['options']) : null, 'help' => $f['help'], 'width' => $f['width'],
                    'enabled' => $f['enabled'], 'required' => $f['required'], 'is_system' => true, 'sort' => $i + 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}
