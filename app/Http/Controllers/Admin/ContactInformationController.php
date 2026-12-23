<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ContactInformationRequest;
use App\Services\ContactSettingService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ContactInformationController extends Controller
{
    public function __construct(private readonly ContactSettingService $contactSettings) {}

    public function edit(): View
    {
        $contact = $this->contactSettings->current()?->load('updatedBy');

        return view('admin.contact-information.edit', compact('contact'));
    }

    public function update(ContactInformationRequest $request): RedirectResponse
    {
        try {
            $setting = $this->contactSettings->save($request->validated(), $request->user());
        } catch (QueryException $e) {
            report($e);

            return back()
                ->withInput()
                ->with('error', 'Contact information could not be saved. Please try again.');
        }

        return redirect()
            ->route('admin.contact-information.edit')
            ->with('success', $setting->wasRecentlyCreated
                ? 'Contact information created.'
                : 'Contact information updated.');
    }
}
