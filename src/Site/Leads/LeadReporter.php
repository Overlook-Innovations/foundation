<?php

namespace Overlook\Foundation\Site\Leads;

use Illuminate\Support\Facades\Log;
use Overlook\Foundation\Site\Platform;
use Throwable;

/**
 * Tells Overlook about an estimate request, asking it to email the request on
 * to the business at the addresses the business chose. Overlook answers
 * whether it did; when it did not, or cannot be reached, the site mails the
 * request itself, so the business always gets it exactly once.
 *
 * Signed with the site's leads secret, which the platform writes into the live
 * site's environment, and into staging so a client's preview shows the form
 * arriving. Never allowed to cost the visitor their request: it gives up after
 * two seconds and swallows any failure, answering that nothing was forwarded.
 */
class LeadReporter
{
    /**
     * Whether Overlook emailed the request on to the business.
     *
     * @param  array{name: string, email: string, phone: string, city: ?string, service: string, message: string, texts_ok: bool}  $details
     */
    public function report(array $details, ?string $submissionRef, ?string $touch): bool
    {
        $key = config('foundation.site.leads.key');
        $secret = config('foundation.site.leads.secret');
        $url = config('foundation.site.leads.url');

        if (blank($key) || blank($secret) || blank($url)) {
            return false;
        }

        $body = json_encode([
            'k' => $key,
            'submission_ref' => $submissionRef,
            'form' => 'estimate',
            'submitted_at' => now()->toIso8601String(),
            'name' => $details['name'],
            'email' => $details['email'],
            'phone' => $details['phone'],
            'message' => $details['message'],
            'service' => $details['service'],
            'city' => $details['city'] ?? null,
            'texts_ok' => $details['texts_ok'],
            'touch' => $touch,
            'forward' => true,
        ], JSON_THROW_ON_ERROR);

        $time = time();

        try {
            $response = Platform::request(2)
                ->withHeaders(['X-Overlook-Signature' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", (string) $secret)])
                ->withBody($body, 'application/json')
                ->post($url)
                ->throw();

            return $response->json('forwarded') === true;
        } catch (Throwable $e) {
            Log::warning('Could not report an estimate request to Overlook', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
