<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PushSubscriptionRequest;
use App\Notifications\TestPush;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Show the push notification settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/notifications');
    }

    /**
     * Store (or refresh) this device's push subscription.
     */
    public function subscribe(PushSubscriptionRequest $request): RedirectResponse
    {
        $request->user()->updatePushSubscription(
            $request->string('endpoint')->toString(),
            $request->input('keys.p256dh'),
            $request->input('keys.auth'),
            $request->input('content_encoding'),
        );

        return back();
    }

    /**
     * Remove this device's push subscription.
     */
    public function unsubscribe(Request $request): RedirectResponse
    {
        $request->validate(['endpoint' => ['required', 'string']]);

        $request->user()->deletePushSubscription($request->string('endpoint')->toString());

        return back();
    }

    /**
     * Send a test notification to the current user's devices.
     */
    public function test(Request $request): RedirectResponse
    {
        $request->user()->notify(new TestPush);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Teszt értesítés elküldve.']);

        return back();
    }
}
