<?php

namespace Overlook\Foundation\Site\Leads;

use Illuminate\Support\Facades\Mail;
use Overlook\Foundation\Site\Mail\EstimateReceived;
use Overlook\Foundation\Site\Mail\EstimateRequest;
use RuntimeException;

/**
 * Gets an estimate request to the business exactly once and tells the visitor
 * it arrived. The site's controller calls this and then answers in its own
 * words: what happens to a lead is the same on every site, how the page says
 * thanks is the design's.
 */
class DeliverEstimate
{
    public function __construct(private readonly LeadReporter $leads) {}

    /**
     * @return array{name: string, email: string, phone: string, city: ?string, service: string, message: string, texts_ok: bool}
     */
    public function handle(EstimateFormRequest $request): array
    {
        $details = $request->details();

        $forwarded = $this->leads->report($details, $request->validated('_overlook_submission'), $request->validated('_overlook_touch'));

        /**
         * Overlook emails it on to the business when it can; otherwise the site
         * mails it here. A staging site under preview has no inbox to deliver
         * to, and a live site missing one has still told Overlook; only the
         * live site's gap is worth an alert.
         */
        $recipient = config('foundation.site.estimate_recipient');

        if (! $forwarded && filled($recipient)) {
            Mail::to($recipient)->send(new EstimateRequest($details));
        } elseif (! $forwarded && app()->isProduction()) {
            report(new RuntimeException('ESTIMATE_RECIPIENT is not set and Overlook did not forward it, so an estimate request was not emailed.'));
        }

        /** After the business's copy, so a failure here never costs them the lead. */
        rescue(fn () => Mail::to($details['email'], $details['name'])->send(new EstimateReceived($details)), report: true);

        return $details;
    }
}
