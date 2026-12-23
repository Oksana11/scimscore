<?php

namespace App\Http\Controllers;

use App\Mail\SupportNotificationMail;
use App\Models\Setting;
use App\Models\SupportMessage;
use App\Support\Security\Altcha;
use App\Support\Security\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * Public contact form. Messages are stored (encrypted) for administrators — not emailed.
 */
class SupportController extends Controller
{
    public function create(Request $request): View
    {
        return view('support.create', ['email' => $request->user()?->email]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        // Honeypot: real users never see or fill this field.
        if (filled($request->input('website'))) {
            return redirect()->route('support')->with('status', 'Thank you! Your message has been sent. We will reply by email.');
        }

        if (! Altcha::verify($request->input('altcha'))) {
            return back()->withInput()->withErrors(['altcha' => 'Please confirm that you are not a robot.']);
        }

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $msg = SupportMessage::query()->create([
            'user_id' => $request->user()?->id,
            'email' => mb_strtolower(trim($data['email'])),
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
        ]);
        $audit->log('support.message_received', $msg);
        $this->notifyAdmins();

        return redirect()->route('support')->with('status', 'Thank you! Your message has been sent. We will reply by email.');
    }

    /**
     * "Check the admin panel" reminder. A mail failure must not lose the visitor's message.
     */
    private function notifyAdmins(): void
    {
        $recipients = Setting::supportNotifyEmails();
        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new SupportNotificationMail);
        } catch (Throwable $e) {
            Log::warning('Support notification email failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * New proof-of-work challenge for the contact form widget.
     */
    public function challenge(): JsonResponse
    {
        return response()->json(Altcha::challenge())->header('Cache-Control', 'no-store');
    }
}
