<?php

namespace App\Services\Admission;

use App\Services\Website\WebsiteContent;

/**
 * What AdmissionSiteController needs to show the admission pages. This copy
 * works on the portal's own database; the separate school website has a class
 * with the same methods that asks the portal's API instead, so the controller
 * and the pages are the same files in both projects.
 */
class AdmissionGateway
{
    public function __construct(protected AdmissionService $service) {}

    /** The form as an array, or null when online admissions aren't set up. */
    public function form(): ?array
    {
        return AdmissionForm::ready() ? AdmissionForm::payload() : null;
    }

    /** @return array the application (see AdmissionService::publicPayload) */
    public function submit(array $input, array $files, array $meta): array
    {
        // Links in the e-mails: the website that called the API, else the website domain in settings, else this address.
        $meta['site_url'] ??= WebsiteContent::websiteDomain() !== '' ? rtrim(WebsiteContent::websiteUrl('/'), '/') : ($meta['host_url'] ?? url('/'));
        return $this->service->publicPayload($this->service->submit($input, $files, $meta));
    }

    public function find(string $token): ?array
    {
        $app = AdmissionForm::ready() ? $this->service->byToken($token) : null;
        return $app ? $this->service->publicPayload($app) : null;
    }

    /** The private token of the application with this number and e-mail / phone. */
    public function lookup(string $number, string $contact): ?string
    {
        return AdmissionForm::ready() ? $this->service->lookup($number, $contact)?->token : null;
    }

    public function respond(string $token, string $action, array $input, array $files): ?array
    {
        $app = AdmissionForm::ready() ? $this->service->byToken($token) : null;
        return $app ? $this->service->publicPayload($this->service->respond($app, $action, $input, $files)) : null;
    }

    public function letter(string $token): ?array
    {
        $app = AdmissionForm::ready() ? $this->service->byToken($token) : null;
        return $app ? $this->service->letter($app) : null;
    }
}
