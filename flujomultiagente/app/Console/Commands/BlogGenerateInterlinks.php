<?php

namespace App\Console\Commands;

use App\Ai\DTO\InterlinkTrackConfig;
use App\Jobs\ProcessCategoryInterlinksJob;
use App\Models\Category;
use App\Models\InterlinkRun;
use Illuminate\Console\Command;

/**
 * Genera los interlinks de una categoría mediante el pipeline de IA local.
 *
 * Ejemplos:
 *   php artisan blog:generate-interlinks 12 laravel-base --lang=es
 *   php artisan blog:generate-interlinks 12 laravel-base --include-tag=5 --exclude-tags=7,9 --root-post=100 --auto-approve --sync
 */
class BlogGenerateInterlinks extends Command
{
    protected $signature = 'blog:generate-interlinks
        {category : ID de la categoría}
        {track : Slug del track (ej. laravel-base)}
        {--include-tag= : ID del tag requerido (posts que DEBEN tenerlo)}
        {--exclude-tags= : IDs de tags a excluir separados por coma}
        {--root-post= : ID del post raíz obligatorio como primer elemento}
        {--auto-approve : Aprobar enlaces automáticamente}
        {--lang=es : Idioma del track (es o en)}
        {--sync : Ejecutar de forma síncrona en consola sin enviar a cola}';

    protected $description = 'Genera la ruta de interlinking de una categoría usando LLM local';

    public function handle(): int
    {
        $categoryId = (int) $this->argument('category');
        $trackSlug = $this->argument('track');
        $lang = $this->option('lang');

        if (! in_array($lang, ['es', 'en'], true)) {
            $this->components->error("El idioma '{$lang}' no es válido. Usa 'es' o 'en'.");

            return self::FAILURE;
        }

        $category = Category::find($categoryId);

        if (! $category) {
            $this->components->error("Categoría {$categoryId} no encontrada.");

            return self::FAILURE;
        }

        $includeTagId = $this->option('include-tag') ? (int) $this->option('include-tag') : null;
        $excludeTagIds = $this->parseExcludeTags();
        $rootPostId = $this->option('root-post') ? (int) $this->option('root-post') : null;
        $autoApprove = $this->option('auto-approve');

        $this->components->info("Lanzando interlinking: categoría {$category->title} → track '{$trackSlug}' ({$lang})");

        $run = InterlinkRun::create([
            'category_id' => $categoryId,
            'track_slug' => $trackSlug,
            'language' => $lang,
            'config' => (new InterlinkTrackConfig(
                categoryId: $categoryId,
                trackSlug: $trackSlug,
                lang: $lang,
                includeTagId: $includeTagId,
                excludeTagIds: $excludeTagIds,
                rootPostId: $rootPostId,
                autoApprove: $autoApprove,
            ))->toArray(),
            'status' => InterlinkRun::STATUS_PENDING,
            'total_posts' => 0,
            'processed_posts' => 0,
        ]);

        if ($this->option('sync')) {
            $this->runSynchronous($run);

            return self::SUCCESS;
        }

        ProcessCategoryInterlinksJob::dispatch($run);

        $this->components->info("Despachado a la cola 'ai'. InterlinkRun ID: {$run->id}");
        $this->components->info("Historial y progreso en el panel de administración de interlinks.");

        return self::SUCCESS;
    }

    protected function runSynchronous(InterlinkRun $run): void
    {
        $config = InterlinkTrackConfig::fromRun($run);

        $bar = $this->output->createProgressBar(0);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage('iniciando...');
        $bar->start();

        $totalPosts = 0;

        $job = new ProcessCategoryInterlinksJob($run);

        // Ejecutamos el servicio directamente con progreso en consola.
        $service = app(\App\Ai\Services\GenerateCategoryInterlinksService::class);

        $service($config, function (string $step, int $processed, int $total, string $message) use (&$bar, &$totalPosts): void {
            $totalPosts = $total > 0 ? $total : $totalPosts;
            $bar->setMaxSteps($totalPosts);
            $bar->advance($processed - $bar->getProgress());
            $bar->setMessage("$step: $message");
            $bar->display();
        });

        $bar->finish();
        $this->newLine();

        $run->refresh();

        if ($run->status === 'completed') {
            $this->components->info("Completado. {$run->processed_posts}/{$run->total_posts} posts procesados.");
        } else {
            $this->components->error("Falló: {$run->error_message}");
        }
    }

    protected function parseExcludeTags(): array
    {
        $raw = $this->option('exclude-tags');

        if (! $raw) {
            return [];
        }

        return array_map('intval', array_filter(array_map('trim', explode(',', $raw))));
    }
}
