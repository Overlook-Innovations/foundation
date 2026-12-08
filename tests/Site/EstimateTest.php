<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Overlook\Foundation\Foundation;
use Overlook\Foundation\Site\Leads\DeliverEstimate;
use Overlook\Foundation\Site\Leads\EstimateFormRequest;
use Overlook\Foundation\Site\Mail\EstimateReceived;
use Overlook\Foundation\Site\Mail\EstimateRequest;

const LEADS_URL = 'https://studio.example/leads/v1/form';

beforeEach(function () {
    Mail::fake();
    Route::middleware('web')->post('contact', function (EstimateFormRequest $request, DeliverEstimate $deliver) {
        $deliver->handle($request);

        return response('sent');
    });
    config([
        'foundation.site.leads' => ['key' => '9.site', 'secret' => 'shh', 'url' => LEADS_URL],
        'foundation.site.estimate_recipient' => 'owner@cedarhollow.example',
    ]);
});

function estimate(array $overrides = []): array
{
    return [
        'name' => 'Dana Vale',
        'email' => 'dana@visitor.example',
        'phone' => '501-555-0199',
        'city' => 'Pine Ford',
        'service' => 'Gutter guards',
        'message' => 'Leaves fill the gutters every fall.',
        'texts_ok' => '1',
        ...$overrides,
    ];
}

it('lets the platform forward the request, signed, and mails only the visitor', function () {
    Http::fake([LEADS_URL => Http::response(['forwarded' => true])]);

    $this->post('contact', estimate(['_overlook_submission' => 'sub-1']))->assertOk();

    Http::assertSent(function (Request $request) {
        [$t, $v1] = sscanf($request->header('X-Overlook-Signature')[0], 't=%d,v1=%s');

        return hash_equals(hash_hmac('sha256', "{$t}.{$request->body()}", 'shh'), $v1)
            && $request['submission_ref'] === 'sub-1'
            && $request['texts_ok'] === false
            && $request->header(Foundation::VERSION_HEADER) === [Foundation::version()];
    });
    Mail::assertNotSent(EstimateRequest::class);
    Mail::assertSent(EstimateReceived::class, fn (EstimateReceived $mail) => $mail->hasTo('dana@visitor.example'));
});

it('mails the business itself when the platform cannot be reached', function () {
    Http::fake([LEADS_URL => Http::response(status: 500)]);

    $this->post('contact', estimate())->assertOk();

    Mail::assertSent(EstimateRequest::class, fn (EstimateRequest $mail) => $mail->hasTo('owner@cedarhollow.example')
        && $mail->hasReplyTo('dana@visitor.example'));
    Mail::assertSent(EstimateReceived::class);
});

it('refuses a filled honeypot and a service the site does not offer', function () {
    Http::fake();

    $this->post('contact', estimate(['website' => 'spam.example', 'service' => 'Roofing']))
        ->assertSessionHasErrors(['website', 'service']);

    Http::assertNothingSent();
    Mail::assertNothingSent();
});

it('sends estimate mail under the business name rather than the host project', function () {
    expect(config('mail.from.name'))->toBe('Cedar Hollow Gutters')
        ->and((new EstimateReceived(estimate(['texts_ok' => false])))->envelope()->subject)
        ->toBe('We got your request — Cedar Hollow Gutters');
});
