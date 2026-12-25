<?php

namespace App\Actions\Production;

use App\Models\ProductionRun;
use App\Models\User;
use App\Services\Production\ProductionRunService;
use Illuminate\Support\Facades\DB;

class CorrectProductionRun
{
    public function __construct(private ProductionRunService $runs) {}

    /**
     * Reverse a production run and post its replacement in one transaction,
     * so both succeed or neither does.
     *
     * @param  array<string, mixed>  $data  validated correction input
     */
    public function execute(User $user, int|string $runId, array $data): ProductionRun
    {
        $actor = (int) $user->id;

        return DB::transaction(function () use ($runId, $data, $actor): ProductionRun {
            $original = ProductionRun::query()->lockForUpdate()->findOrFail($runId);
            $this->runs->reverseRun($original, (int) $data['expected_revision'], $data['reason'], $actor);
            $draft = $this->runs->createDraft([
                ...$data,
                'note' => trim('Correction of '.$original->run_number."\n".($data['note'] ?? '')),
            ], $actor);

            return $this->runs->post($draft, $draft->revision, $actor);
        }, 3);
    }
}
