<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Services\Admission\AdmissionGateway;
use Illuminate\Http\Request;

/** Applying for admission on the school website, and the applicant's own page. The form itself is on /admissions. */
class AdmissionSiteController extends Controller
{
    public function __construct(protected AdmissionGateway $gateway) {}

    public function submit(Request $request)
    {
        $request->validate(['website' => 'nullable|max:0']); // honeypot
        if ($request->boolean('has_declaration') && !$request->boolean('declaration')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['declaration' => 'Please tick the declaration.']);
        }
        $app = $this->gateway->submit((array) $request->input('f', []), $this->files($request), [
            'host_url' => $request->getSchemeAndHttpHost(), 'submission_id' => $request->input('submission_id'), 'ip' => $request->ip(),
        ]);
        return $this->done($request, $app['token'], 'Your application has been received.');
    }

    public function trackForm()
    {
        return view('website.admission-track');
    }

    public function track(Request $request)
    {
        $data = $request->validate(['number' => 'required|string|max:40', 'contact' => 'required|string|max:150'], [], ['contact' => 'e-mail or phone']);
        $token = $this->gateway->lookup($data['number'], $data['contact']);
        if (!$token) return back()->withInput()->withErrors(['number' => 'We could not find an application with that number and e-mail or phone.']);
        return redirect()->route('site.admission.show', $token);
    }

    public function show(string $token)
    {
        $app = $this->gateway->find($token);
        abort_unless($app, 404);
        return $this->private(response()->view('website.admission-status', ['app' => $app]));
    }

    public function respond(Request $request, string $token)
    {
        $data = $request->validate(['action' => 'required|in:accept,decline,withdraw,update,payment']);
        $input = (array) $request->input('f', []) + $request->only(['reference', '_reply']);
        $app = $this->gateway->respond($token, $data['action'], $input, $this->files($request));
        abort_unless($app, 404);
        return $this->done($request, $token, [
            'accept' => 'You have accepted the offer. Congratulations!', 'decline' => 'You have declined the offer.',
            'withdraw' => 'Your application has been withdrawn.', 'update' => 'Thank you. The admissions office has been told.',
            'payment' => 'Thank you. The school will confirm your payment.',
        ][$data['action']]);
    }

    public function letter(string $token)
    {
        $letter = $this->gateway->letter($token);
        abort_unless($letter, 404);
        return $this->private(response()->view('website.admission-letter', ['letter' => $letter]));
    }

    protected function files(Request $request): array
    {
        return array_filter((array) $request->file('f', []) + ['proof' => $request->file('proof')], fn ($f) => $f instanceof \Illuminate\Http\UploadedFile);
    }

    protected function done(Request $request, string $token, string $message)
    {
        $url = route('site.admission.show', $token);
        $request->session()->flash('site_success', $message);
        return $request->expectsJson() ? response()->json(['redirect' => $url]) : redirect($url);
    }

    /** These pages hold a child's details behind a private link: keep them out of caches, search engines and referrers. */
    protected function private($response)
    {
        return $response->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }
}
