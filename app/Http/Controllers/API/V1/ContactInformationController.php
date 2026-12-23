<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContactInformationResource;
use App\Models\ContactSetting;
use App\Services\ContactSettingService;
use Illuminate\Http\JsonResponse;

class ContactInformationController extends Controller
{
    public function __construct(private readonly ContactSettingService $contactSettings) {}

    /**
     * Public, read-only. When an admin has not configured anything yet this
     * still returns 200 with the same shape and every value null, so the
     * frontend never has to special-case a missing record.
     */
    public function show(): JsonResponse
    {
        $setting = $this->contactSettings->current();

        return $this->success(
            new ContactInformationResource($setting ?? new ContactSetting()),
            $setting
                ? 'Contact information retrieved.'
                : 'Contact information has not been configured yet.'
        );
    }
}
