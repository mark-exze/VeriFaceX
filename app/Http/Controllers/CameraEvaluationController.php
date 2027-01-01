<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CameraEvaluationController extends Controller
{
    private const LEGACY_QUESTIONS = [
        'verification' => ['What did Camera A verify in both trials?', ['Student identity', 'Doorway crossings'], 0],
        'occupancy' => ['What became unavailable when Camera B was off?', ['Attendance recording', 'Doorway crossing count'], 1],
        'requirements' => ['Which setup met both classroom requirements in the trials?', ['Camera A only', 'Cameras A and B'], 1],
        'tradeoff' => ['What is the trade-off of using Camera A only?', ['Less equipment, but no independent occupancy count', 'More equipment and the same occupancy count'], 0],
    ];

    private const PREVIOUS_ROUNDS = [
        'Evaluate the technology' => [
            'round1_1' => ['What does Camera A help verify?', ['The identity of the person presenting the barcode', 'The total number of people in the room'], 0],
            'round1_2' => ['What does Camera B observe?', ['Whether a barcode matches a student', 'Movement across a doorway line'], 1],
            'round1_3' => ['Which is a functional requirement?', ['Record attendance after successful verification', 'Complete verification within a target time'], 0],
            'round1_4' => ['Which is a performance requirement?', ['Count entries and exits', 'Process each verification within an agreed time'], 1],
            'round1_5' => ['What evidence supports a doorway-count accuracy claim?', ['Compare system counts with observed crossings', 'Check that the camera preview opens'], 0],
            'round1_6' => ['What should be checked before adding classrooms?', ['Whether the dashboard has enough colors', 'Whether the workstation can handle added processing'], 1],
            'round1_7' => ['Which design is easier to maintain?', ['Separate verification and counting components', 'One component that mixes all camera responsibilities'], 0],
            'round1_8' => ['What does a count mismatch establish?', ['A discrepancy that merits review', 'The identity of whoever caused it'], 0],
            'round1_9' => ['What does barcode plus facial verification address?', ['Campus network outages', 'The risk of someone presenting a barcode assigned to another student'], 1],
            'round1_10' => ['Which protects attendance records?', ['Give every student access to the full roster', 'Limit access by role and use protected transport'], 1],
        ],
        'Respond to classroom scenarios' => [
            'round2_1' => ['Camera B is offline and Camera A still verifies students. What should the system report?', ['Attendance works and doorway counting is unavailable', 'An occupancy count of zero as a confirmed reading'], 0],
            'round2_2' => ['The preview opens, but counting fails on a different lab PC. What do you check first?', ['Buy a higher-resolution camera immediately', 'Browser permissions, drivers, and processing compatibility'], 1],
            'round2_3' => ['Two people enter close together and only one is counted. What is the next step?', ['Repeat controlled group crossings and compare with a manual tally', 'Use the single count as proof of reliable tracking'], 0],
            'round2_4' => ['The LAN goes down during attendance. What is a sensible fallback?', ['Treat every unverified student as absent immediately', 'Use the approved manual attendance process and reconcile afterward'], 1],
            'round2_5' => ['The budget allows one camera and both functions are mandatory. What should you conclude?', ['Camera A alone leaves a requirement unmet', 'Any working attendance record proves both functions are covered'], 0],
        ],
        'Defend a technology choice' => [
            'round3_1' => ['Which recommendation is supported when both functions are required?', ['Choose both cameras because the example trials show verification and independent counting', 'Choose Camera A because it is enough to save attendance'], 0],
            'round3_2' => ['Which statement gives the clearest cost-benefit justification?', ['Two cameras are better because there are more devices', 'The second camera adds equipment and maintenance cost in exchange for independent doorway counts'], 1],
            'round3_3' => ['Which claim is justified by one successful example crossing?', ['The example illustrates counting and further trials are needed to assess reliability', 'The setup is accurate in all classroom conditions'], 0],
            'round3_4' => ['Which defense best addresses deployment context?', ['The setup will work wherever it is installed', 'Pilot on the actual campus workstation and LAN before expanding'], 1],
            'round3_5' => ['Which recommendation is easiest for someone else to review?', ['Record the requirement, trial evidence, trade-off, and remaining risk', 'List the chosen cameras and omit the reasons'], 0],
        ],
    ];

    private const SORT_TARGETS = ['Functional requirement', 'Quality or security requirement', 'Deployment constraint'];

    private const SEQUENCE_TARGETS = ['1 - First', '2 - Next', '3 - Next', '4 - Next', '5 - Last'];

    private const EVIDENCE_TARGETS = [
        'Keep independent doorway counting',
        'Validate counting under realistic traffic',
        'Plan continuity during outages',
        'Check workstation compatibility',
        'Budget for ongoing maintenance',
    ];

    private function rounds(): array
    {
        return [
            ['Sort the requirements', 'Place each card in its category. Requirements describe what the system does or how well it must work. Constraints describe the environment it must work within.', self::SORT_TARGETS, [
                'sort1' => ['Save attendance after successful verification', 0],
                'sort2' => ['Keep attendance records accessible only to authorized roles', 1],
                'sort3' => ['Use the existing classroom desktop and USB ports', 2],
                'sort4' => ['Count people crossing the doorway line', 0],
                'sort5' => ['Verify students within a specified response time', 1],
                'sort6' => ['Stay within the classroom equipment budget', 2],
                'sort7' => ['Flag a difference between verified attendance and occupancy', 0],
                'sort8' => ['Protect attendance data during transmission', 1],
                'sort9' => ['Deploy on the campus LAN', 2],
                'sort10' => ['Identify the student record from a barcode', 0],
            ]],
            ['Build a fair camera trial', 'Place each step on the timeline. Compare Camera A alone with Cameras A and B under the same conditions.', self::SEQUENCE_TARGETS, [
                'sequence1' => ['Compare the two sets of observations against the requirements', 4],
                'sequence2' => ['Run the baseline with both cameras and record what happened', 2],
                'sequence3' => ['Define success for identity verification and doorway counting', 0],
                'sequence4' => ['Repeat with Camera B off using the same trial procedure', 3],
                'sequence5' => ['Set up the demo participant, crossing path, and observation sheet', 1],
            ]],
            ['Match evidence to decisions', 'Connect each classroom observation to the decision it supports. These are example observations for the activity.', self::EVIDENCE_TARGETS, [
                'match1' => ['A test PC opens the preview but cannot process occupancy reliably', 3],
                'match2' => ['Verified attendance still saves with Camera B off, but no crossing is counted', 0],
                'match3' => ['A network interruption stops access to the attendance workflow', 2],
                'match4' => ['The second camera adds another device to inspect and replace', 4],
                'match5' => ['Two people cross together and the example log records only one', 1],
            ]],
        ];
    }

    private function additionalRounds(): array
    {
        return [
            ['Review deployment checks', 'switch', ['Needs action', 'Ready for this check'], [
                'check1' => ['Camera A saves attendance after the barcode and face check succeed.', 1],
                'check2' => ['A student account can browse the full attendance roster.', 0],
                'check3' => ['The doorway counter treats an offline camera as a confirmed zero.', 0],
                'check4' => ['Staff verified that both webcams work together on the target workstation.', 1],
                'check5' => ['The trial records a count mismatch as proof of the absence of a named student.', 0],
                'check6' => ['An outage drill confirmed staff can reconcile manual attendance.', 1],
                'check7' => ['A one-room test is the only evidence offered for a ten-room rollout.', 0],
                'check8' => ['Authorized staff can restore a test backup successfully.', 1],
                'check9' => ['The pilot uses protected transport for attendance traffic.', 1],
                'check10' => ['The only evidence for fast verification is that the preview opened.', 0],
            ]],
            ['Calculate the occupancy gap', 'counter', range(0, 6), [
                'gap1' => ['Camera B counts 8 people. VeriFaceX has 6 verified records.', 2],
                'gap2' => ['Camera B counts 12 people. VeriFaceX has 12 verified records.', 0],
                'gap3' => ['Camera B counts 10 people. VeriFaceX has 13 verified records.', 3],
                'gap4' => ['Camera B counts 16 people. VeriFaceX has 11 verified records.', 5],
                'gap5' => ['Camera B counts 7 people. VeriFaceX has 8 verified records.', 1],
                'gap6' => ['Camera B counts 15 people. VeriFaceX has 9 verified records.', 6],
                'gap7' => ['Camera B counts 20 people. VeriFaceX has 16 verified records.', 4],
                'gap8' => ['Camera B counts 18 people. VeriFaceX has 20 verified records.', 2],
                'gap9' => ['Camera B counts 24 people. VeriFaceX has 19 verified records.', 5],
                'gap10' => ['Camera B counts 30 people. VeriFaceX has 27 verified records.', 3],
            ]],
            ['Build an evidence kit', 'checklist', [], [
                'kit1' => ['Defend doorway-count accuracy.', 3, ['Manual crossing tally', 'Camera B event log', 'Sidebar screenshot']],
                'kit2' => ['Evaluate proxy-attendance protection.', 5, ['Authorized demo barcode', 'Equipment invoice', 'Verification outcomes for controlled identity trials']],
                'kit3' => ['Compare equipment and maintenance costs.', 6, ['Student roster', 'Camera purchase estimates', 'Inspection and replacement estimates']],
                'kit4' => ['Check performance during peak arrivals.', 3, ['Timed verification attempts', 'Observed queue lengths', 'Logo dimensions']],
                'kit5' => ['Evaluate campus deployment compatibility.', 5, ['Target workstation and browser test', 'Generic product brochure', 'Campus LAN connectivity check']],
                'kit6' => ['Evaluate recovery after a network outage.', 6, ['Normal dashboard screenshot', 'Outage drill record', 'Manual attendance reconciliation results']],
                'kit7' => ['Check role-based access to records.', 3, ['Student-role access result', 'Authorized staff access result', 'Webcam color settings']],
                'kit8' => ['Decide whether to scale to more rooms.', 5, ['Multi-room load results', 'Single camera photo', 'Processing and network capacity measurements']],
                'kit9' => ['Compare one-camera and two-camera setups fairly.', 6, ['Two unrelated trial procedures', 'Common acceptance criteria', 'Observations from both setups under the same conditions']],
                'kit10' => ['Explain what remains uncertain after a successful pilot.', 3, ['Trial conditions and sample size', 'Untested conditions such as crowded crossings', 'A guarantee of perfect accuracy']],
            ]],
        ];
    }

    private function evidenceOptions(array $items): array
    {
        $options = [];
        foreach (range(1, 7) as $mask) {
            $selected = [];
            foreach ($items as $index => $item) {
                if ($mask & (1 << $index)) {
                    $selected[] = $item;
                }
            }
            $options[$mask] = implode(', ', $selected);
        }

        return $options;
    }

    private function questions(): array
    {
        $questions = [];
        foreach ($this->rounds() as [, , $targets, $cards]) {
            foreach ($cards as $key => [$prompt, $correct]) {
                $questions[$key] = [$prompt, $targets, $correct];
            }
        }

        return $questions;
    }

    private function historicalQuestions(): array
    {
        $questions = $this->questions();
        foreach ($this->additionalRounds() as [, $type, $options, $cards]) {
            foreach ($cards as $key => [$prompt, $correct]) {
                $questions[$key] = [$prompt, $type === 'checklist' ? $this->evidenceOptions($cards[$key][2]) : $options, $correct];
            }
        }

        return $questions;
    }

    public function show(Request $request)
    {
        $submission = DB::table('camera_evaluation_submissions')->where('user_id', $request->user()->user_id)->first();

        return view('student.camera-evaluation', [
            'submission' => $submission,
            'rounds' => $this->rounds(),
            'maximum' => $submission ? count(json_decode($submission->answers, true)) : count($this->questions()),
        ]);
    }

    public function recordTabExit(Request $request)
    {
        $request->session()->increment('camera_evaluation.tab_exits');

        return response()->noContent();
    }

    public function store(Request $request)
    {
        $questions = $this->questions();
        $rules = [];
        foreach ($questions as $key => [, $options]) {
            $rules['answers.'.$key] = ['required', 'integer', Rule::in(array_keys($options))];
        }

        $data = $request->validate($rules);
        foreach (array_slice($this->rounds(), 1) as [, , , $cards]) {
            $placements = array_intersect_key($data['answers'], $cards);
            if (count(array_unique($placements)) !== count($cards)) {
                throw ValidationException::withMessages([
                    'answers.'.array_key_first($cards) => 'Use each destination once in this round.',
                ]);
            }
        }
        $answers = [];
        $score = 0;
        foreach ($questions as $key => [, , $correct]) {
            $answers[$key] = (int) $data['answers'][$key];
            $score += (int) ($answers[$key] === $correct);
        }

        $tabExits = (int) $request->session()->get('camera_evaluation.tab_exits', 0);

        DB::table('camera_evaluation_submissions')->insertOrIgnore([
            'user_id' => $request->user()->user_id,
            'answers' => json_encode($answers, JSON_THROW_ON_ERROR),
            'justification' => '',
            'raw_score' => $score,
            'tab_exits' => $tabExits,
            'score' => max(0, $score - $tabExits),
            'submitted_at' => now(),
        ]);

        return redirect()->route('student.camera-evaluation.show');
    }

    public function results()
    {
        $submissions = DB::table('camera_evaluation_submissions as submissions')
            ->join('users', 'users.user_id', '=', 'submissions.user_id')
            ->select('submissions.*', 'users.first_name', 'users.last_name')
            ->orderByDesc('submitted_at')
            ->orderByDesc('submissions.user_id')
            ->paginate(20);

        return view('admin.camera-evaluation-results', [
            'submissions' => $submissions,
            'questions' => $this->historicalQuestions(),
            'legacyQuestions' => self::LEGACY_QUESTIONS,
            'previousQuestions' => array_merge(...array_values(self::PREVIOUS_ROUNDS)),
        ]);
    }
}
