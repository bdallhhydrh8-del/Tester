<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TesterController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $filters = $request->validate([
            'project_id' => 'sometimes|integer',
            'invitation_id' => 'sometimes|integer',
            'device_type' => 'sometimes|in:phone,tablet,desktop',
            'tester_status' => 'sometimes|in:not_started,in_progress,finished,ended_early',
        ]);

        // column in project_accesses => requested value (only the filters that were sent)
        $accessFilters = array_filter([
            'project_id' => $filters['project_id'] ?? null,
            'invitation_id' => $filters['invitation_id'] ?? null,
            'device_type' => $filters['device_type'] ?? null,
            'status' => $filters['tester_status'] ?? null,
        ], fn ($value) => $value !== null);

        $testers = User::where('role', Role::Tester->value)
            ->select(['id', 'name', 'phone', 'tester_number', 'last_login_at', 'created_at'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $q->orWhere('tester_number', (int) $search);
                    }
                });
            })
            ->when($accessFilters !== [], function ($query) use ($accessFilters) {
                // one attempt must match every filter that was sent
                $query->whereExists(function ($sub) use ($accessFilters) {
                    $sub->selectRaw('1')
                        ->from('project_accesses as pa')
                        ->whereColumn('pa.tester_id', 'users.id');

                    foreach ($accessFilters as $column => $value) {
                        $sub->where("pa.{$column}", $value);
                    }
                });
            })
            ->orderBy('tester_number')
            ->paginate($this->perPage($request));

        return response()->json($testers);
    }

    public function show(int $id)
    {
        $tester = $this->findTester($id);

        $invitations = DB::table('invitation_testers')
            ->join('invitations', 'invitations.id', '=', 'invitation_testers.invitation_id')
            ->where('invitation_testers.tester_id', $tester->id)
            ->select('invitations.id', 'invitations.name', 'invitation_testers.joined_at')
            ->get();

        // One row per attempt. The attempt number counts each project's attempts for this tester (1, 2, 3 ...).
        $attempts = [];

        $accesses = DB::table('project_accesses as pa')
            ->join('projects as p', 'p.id', '=', 'pa.project_id')
            ->leftJoin('invitations as i', 'i.id', '=', 'pa.invitation_id')
            ->where('pa.tester_id', $tester->id)
            ->orderBy('pa.id')
            ->select([
                'pa.id',
                'pa.project_id',
                'p.name as project_name',
                'p.type as project_type',
                'pa.invitation_id',
                'i.name as link_name',
                'pa.status',
                'pa.device_type',
                'pa.browser',
                'pa.os',
                'pa.started_at',
                'pa.finished_at',
                'pa.last_opened_at',
                DB::raw('(select count(*) from responses r where r.project_access_id = pa.id and r.submitted_at is not null) as answered_count'),
                DB::raw('(select count(*) from cards c where c.project_id = pa.project_id and c.deleted_at is null) as tasks_total'),
            ])
            ->get()
            ->map(function ($a) use (&$attempts) {
                $attempts[$a->project_id] = ($attempts[$a->project_id] ?? 0) + 1;
                $a->attempt = $attempts[$a->project_id];
                $a->answered_count = (int) $a->answered_count;
                $a->tasks_total = (int) $a->tasks_total;

                return $a;
            })
            ->values();

        return response()->json(['data' => [
            'id' => $tester->id,
            'name' => $tester->name,
            'phone' => $tester->phone,
            'tester_number' => $tester->tester_number,
            'last_login_at' => $tester->last_login_at,
            'created_at' => $tester->created_at,
            'invitations' => $invitations,
            'accesses' => $accesses,
        ]]);
    }


    public function update(Request $request, int $id)
    {
        $tester = $this->findTester($id);

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'phone' => 'sometimes|required|string|max:30',
        ]);

        if (array_key_exists('name', $data)) {
            $data['name'] = trim($data['name']);
        }

        if (array_key_exists('phone', $data)) {
            $phone = PhoneNormalizer::normalize($data['phone']);

            if ($phone === null) {
                return response()->json([
                    'message' => 'Enter a valid Yemeni mobile number.',
                    'code' => 'invalid_phone',
                    'errors' => ['phone' => ['Enter a valid Yemeni mobile number.']],
                ], 422);
            }

            if (User::where('phone', $phone)->where('id', '!=', $tester->id)->exists()) {
                return response()->json([
                    'message' => 'This number belongs to another tester.',
                    'code' => 'phone_registered',
                ], 409);
            }

            $data['phone'] = $phone;
        }

        $tester->update($data);

        return response()->json(['data' => $tester->fresh(), 'message' => 'Tester updated.']);
    }

    private function findTester(int $id): User
    {
        return User::where('role', Role::Tester->value)->findOrFail($id);
    }

    private function perPage(Request $request): int
    {
        $number = $request->integer('per_page', 20);

        return $number < 1 ? 20 : min($number, 100);
    }
}
