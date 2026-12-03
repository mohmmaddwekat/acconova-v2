<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Staff\StaffMonthlyEntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffSalaryChangeController extends Controller
{
    /**
     * Return the employee's current rate and auditable salary-change history.
     */
    public function index(
        Request $request,
        string $staff,
    ): JsonResponse {
        $member = StaffMember::findOrFail($staff);

        abort_unless(
            StaffController::canView($member),
            403,
        );

        $history = StaffEntry::where(
            'staff_member_id',
            $member->id,
        )
            ->where('kind', 'terms')
            ->latest('occurred_on')
            ->latest('id')
            ->get()
            ->filter(function (StaffEntry $entry): bool {
                $before = $entry->terms['before'] ?? null;
                $after = $entry->terms['after'] ?? null;

                if (! is_array($before) || ! is_array($after)) {
                    return false;
                }

                return (string) ($before['rate'] ?? '') !==
                    (string) ($after['rate'] ?? '')
                    || (string) ($before['basis'] ?? '') !==
                    (string) ($after['basis'] ?? '');
            })
            ->map(function (StaffEntry $entry): array {
                $before = $entry->terms['before'];
                $after = $entry->terms['after'];
                $oldRate = (float) ($before['rate'] ?? 0);
                $newRate = (float) ($after['rate'] ?? 0);

                return [
                    'id' => (int) $entry->id,
                    'effective_on' => (string) $entry->occurred_on,
                    'old_rate' => number_format($oldRate, 4, '.', ''),
                    'new_rate' => number_format($newRate, 4, '.', ''),
                    'difference' => number_format($newRate - $oldRate, 4, '.', ''),
                    'old_basis' => $before['basis'] ?? null,
                    'new_basis' => $after['basis'] ?? null,
                    'notes' => $entry->notes,
                    // Only changes made from the salary dialog can be corrected here; a profile edit changed more than the rate.
                    'editable' => (bool) ($entry->terms['salary_change'] ?? false),
                    'created_at' => $entry->created_at?->toISOString(),
                ];
            })
            ->values();

        return response()->json([
            'member' => [
                'id' => (int) $member->id,
                'name' => $member->name,
                'basis' => $member->basis,
                'rate' => (string) $member->rate,
                'currency' => $member->currency,
            ],
            'can_manage' => StaffController::canManage($member),
            'history' => $history,
        ]);
    }

    /**
     * Change the employee's rate and/or how they are paid (per piece, hour, day
     * or a monthly salary), preserving the old compensation snapshot in the
     * staff terms ledger. `effective_on` defaults to today for an ordinary
     * change, but can be backdated to correct historical steps (e.g. entering
     * "was 3500, became 4500 two months ago, became 5000 last month" one change
     * at a time). Only the change with the latest effective date updates the
     * employee's live terms; an earlier, backdated change is recorded purely as
     * history so it does not overwrite terms that are already correct.
     *
     * With `until_on` the change is temporary: the day after it the earlier
     * terms come back, recorded as a second entry. Either way, attendance-based
     * entitlements for every affected month are recalculated from the full,
     * corrected timeline afterwards.
     */
    public function store(
        Request $request,
        string $staff,
        StaffMonthlyEntitlementService $entitlements,
    ): JsonResponse {
        $data = $request->validate([
            'rate' => [
                'required',
                'numeric',
                'min:0',
                'max:999999',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],
            'basis' => [
                'nullable',
                Rule::in(['hour', 'day', 'month', 'piece']),
            ],
            'effective_on' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
            'until_on' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:effective_on',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        $member = DB::transaction(
            function () use ($request, $staff, $data): StaffMember {
                $member = StaffMember::lockForUpdate()->findOrFail($staff);

                abort_unless(
                    StaffController::canManage($member),
                    403,
                );

                $effectiveOn = (string) ($data['effective_on'] ?? today()->toDateString());

                abort_if(
                    $effectiveOn < substr((string) $member->started_on, 0, 10),
                    422,
                    'The effective date cannot be before the employee\'s start date.',
                );

                $changes = [
                    'rate' => number_format((float) $data['rate'], 4, '.', ''),
                ];

                if (filled($data['basis'] ?? null)) {
                    $changes['basis'] = (string) $data['basis'];
                }

                $notes = filled($data['notes'] ?? null)
                    ? trim((string) $data['notes'])
                    : 'Salary/rate adjustment';

                $previous = $this->termsBefore($member, $effectiveOn, $this->history($member));

                $this->record($request, $member, $effectiveOn, $changes, $notes, true);

                if (filled($data['until_on'] ?? null)) {
                    $revertOn = CarbonImmutable::parse((string) $data['until_on'])->addDay()->toDateString();

                    $this->record($request, $member->refresh(), $revertOn, [
                        'rate' => number_format((float) ($previous['rate'] ?? $member->rate), 4, '.', ''),
                        'basis' => (string) ($previous['basis'] ?? $member->basis),
                    ], 'Back to the earlier terms after the temporary change', false);
                }

                return $member->refresh();
            },
        );

        $entitlements->syncMember(
            $member,
            (int) $request->user()->id,
        );

        return response()->json([
            'data' => [
                'id' => (int) $member->id,
                'name' => $member->name,
                'rate' => (string) $member->rate,
                'basis' => (string) $member->basis,
                'currency' => $member->currency,
                'effective_on' => (string) ($data['effective_on'] ?? today()->toDateString()),
            ],
        ]);
    }

    /**
     * Fix a rate typed wrongly (2400 instead of 2000) without touching the date: the entry keeps its place in the
     * history, the next change (if any) now starts from the corrected rate, and when this is the latest change the
     * employee's current rate follows it.
     */
    public function update(
        Request $request,
        string $staff,
        string $entry,
        StaffMonthlyEntitlementService $entitlements,
    ): JsonResponse {
        $data = $request->validate([
            'rate' => [
                'required',
                'numeric',
                'min:0',
                'max:999999',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],
        ]);

        $member = DB::transaction(function () use ($staff, $entry, $data): StaffMember {
            [$member, $row, $next] = $this->lockedChange($staff, $entry);

            $terms = $row->terms;
            $oldRate = number_format((float) ($terms['after']['rate'] ?? 0), 4, '.', '');
            $newRate = number_format((float) $data['rate'], 4, '.', '');

            $terms['after']['rate'] = $newRate;
            $row->update(['terms' => $terms]);

            if ($next) {
                $nextTerms = $next->terms;

                if (number_format((float) ($nextTerms['before']['rate'] ?? 0), 4, '.', '') === $oldRate) {
                    $nextTerms['before']['rate'] = $newRate;
                    $next->update(['terms' => $nextTerms]);
                }
            } else {
                $member->update(['rate' => $newRate]);
            }

            return $member->refresh();
        });

        $entitlements->syncMember($member, (int) $request->user()->id);

        return response()->json(['data' => ['id' => (int) $member->id, 'rate' => (string) $member->rate, 'basis' => (string) $member->basis]]);
    }

    /**
     * Cancel a salary change recorded by mistake. The terms before it apply again, the next change (if any) starts
     * from them, and when this was the latest change the employee's current rate and pay type go back too.
     */
    public function destroy(
        Request $request,
        string $staff,
        string $entry,
        StaffMonthlyEntitlementService $entitlements,
    ): JsonResponse {
        $member = DB::transaction(function () use ($staff, $entry): StaffMember {
            [$member, $row, $next] = $this->lockedChange($staff, $entry);

            $before = $row->terms['before'] ?? [];

            if ($next) {
                $nextTerms = $next->terms;
                $nextTerms['before']['rate'] = $before['rate'] ?? $nextTerms['before']['rate'] ?? $member->rate;
                $nextTerms['before']['basis'] = $before['basis'] ?? $nextTerms['before']['basis'] ?? $member->basis;
                $next->update(['terms' => $nextTerms]);
            } else {
                $member->update([
                    'rate' => number_format((float) ($before['rate'] ?? $member->rate), 4, '.', ''),
                    'basis' => (string) ($before['basis'] ?? $member->basis),
                ]);
            }

            $row->delete();

            return $member->refresh();
        });

        $entitlements->syncMember($member, (int) $request->user()->id);

        return response()->json(['data' => ['id' => (int) $member->id, 'rate' => (string) $member->rate, 'basis' => (string) $member->basis]]);
    }

    /**
     * The employee (locked), one of their salary-dialog changes, and the change that follows it in time.
     *
     * @return array{0: StaffMember, 1: StaffEntry, 2: ?StaffEntry}
     */
    private function lockedChange(string $staff, string $entry): array
    {
        $member = StaffMember::lockForUpdate()->findOrFail($staff);

        abort_unless(StaffController::canManage($member), 403);

        $history = $this->history($member)->values();
        $index = $history->search(fn (StaffEntry $item): bool => (string) $item->id === $entry);

        abort_if($index === false, 404);

        $row = $history[$index];

        abort_unless((bool) ($row->terms['salary_change'] ?? false), 422, 'Only a salary change recorded from the salary window can be corrected here.');

        return [$member, $row, $history[$index + 1] ?? null];
    }

    /**
     * Writes one terms entry. The live employee row only follows the change
     * with the latest effective date; a backdated one is kept as history.
     *
     * @param  array{rate: string, basis?: string}  $changes
     */
    private function record(
        Request $request,
        StaffMember $member,
        string $effectiveOn,
        array $changes,
        string $notes,
        bool $mustDiffer,
    ): void {
        $history = $this->history($member);
        $prior = $this->termsBefore($member, $effectiveOn, $history);
        $same = (string) ($prior['rate'] ?? '') !== ''
            && number_format((float) $prior['rate'], 4, '.', '') === $changes['rate']
            && (! isset($changes['basis']) || (string) ($prior['basis'] ?? '') === $changes['basis']);

        if ($same) {
            if ($mustDiffer) {
                throw ValidationException::withMessages([
                    'rate' => [
                        'The new salary/rate must be different from the rate already in effect on that date.',
                    ],
                ]);
            }

            return;
        }

        $latestKnownDate = (string) ($history->last()?->occurred_on ?? '0000-00-00');
        $isLatest = substr($latestKnownDate, 0, 10) <= $effectiveOn;

        // A change dated in the future is only recorded: the nightly sync moves the employee row when its day arrives.
        if ($isLatest && $effectiveOn <= today()->toDateString()) {
            $before = $member->toArray();
            $member->update($changes);
            $member->refresh();
            $after = $member->toArray();
        } else {
            // A backdated correction: keep the live terms untouched because a
            // later, already-recorded change still applies going forward.
            $before = $prior;
            $after = [...$prior, ...$changes];
        }

        StaffEntry::create([
            'staff_member_id' => $member->id,
            'created_by' => $request->user()->id,
            'request_id' => (string) Str::uuid(),
            'kind' => 'terms',
            'occurred_on' => $effectiveOn,
            'amount' => 0,
            'notes' => $notes,
            'terms' => [
                'before' => $before,
                'after' => $after,
                'salary_change' => true,
            ],
        ]);
    }

    /** @return Collection<int, StaffEntry> */
    private function history(StaffMember $member): Collection
    {
        return StaffEntry::where('staff_member_id', $member->id)
            ->where('kind', 'terms')
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * The full terms that were in effect the moment before `$date`, following
     * the existing terms history. Used to validate that a change really
     * differs and, for a backdated change, as the "before" snapshot.
     *
     * @param  Collection<int, StaffEntry>  $history
     * @return array<string, mixed>
     */
    private function termsBefore(StaffMember $member, string $date, Collection $history): array
    {
        $terms = $history->first()?->terms['before'] ?? $member->toArray();

        foreach ($history as $change) {
            if (substr((string) $change->occurred_on, 0, 10) < $date) {
                $terms = $change->terms['after'] ?? $terms;
            }
        }

        return is_array($terms) ? $terms : $member->toArray();
    }
}
