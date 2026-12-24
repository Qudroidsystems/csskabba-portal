<?php

namespace App\Services\Admission;

use App\Http\Controllers\StudentController;
use App\Models\Admission\AdmissionApplication as Application;
use App\Models\ParentRegistration;
use App\Models\PromotionStatus;
use App\Models\Student;
use App\Models\Studentclass;
use App\Models\StudentCurrentTerm;
use App\Models\Studenthouse;
use App\Models\Studentpersonalityprofile;
use App\Models\Studentpicture;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Turns an application into a student: the same records StudentController::store()
 * creates, filled from the applicant's answers.
 */
class AdmissionEnrolment
{
    /** form field => studentRegistration column */
    protected const STUDENT = [
        'gender' => 'gender', 'dateofbirth' => 'dateofbirth', 'placeofbirth' => 'placeofbirth', 'nationality' => 'nationality',
        'state' => 'state', 'local' => 'local', 'religion' => 'religion', 'home_address' => 'home_address2', 'city' => 'city',
        'mother_tongue' => 'mother_tongue', 'nin_number' => 'nin_number', 'phone_number' => 'phone_number', 'email' => 'email',
        'future_ambition' => 'future_ambition', 'last_school' => 'last_school', 'last_class' => 'last_class',
        'reason_for_leaving' => 'reason_for_leaving', 'blood_group' => 'blood_group', 'genotype' => 'genotype',
        'allergies' => 'allergies_medical_conditions', 'emergency_contact_name' => 'emergency_contact_name',
        'emergency_contact_phone' => 'emergency_contact_phone',
    ];

    /** form field => parentRegistration column */
    protected const PARENT = [
        'father_name' => 'father', 'father_phone' => 'father_phone', 'father_occupation' => 'father_occupation',
        'mother_name' => 'mother', 'mother_phone' => 'mother_phone', 'guardian_name' => 'guardian_name',
        'guardian_relationship' => 'guardian_relationship', 'guardian_phone' => 'guardian_phone',
        'whatsapp_number' => 'whatsapp_number', 'contact_email' => 'parent_email', 'parent_address' => 'parent_address',
    ];

    /**
     * @param array{firstname:string, lastname:string, othername:?string, gender:string, schoolclassid:int, termid:int, sessionid:int,
     *              schoolhouseid:?int, admissionNo:?string, admissionDate:string, student_category:string} $d
     */
    public function enrol(Application $app, array $d): Student
    {
        $copied = null;
        try {
            return DB::transaction(function () use ($app, $d, &$copied) {
                // Two staff pressing Enrol together must not create two students.
                $app = Application::whereKey($app->id)->lockForUpdate()->firstOrFail();
                if ($app->student_id || $app->status === 'enrolled') {
                    throw ValidationException::withMessages(['status' => 'This applicant is already enrolled.']);
                }

                $year = Carbon::parse($d['admissionDate'])->year;
                $student = new Student();
                foreach (self::STUDENT as $from => $to) $student->{$to} = $app->answer($from);
                $dob = $app->answer('dateofbirth');
                $student->forceFill([
                    'admissionNo' => ($d['admissionNo'] ?? null) ?: $this->nextAdmissionNo($year),
                    'admission_date' => $d['admissionDate'], 'admissionYear' => $year,
                    'firstname' => $d['firstname'], 'lastname' => $d['lastname'], 'othername' => $d['othername'] ?? null, 'gender' => $d['gender'],
                    'title' => $d['gender'] === 'Male' ? 'Master' : 'Miss', 'age' => $dob ? Carbon::parse($dob)->age : null,
                    'student_category' => $d['student_category'], 'statusId' => 2, 'student_status' => 'Active', 'registeredBy' => auth()->id(),
                ])->save();

                $place = ['schoolclassid' => $d['schoolclassid'], 'termid' => $d['termid'], 'sessionid' => $d['sessionid']];
                Studentclass::create(['studentId' => $student->id] + $place);
                PromotionStatus::create(['studentId' => $student->id, 'promotionStatus' => 'PROMOTED', 'classstatus' => 'CURRENT'] + $place);
                StudentCurrentTerm::create([
                    'studentId' => $student->id, 'schoolclassId' => $d['schoolclassid'], 'termId' => $d['termid'], 'sessionId' => $d['sessionid'], 'is_current' => true,
                ]);
                $profile = new Studentpersonalityprofile();
                $profile->forceFill(['studentid' => $student->id] + $place)->save();

                $parent = new ParentRegistration();
                $parent->studentId = $student->id;
                foreach (self::PARENT as $from => $to) $parent->{$to} = $app->answer($from);
                // The contact phone belongs to somebody: without any other number it is the guardian's.
                if (!$parent->father_phone && !$parent->mother_phone && !$parent->guardian_phone) $parent->guardian_phone = mb_substr((string) $app->phone, 0, 20) ?: null;
                $parent->save();

                if (!empty($d['schoolhouseid'])) {
                    $house = new Studenthouse();
                    $house->forceFill(['studentid' => $student->id, 'schoolhouse' => $d['schoolhouseid'], 'termid' => $d['termid'], 'sessionid' => $d['sessionid']])->save();
                }

                $photo = $app->files()->where('field_key', 'passport')->first();
                $name = 'unnamed.jpg';
                if ($photo && Storage::disk('local')->exists($photo->path)) {
                    $name = basename($photo->path);
                    $copied = 'images/student_avatars/' . $name;
                    Storage::disk('public')->put($copied, Storage::disk('local')->get($photo->path));
                }
                $picture = new Studentpicture();
                $picture->forceFill(['studentid' => $student->id, 'picture' => $name])->save();

                $app->forceFill(['student_id' => $student->id])->save();
                return $student;
            });
        } catch (\Throwable $e) {
            if ($copied) Storage::disk('public')->delete($copied);
            throw $e;
        }
    }

    /** Same numbering as the Add Student form. */
    public function nextAdmissionNo(int $year): string
    {
        $res = app(StudentController::class)->getLastAdmissionNumber(new Request(['year' => $year]))->getData(true);
        if (empty($res['admissionNo'])) throw new \RuntimeException($res['message'] ?? 'Could not generate an admission number.');
        return $res['admissionNo'];
    }
}
