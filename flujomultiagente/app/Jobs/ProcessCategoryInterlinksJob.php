<?php

namespace App\Jobs;

use App\Ai\DTO\InterlinkTrackConfig;
use App\Ai\Services\GenerateCategoryInterlinksService;
use App\Models\InterlinkRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Procesa un track de interlinking en segundo plano.
 *
 * Ejecuta el pipeline completo (orden + hooks + persistencia) sin bloquear
 * peticiones HTTP. Diseñado para correr en una cola dedicada 'ai'.
 */
class ProcessCategoryInterlinksJob implements ShouldQueue
{
    use Queueable;

    public $timeout = 1800;

    public $tries = 1;

    public function __construct(
        public InterlinkRun $run,
    ) {
        $this->onQueue('ai');
    }

    public function handle(GenerateCategoryInterlinksService $service): void
    {
        $this->run->update([
            'status' => InterlinkRun::STATUS_PROCESSING,
            'started_at' => now(),
        ]);

        $config = InterlinkTrackConfig::fromRun($this->run);

        $totalPosts = $config->rootPostId !== null ? 1 : 0;

        $service($config, function (string $step, int $processed, int $total, string $message) use (&$totalPosts): void {
            $this->run->increment('processed_posts');

            if ($total > 0) {
                $totalPosts = $total;
            }

            $this->run->update([
                'total_posts' => $totalPosts,
                'current_step' => "$step: $message",
            ]);
        });

        $this->run->update([
            'status' => InterlinkRun::STATUS_COMPLETED,
            'finished_at' => now(),
            'processed_posts' => $this->run->processed_posts,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->run->update([
            'status' => InterlinkRun::STATUS_FAILED,
            'finished_at' => now(),
            'error_message' => $exception->getMessage(),
        ]);
    }
}
