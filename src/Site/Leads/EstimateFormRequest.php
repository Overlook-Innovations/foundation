<?php

namespace Overlook\Foundation\Site\Leads;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Overlook\Foundation\Site\SiteContent;

/**
 * The estimate form's fields. Their names are what the lead report, the
 * platform and the carriers vetting a texting campaign depend on, so a design
 * changes how the form looks and never what it posts.
 */
class EstimateFormRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:120'],
            'service' => ['required', 'string', Rule::in(app(SiteContent::class)->serviceOptions())],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'texts_ok' => ['nullable', 'boolean'],
            'website' => ['prohibited'],
            /** Added to the form by the Overlook beacon; reported, never mailed. */
            '_overlook_submission' => ['nullable', 'string', 'max:64'],
            '_overlook_touch' => ['nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.min' => 'Please tell us a little more about the project.',
            'service.in' => 'Please choose one of the listed services.',
            'website.prohibited' => 'That request looked automated. Please try again.',
        ];
    }

    /**
     * The request as the business reads it.
     *
     * @return array{name: string, email: string, phone: string, city: ?string, service: string, message: string, texts_ok: bool}
     */
    public function details(): array
    {
        /** @var array{name: string, email: string, phone: string, city: ?string, service: string, message: string} $fields */
        $fields = $this->safe()->only(['name', 'email', 'phone', 'city', 'service', 'message']);

        return [
            ...$fields,
            'city' => $fields['city'] ?? null,
            // A box the page never showed is not consent, whatever was posted.
            'texts_ok' => app(SiteContent::class)->get('privacy.textMessaging') === true && $this->boolean('texts_ok'),
        ];
    }
}
