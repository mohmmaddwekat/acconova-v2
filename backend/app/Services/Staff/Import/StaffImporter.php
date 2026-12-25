<?php

namespace App\Services\Staff\Import;

use App\Models\Department;
use App\Models\Membership;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Staff\StaffMonthlyEntitlementService;
use App\Support\InventoryQuantity as Decimal;
use App\Support\Parsing\ImportValue;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Imports employees, attendance and payroll rows. Holds the per-request lookup caches those imports share.
 */
class StaffImporter
{
    /** @var array<string, StaffMember|null> */
    private array $memberLookupCache = [];

    /** @var array<string, list<StaffMember>>|null */
    private ?array $normalizedNameIndex = null;

    /** @var array<int, Collection<int, StaffEntry>> */
    private array $termsHistoryCache = [];

    /** @var array<string, StaffEntry|null> */
    private array $attendanceEntryCache = [];

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function importEmployees(array $rows, array $data): array
    {
        $mapping = $data['mapping'];
        app(StaffImportNormalizer::class)->requireMappings($mapping, ['name', 'basis', 'rate', 'started_on']);

        $currency = app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS';
        $duplicateStrategy = $data['duplicate_strategy'] ?? 'skip';
        $matchBy = $data['match_by'] ?? 'phone';
        $createDepartments = (bool) ($data['create_departments'] ?? false);
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use (
            $rows,
            $mapping,
            $currency,
            $duplicateStrategy,
            $matchBy,
            $createDepartments,
            &$created,
            &$updated,
            &$skipped,
            &$errors,
        ): void {
            foreach ($rows as $index => $row) {
                try {
                    $name = trim((string) app(StaffImportNormalizer::class)->mapped($row, $mapping, 'name'));
                    $basis = app(StaffImportNormalizer::class)->normalizeBasis(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'basis'));
                    $rate = ImportValue::decimal(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'rate'));
                    $startedOn = ImportValue::date(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'started_on'));

                    if ($name === '' || $basis === null || $rate === null || $startedOn === null) {
                        throw new RuntimeException('Name, pay basis, rate, and start date are required.');
                    }

                    $phone = ImportValue::stringOrNull(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'phone'));
                    $email = strtolower((string) (ImportValue::stringOrNull(
                        app(StaffImportNormalizer::class)->mapped($row, $mapping, 'email')
                    ) ?? ''));
                    $matchValue = match ($matchBy) {
                        'email' => $email,
                        'name' => $name,
                        default => $phone ?? '',
                    };
                    $existing = $matchValue !== '' ? $this->findMember($matchBy, $matchValue) : null;

                    if ($existing && $duplicateStrategy === 'skip') {
                        $skipped++;

                        continue;
                    }

                    $departmentId = $this->departmentId(
                        ImportValue::stringOrNull(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'department')),
                        $createDepartments,
                    );
                    $userId = null;

                    if ($email !== '') {
                        $membership = Membership::query()
                            ->whereHas('user', fn ($query) => $query->where('email', $email))
                            ->first();
                        $userId = $membership?->user_id;
                    }

                    $payload = [
                        'name' => $name,
                        'job_title' => ImportValue::stringOrNull(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'job_title')),
                        'phone' => $phone,
                        'user_id' => $userId,
                        'department_id' => $departmentId,
                        'basis' => $basis,
                        'unit' => ImportValue::stringOrNull(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'unit')),
                        'rate' => $rate,
                        'monthly_allowance' => ImportValue::decimal(
                            app(StaffImportNormalizer::class)->mapped($row, $mapping, 'monthly_allowance')
                        ) ?? '0',
                        'currency' => $currency,
                        'started_on' => $startedOn,
                        'active' => app(StaffImportNormalizer::class)->boolean(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'active'), true),
                    ];

                    if ($existing) {
                        $existing->update($payload);
                        $updated++;
                    } else {
                        StaffMember::create($payload);
                        $created++;
                    }
                } catch (Throwable $exception) {
                    $skipped++;
                    app(StaffImportNormalizer::class)->pushError($errors, $index + 2, $exception->getMessage());
                }
            }
        });

        return [
            'type' => 'employees',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function importAttendance(Request $request, array $rows, array $data): array
    {
        $mapping = $data['mapping'];
        app(StaffImportNormalizer::class)->requireMappings($mapping, ['employee', 'occurred_on', 'status']);

        $matchBy = $data['match_by'] ?? 'name';
        $strategy = $data['duplicate_strategy'] ?? 'skip';
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $existingAttendances = $this->preloadAttendanceState($rows, $mapping, $matchBy);
        $touchedMembers = [];

        DB::transaction(function () use (
            $request,
            $rows,
            $mapping,
            $matchBy,
            $strategy,
            &$existingAttendances,
            &$created,
            &$updated,
            &$skipped,
            &$errors,
            &$touchedMembers,
        ): void {
            foreach ($rows as $index => $row) {
                try {
                    $identifier = trim((string) app(StaffImportNormalizer::class)->mapped($row, $mapping, 'employee'));
                    $member = $this->findMember($matchBy, $identifier);

                    if (! $member) {
                        throw new RuntimeException(
                            'Employee "'.$identifier.'" could not be matched. Check the employee name or selected matching field.'
                        );
                    }

                    $date = ImportValue::date(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'occurred_on'));
                    $status = app(StaffImportNormalizer::class)->normalizeAttendanceStatus(
                        app(StaffImportNormalizer::class)->mapped($row, $mapping, 'status')
                    );

                    if ($date === null || $status === null) {
                        throw new RuntimeException('Attendance date and status are required.');
                    }

                    $terms = $this->termsAt($member, $date);
                    $basis = (string) ($terms['basis'] ?? $member->basis);
                    $quantity = $this->attendanceQuantity(
                        $status,
                        $basis,
                        ImportValue::decimal(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'quantity')),
                    );
                    $overtimeHours = ImportValue::decimal(
                        app(StaffImportNormalizer::class)->mapped($row, $mapping, 'overtime_hours')
                    ) ?? '0.0000';
                    $overtimeRate = ImportValue::decimal(
                        app(StaffImportNormalizer::class)->mapped($row, $mapping, 'overtime_rate')
                    ) ?? '0.0000';

                    if ($status !== 'present' && Decimal::toUnits($overtimeHours) > 0) {
                        throw new RuntimeException('Overtime cannot be recorded for an absence or holiday.');
                    }

                    $attendanceKey = $this->attendanceKey((int) $member->id, $date);
                    $existing = $existingAttendances[$attendanceKey] ?? null;

                    if ($existing && $strategy === 'skip') {
                        $this->syncAttendanceLedger($request, $member, (int) $existing->id, [
                            'occurred_on' => (string) $existing->occurred_on,
                            'status' => (string) $existing->status,
                            'quantity' => (string) $existing->quantity,
                            'overtime_hours' => (string) $existing->overtime_hours,
                            'overtime_rate' => (string) $existing->overtime_rate,
                            'notes' => $existing->notes,
                        ]);
                        $skipped++;

                        continue;
                    }

                    $payload = [
                        'organization_id' => app(TenantContext::class)->id(),
                        'staff_member_id' => $member->id,
                        'created_by' => $request->user()->id,
                        'occurred_on' => $date,
                        'status' => $status,
                        'quantity' => $quantity,
                        'overtime_hours' => $overtimeHours,
                        'overtime_rate' => $overtimeRate,
                        'notes' => ImportValue::stringOrNull(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'notes')),
                        'updated_at' => now(),
                    ];

                    if ($existing) {
                        DB::table('staff_attendances')->where('id', $existing->id)->update($payload);
                        $attendanceId = (int) $existing->id;
                        $updated++;
                    } else {
                        $payload['created_at'] = now();
                        $attendanceId = (int) DB::table('staff_attendances')->insertGetId($payload);
                        $this->attendanceEntryCache[$this->attendanceEntryKey((int) $member->id, $attendanceId, 'work')] = null;
                        $this->attendanceEntryCache[$this->attendanceEntryKey((int) $member->id, $attendanceId, 'overtime')] = null;
                        $created++;
                    }

                    $existingAttendances[$attendanceKey] = (object) [
                        'id' => $attendanceId,
                        ...$payload,
                    ];

                    $this->syncAttendanceLedger($request, $member, $attendanceId, $payload);
                    $touchedMembers[(int) $member->id] = $member;
                } catch (Throwable $exception) {
                    $skipped++;
                    app(StaffImportNormalizer::class)->pushError($errors, $index + 2, $exception->getMessage());
                }
            }
        });

        // Monthly salary is derived from attendance and is not written row by
        // row, so refresh it once per affected employee after the import.
        $entitlements = app(StaffMonthlyEntitlementService::class);

        foreach ($touchedMembers as $member) {
            $entitlements->syncMember($member, (int) $request->user()->id);
        }

        return [
            'type' => 'attendance',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function importPayroll(Request $request, array $rows, array $data): array
    {
        $mapping = $data['mapping'];
        app(StaffImportNormalizer::class)->requireMappings($mapping, ['employee', 'kind', 'occurred_on', 'amount']);

        $matchBy = $data['match_by'] ?? 'name';
        $created = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use (
            $request,
            $rows,
            $mapping,
            $matchBy,
            &$created,
            &$skipped,
            &$errors,
        ): void {
            foreach ($rows as $index => $row) {
                try {
                    $identifier = trim((string) app(StaffImportNormalizer::class)->mapped($row, $mapping, 'employee'));
                    $member = $this->findMember($matchBy, $identifier);

                    if (! $member) {
                        throw new RuntimeException(
                            'Employee "'.$identifier.'" could not be matched. Check the employee name or selected matching field.'
                        );
                    }

                    $kind = app(StaffImportNormalizer::class)->normalizeEntryKind(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'kind'));
                    $date = ImportValue::date(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'occurred_on'));
                    $amount = ImportValue::decimal(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'amount'));

                    if ($kind === null || $date === null || $amount === null) {
                        throw new RuntimeException('Payroll kind, date, and amount are required.');
                    }

                    $numericAmount = abs((float) $amount);
                    if ($numericAmount <= 0) {
                        throw new RuntimeException('Amount must be greater than zero.');
                    }
                    if (in_array($kind, ['deduction', 'payment', 'advance'], true)) {
                        $numericAmount = -$numericAmount;
                    }

                    $quantity = ImportValue::decimal(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'quantity'));
                    $rate = ImportValue::decimal(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'rate'));
                    $notes = ImportValue::stringOrNull(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'notes'))
                        ?? 'Imported from legacy employee data';
                    $normalizedAmount = number_format($numericAmount, 4, '.', '');

                    $duplicate = StaffEntry::query()
                        ->where('staff_member_id', $member->id)
                        ->where('kind', $kind)
                        ->whereDate('occurred_on', $date)
                        ->where('amount', $normalizedAmount)
                        ->where('notes', $notes)
                        ->exists();

                    if ($duplicate) {
                        $skipped++;

                        continue;
                    }

                    StaffEntry::create([
                        'staff_member_id' => $member->id,
                        'created_by' => $request->user()->id,
                        'request_id' => Str::uuid()->toString(),
                        'kind' => $kind,
                        'occurred_on' => $date,
                        'quantity' => $quantity,
                        'rate' => $rate,
                        'amount' => $normalizedAmount,
                        'notes' => $notes,
                        'terms' => [
                            'basis' => $member->basis,
                            'unit' => $member->unit,
                            'currency' => $member->currency,
                            'monthly_allowance' => $member->monthly_allowance,
                            'imported' => true,
                        ],
                    ]);
                    $created++;
                } catch (Throwable $exception) {
                    $skipped++;
                    app(StaffImportNormalizer::class)->pushError($errors, $index + 2, $exception->getMessage());
                }
            }
        });

        return [
            'type' => 'payroll',
            'created' => $created,
            'updated' => 0,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    public function findMember(string $matchBy, string $value): ?StaffMember
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $cacheKey = $matchBy.'|'.mb_strtolower($value);
        if (array_key_exists($cacheKey, $this->memberLookupCache)) {
            return $this->memberLookupCache[$cacheKey];
        }

        $query = StaffMember::query();
        if ($matchBy === 'email') {
            $email = strtolower($value);
            $query->whereHas('user', fn ($builder) => $builder->where('email', $email));
        } else {
            $query->where($matchBy, $value);
        }

        $matches = $query->limit(2)->get();
        if ($matches->count() > 1) {
            throw new RuntimeException('More than one employee matched this identifier.');
        }
        if ($matches->isNotEmpty() || $matchBy !== 'name') {
            return $this->memberLookupCache[$cacheKey] = $matches->first();
        }

        if ($this->normalizedNameIndex === null) {
            $this->normalizedNameIndex = [];
            foreach (StaffMember::query()->get() as $member) {
                $normalizedMemberName = app(StaffImportNormalizer::class)->normalizePersonName((string) $member->name);
                $this->normalizedNameIndex[$normalizedMemberName] ??= [];
                $this->normalizedNameIndex[$normalizedMemberName][] = $member;
            }
        }

        $normalized = app(StaffImportNormalizer::class)->normalizePersonName($value);
        $normalizedMatches = $this->normalizedNameIndex[$normalized] ?? [];

        if (count($normalizedMatches) > 1) {
            throw new RuntimeException('More than one employee matched this normalized name.');
        }

        return $this->memberLookupCache[$cacheKey] = ($normalizedMatches[0] ?? null);
    }

    public function departmentId(?string $name, bool $create): ?int
    {
        if ($name === null || $name === '') {
            return null;
        }

        $department = Department::query()->where('name', $name)->first();
        if (! $department && $create) {
            $department = Department::create(['name' => $name]);
        }
        if (! $department) {
            throw new RuntimeException('Department "'.$name.'" does not exist.');
        }

        return (int) $department->id;
    }

    public function directory(Request $request): string
    {
        return storage_path(
            'app/private/staff-imports/'
            .app(TenantContext::class)->id()
            .'/'
            .$request->user()->id
        );
    }

    /**
     * Load existing attendance and its generated ledger rows in batches before
     * the import loop. This avoids several SQL queries for every spreadsheet row.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $mapping
     * @return array<string, object>
     */
    public function preloadAttendanceState(array $rows, array $mapping, string $matchBy): array
    {
        $memberIds = [];
        $dates = [];

        foreach ($rows as $row) {
            try {
                $identifier = trim((string) app(StaffImportNormalizer::class)->mapped($row, $mapping, 'employee'));
                $member = $this->findMember($matchBy, $identifier);
                $date = ImportValue::date(app(StaffImportNormalizer::class)->mapped($row, $mapping, 'occurred_on'));

                if ($member && $date !== null) {
                    $memberIds[(int) $member->id] = (int) $member->id;
                    $dates[$date] = $date;
                }
            } catch (Throwable) {
                // The main import loop will report the row-level validation error.
            }
        }

        if ($memberIds === [] || $dates === []) {
            return [];
        }

        $existing = [];
        $memberIdList = array_values($memberIds);

        foreach (array_chunk(array_values($dates), 500) as $dateChunk) {
            $records = DB::table('staff_attendances')
                ->whereIn('staff_member_id', $memberIdList)
                ->whereIn('occurred_on', $dateChunk)
                ->get();

            foreach ($records as $attendance) {
                $date = substr((string) $attendance->occurred_on, 0, 10);
                $existing[$this->attendanceKey((int) $attendance->staff_member_id, $date)] = $attendance;
            }
        }

        $attendanceIds = array_values(array_unique(array_map(
            static fn (object $attendance): int => (int) $attendance->id,
            array_values($existing),
        )));

        foreach ($existing as $attendance) {
            $memberId = (int) $attendance->staff_member_id;
            $attendanceId = (int) $attendance->id;
            $this->attendanceEntryCache[$this->attendanceEntryKey($memberId, $attendanceId, 'work')] = null;
            $this->attendanceEntryCache[$this->attendanceEntryKey($memberId, $attendanceId, 'overtime')] = null;
        }

        foreach (array_chunk($attendanceIds, 500) as $attendanceIdChunk) {
            $entries = StaffEntry::withTrashed()
                ->whereIn('staff_member_id', $memberIdList)
                ->whereIn('kind', ['work', 'overtime'])
                ->whereIn('terms->attendance_id', $attendanceIdChunk)
                ->get();

            foreach ($entries as $entry) {
                $attendanceId = (int) ($entry->terms['attendance_id'] ?? 0);
                if ($attendanceId <= 0) {
                    continue;
                }
                $this->attendanceEntryCache[
                    $this->attendanceEntryKey((int) $entry->staff_member_id, $attendanceId, (string) $entry->kind)
                ] = $entry;
            }
        }

        return $existing;
    }

    public function attendanceKey(int $memberId, string $date): string
    {
        return $memberId.'|'.$date;
    }

    public function attendanceEntryKey(int $memberId, int $attendanceId, string $kind): string
    {
        return $memberId.'|'.$attendanceId.'|'.$kind;
    }

    /**
     * Keep the payroll ledger derived from one attendance row in sync.
     * Re-importing the same employee/date updates the existing derived entry
     * instead of creating a second entitlement.
     *
     * @param  array<string, mixed>  $attendance
     */
    public function syncAttendanceLedger(
        Request $request,
        StaffMember $member,
        int $attendanceId,
        array $attendance,
    ): void {
        $date = substr((string) $attendance['occurred_on'], 0, 10);
        $terms = $this->termsAt($member, $date);
        $basis = (string) ($terms['basis'] ?? $member->basis);
        $rate = (string) ($terms['rate'] ?? $member->rate);
        $status = (string) $attendance['status'];
        $quantity = (string) ($attendance['quantity'] ?? '0');
        $notes = ImportValue::stringOrNull($attendance['notes'] ?? null) ?? 'Imported attendance';

        $work = $this->attendanceEntry($member, $attendanceId, 'work');

        if ($status === 'present' && $basis !== 'month' && Decimal::toUnits($quantity) > 0) {
            $amount = intdiv(
                Decimal::toUnits($quantity) * Decimal::toUnits($rate) + 5000,
                10000,
            );

            $this->saveAttendanceEntry(
                $request,
                $member,
                $work,
                $attendanceId,
                'work',
                $date,
                $quantity,
                $rate,
                $amount,
                $notes,
                ['basis' => $basis],
            );
        } elseif ($work) {
            $work->delete();
        }

        $overtimeHours = (string) ($attendance['overtime_hours'] ?? '0');
        $overtimeRate = (string) ($attendance['overtime_rate'] ?? '0');
        $overtime = $this->attendanceEntry($member, $attendanceId, 'overtime');

        if (
            $status === 'present'
            && Decimal::toUnits($overtimeHours) > 0
            && Decimal::toUnits($overtimeRate) > 0
        ) {
            $amount = intdiv(
                Decimal::toUnits($overtimeHours) * Decimal::toUnits($overtimeRate) + 5000,
                10000,
            );

            $this->saveAttendanceEntry(
                $request,
                $member,
                $overtime,
                $attendanceId,
                'overtime',
                $date,
                $overtimeHours,
                $overtimeRate,
                $amount,
                $notes,
                [],
            );
        } elseif ($overtime) {
            $overtime->delete();
        }
    }

    public function attendanceEntry(
        StaffMember $member,
        int $attendanceId,
        string $kind,
    ): ?StaffEntry {
        $cacheKey = $this->attendanceEntryKey((int) $member->id, $attendanceId, $kind);

        if (array_key_exists($cacheKey, $this->attendanceEntryCache)) {
            return $this->attendanceEntryCache[$cacheKey];
        }

        return $this->attendanceEntryCache[$cacheKey] = StaffEntry::withTrashed()
            ->where('staff_member_id', $member->id)
            ->where('kind', $kind)
            ->where('terms->attendance_id', $attendanceId)
            ->first();
    }

    /** @param  array<string, mixed>  $extraTerms */
    public function saveAttendanceEntry(
        Request $request,
        StaffMember $member,
        ?StaffEntry $entry,
        int $attendanceId,
        string $kind,
        string $date,
        string $quantity,
        string $rate,
        int $amount,
        string $notes,
        array $extraTerms,
    ): void {
        $payload = [
            'kind' => $kind,
            'occurred_on' => $date,
            'quantity' => $quantity,
            'rate' => $rate,
            'amount' => Decimal::fromUnits($amount),
            'notes' => $notes,
            'terms' => [
                'attendance_id' => $attendanceId,
                'currency' => $member->currency,
                'imported' => true,
                ...$extraTerms,
            ],
        ];
        $cacheKey = $this->attendanceEntryKey((int) $member->id, $attendanceId, $kind);

        if ($entry) {
            if ($entry->trashed()) {
                $entry->restore();
            }
            $entry->update($payload);
            $this->attendanceEntryCache[$cacheKey] = $entry;

            return;
        }

        $this->attendanceEntryCache[$cacheKey] = StaffEntry::create([
            ...$payload,
            'staff_member_id' => $member->id,
            'created_by' => $request->user()->id,
            'request_id' => (string) Str::uuid(),
        ]);
    }

    /** @return array<string, mixed> */
    public function termsAt(StaffMember $member, string $date): array
    {
        $memberId = (int) $member->id;
        if (! array_key_exists($memberId, $this->termsHistoryCache)) {
            $this->termsHistoryCache[$memberId] = StaffEntry::where('staff_member_id', $memberId)
                ->where('kind', 'terms')
                ->orderBy('occurred_on')
                ->orderBy('id')
                ->get();
        }

        $history = $this->termsHistoryCache[$memberId];
        $terms = $history->first()?->terms['before'] ?? $member->toArray();

        foreach ($history as $change) {
            if (substr((string) $change->occurred_on, 0, 10) <= $date) {
                $terms = $change->terms['after'] ?? $terms;
            }
        }

        return $terms;
    }

    public function attendanceQuantity(string $status, string $basis, ?string $quantity): string
    {
        if ($status !== 'present') {
            return '0.0000';
        }

        if (in_array($basis, ['day', 'month'], true)) {
            return '1.0000';
        }

        $quantity ??= '0.0000';

        if (Decimal::toUnits($quantity) <= 0) {
            throw new RuntimeException('Attendance quantity/hours are required for a present employee.');
        }

        return $quantity;
    }
}
