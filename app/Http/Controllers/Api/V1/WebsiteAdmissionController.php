<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Admission\AdmissionGateway;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Admissions for the school's separate public website (same shared key as
 * WebsiteFeedController). The website draws the form and the applicant's page;
 * the checking, saving and e-mailing happen here on the portal.
 */
class WebsiteAdmissionController extends ApiController
{
    public function __construct(protected AdmissionGateway $gateway) {}

    public function form()
    {
        $form = $this->gateway->form();
        abort_unless($form, 404, 'Online admissions are not set up on the portal yet.');
        return $this->ok($form);
    }

    public function submit(Request $request)
    {
        $data = $request->validate(['site_url' => 'required|url|max:200', 'submission_id' => 'nullable|string|max:64', 'ip' => 'nullable|ip', 'answers' => 'nullable|json']);
        return $this->ok($this->gateway->submit($this->answers($data), $this->files($request), [
            'site_url' => $data['site_url'], 'submission_id' => $data['submission_id'] ?? null, 'ip' => $data['ip'] ?? null,
        ]));
    }

    public function lookup(Request $request)
    {
        $data = $request->validate(['number' => 'required|string|max:40', 'contact' => 'required|string|max:150']);
        return $this->ok(['token' => $this->gateway->lookup($data['number'], $data['contact'])]);
    }

    public function show(string $token)
    {
        $app = $this->gateway->find($token);
        abort_unless($app, 404);
        return $this->ok($app);
    }

    public function respond(Request $request, string $token)
    {
        $data = $request->validate(['action' => 'required|string|max:20', 'answers' => 'nullable|json']);
        $app = $this->gateway->respond($token, $data['action'], $this->answers($data), $this->files($request));
        abort_unless($app, 404);
        return $this->ok($app);
    }

    public function letter(string $token)
    {
        $letter = $this->gateway->letter($token);
        abort_unless($letter, 404);
        return $this->ok($letter);
    }

    protected function answers(array $data): array
    {
        return (array) json_decode($data['answers'] ?? '[]', true);
    }

    protected function files(Request $request): array
    {
        return array_filter((array) $request->file('files', []), fn ($f) => $f instanceof UploadedFile);
    }
}
