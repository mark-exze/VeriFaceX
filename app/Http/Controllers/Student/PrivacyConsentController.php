<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PrivacyConsentController extends Controller
{
    public const VERSION = '2026-09-05';

    public function show(Request $request)
    {
        if ($request->user()->privacy_consent_at) {
            return redirect()->route('student.dashboard');
        }

        return view('student.privacy-consent');
    }

    public function store(Request $request)
    {
        $request->validate([
            'privacy_consent' => ['accepted'],
            'biometric_consent' => ['accepted'],
            'monitoring_consent' => ['accepted'],
        ]);

        $request->user()->update([
            'privacy_consent_at' => now(),
            'privacy_consent_version' => self::VERSION,
        ]);
        $request->session()->forget('privacy_consent_required');

        if ((string) $request->session()->get('url.intended') === route('activity.index')) {
            return redirect()->intended(route('activity.index'));
        }

        if (! $request->user()->embeddings()->exists()) {
            return redirect()->route('student.face-enrollment.show')
                ->with('success', 'Your privacy consent has been recorded. Please enroll your face to continue.');
        }

        return redirect()->route('student.dashboard')->with('success', 'Your privacy consent has been recorded.');
    }
}
