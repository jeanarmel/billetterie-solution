<?php

namespace App\Http\Resources\V1;

use Illuminate\Bus\Batch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Avancement du lot de remboursements.
 *
 * @mixin Batch
 */
class CancellationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'batch_id' => $this->id,
            'total' => $this->totalJobs,
            'processed' => $this->processedJobs(),
            'failed' => $this->failedJobs,
            'pending' => $this->pendingJobs,
            // Un lot vide (aucune commande payée) n'est jamais marqué terminé par Laravel
            'progress' => $this->totalJobs === 0 ? 100 : $this->progress(),
            'finished' => $this->totalJobs === 0 || $this->finished(),
            'created_at' => $this->createdAt->toIso8601String(),
            'finished_at' => $this->finishedAt?->toIso8601String(),
        ];
    }
}
