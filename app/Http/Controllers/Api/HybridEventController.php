<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Hybrid\EventSignature;
use App\Services\Hybrid\ReceiveHybridEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class HybridEventController extends Controller
{
    public function __invoke(Request $request, ReceiveHybridEvent $receiver)
    {
        abort_unless(config('deployment.mode') === 'cloud' && config('hybrid.enabled'), 404);
        $body = $request->getContent();
        $secret = (string) config('hybrid.secret');
        $time = (string) $request->header('X-Hybrid-Time');
        abort_unless($request->isSecure() && strlen($body) <= 4096 && strlen($secret) >= 32
            && config('hybrid.station_id') && hash_equals((string) config('hybrid.station_id'), (string) $request->header('X-Hybrid-Station'))
            && ctype_digit($time) && abs(now()->timestamp - (int) $time) <= 60
            && hash_equals(EventSignature::sign($body, $time, $secret), (string) $request->header('X-Hybrid-Signature')), 403, 'Workstation authentication failed.');
        $payload = json_decode($body, true);
        abort_unless(is_array($payload) && ! array_is_list($payload) && $request->isJson(), 422, 'Invalid event document.');
        abort_if(isset($payload['session_id']) && isset($payload['session_identity']), 422, 'Specify one session identity.');
        abort_if(($payload['kind'] ?? null) === 'verification' && ! isset($payload['session_identity']), 422, 'Automatic session identity required.');
        $data = Validator::make($payload, [
            'event_id' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'kind' => ['required', 'in:attendance,occupancy,verification'],
            'session_id' => ['required_without:session_identity', 'integer', 'min:1'],
            'session_identity' => ['required_without:session_id', 'array:instructor_email,instructor_university_id,course_code,academic_year,semester,section,room,date,schedule'],
            'session_identity.instructor_email' => ['required_with:session_identity', 'string', 'max:254'],
            'session_identity.instructor_university_id' => ['required_with:session_identity', 'string', 'max:64'],
            'session_identity.course_code' => ['required_with:session_identity', 'string', 'max:100'],
            'session_identity.academic_year' => ['required_with:session_identity', 'string', 'max:30'],
            'session_identity.semester' => ['required_with:session_identity', 'string', 'max:64'],
            'session_identity.room' => ['required_with:session_identity', 'string', 'max:100'],
            'session_identity.date' => ['required_with:session_identity', 'date_format:Y-m-d'],
            'session_identity.section' => ['nullable', 'array', 'list', 'size:3'],
            'session_identity.section.*' => ['string', 'max:100'],
            'session_identity.schedule' => ['nullable', 'array', 'list', 'size:4'],
            'session_identity.schedule.*' => ['string', 'max:50'],
            'observed_at' => ['required', 'integer'],
            'university_id' => ['required_if:kind,attendance', 'prohibited_if:kind,occupancy', 'regex:/^A[0-9]{2}-[0-9]{2}-[0-9]{5}$/'],
            'verification_type' => ['required_if:kind,verification', 'prohibited_unless:kind,verification', 'in:Barcode,Face'],
            'result' => ['required_if:kind,verification', 'prohibited_unless:kind,verification', 'in:accepted,rejected,error'],
            'verification_refs' => ['sometimes', 'prohibited_unless:kind,attendance', 'array:Barcode,Face', 'size:2'],
            'verification_refs.*' => ['array:event_id,observed_at'],
            'verification_refs.*.event_id' => ['required_with:verification_refs', 'regex:/^[a-f0-9]{64}$/'],
            'verification_refs.*.observed_at' => ['required_with:verification_refs', 'integer'],
            'direction' => ['required_if:kind,occupancy', 'prohibited_unless:kind,occupancy', 'in:IN,OUT'],
        ])->validate();
        abort_if(array_diff(array_keys($payload), array_keys($data)), 422, 'Unexpected event fields.');

        try {
            return response()->json($receiver->receive($data, hash('sha256', $body)));
        } catch (HttpExceptionInterface $e) {
            $code = in_array($e->getMessage(), ['pairing_missing', 'pairing_ambiguous', 'pairing_scan_limit'], true)
                ? $e->getMessage() : 'event_rejected';

            return response()->json(['code' => $code], $e->getStatusCode());
        }
    }
}
