<?php

namespace App\Ai;

use App\Ai\Agents\InterlinkHookWriterAgent;
use App\Ai\Agents\NextPostSelectorAgent;
use App\Ai\Agents\PostMetadataExtractorAgent;
use App\Models\Post;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Responses\StructuredAgentResponse;
use RuntimeException;

/**
 * Fachada de alto nivel para el pipeline de interlinking con LLM local.
 *
 * Envuelve los agentes estructurados (metadata, orden y ganchos) con:
 * - reintentos ante fallos o formatos inválidos,
 * - validación de lo devuelto por el modelo,
 * - helpers de formato de prompts y hash de contenido.
 *
 * El transporte real lo hace el Laravel AI SDK con el provider configurado
 * en config/interlink.php (Ollama por defecto).
 */
class InterlinkAi
{
    public function __construct(
        protected ?string $provider = null,
        protected ?string $model = null,
        protected ?int $timeout = null,
    ) {}

    /**
     * Sobrescribe el provider, modelo o timeout para esta instancia.
     */
    public function using(string $provider, ?string $model = null, ?int $timeout = null): self
    {
        $this->provider = $provider;
        $this->model = $model ?? $this->model;
        $this->timeout = $timeout ?? $this->timeout;

        return $this;
    }

    /**
     * SHA-256 de los campos que determinan el análisis de un post.
     *
     * Se usa `content` (no `final_content`, que es el contenido renderizado
     * y introduce ruido al LLM). Incluye título y descripción para invalidar
     * la ficha cuando cambien los metadatos.
     */
    public function contentHash(Post $post): string
    {
        return hash('sha256', implode("\n", [
            (string) $post->title,
            (string) $post->content,
        ]));
    }

    /**
     * Genera la ficha técnica de un post.
     *
     * @return array{difficulty_level: string, prerequisites: string[], key_concepts: string[], learning_objective: string}
     */
    public function metadata(Post $post, ?string $language = null): array
    {
        $language ??= $this->language($post);
        $post->loadMissing('tags');

        $prompt = $this->buildMetadataPrompt($post, $language);

        $data = $this->sendValidated(
            new PostMetadataExtractorAgent,
            $prompt,
            fn (array $data) => $this->isValidMetadata($data),
        );

        return [
            'difficulty_level' => (string) $data['difficulty_level'],
            'prerequisites' => array_values(array_map('strval', $data['prerequisites'] ?? [])),
            'key_concepts' => array_values(array_map('strval', $data['key_concepts'] ?? [])),
            'learning_objective' => (string) $data['learning_objective'],
        ];
    }

    /**
     * Elige el post más introductorio para iniciar la ruta.
     *
     * @param  Collection<int, Post>  $candidates  Bolsa de posts disponibles.
     */
    public function selectFirst(Collection $candidates): int
    {
        return $this->chooseNext(null, $candidates, true);
    }

    /**
     * Elige el siguiente post de la ruta dadas el post actual y los candidatos restantes.
     *
     * @param  Collection<int, Post>  $candidates  Bolsa de posts restantes.
     */
    public function selectNext(?Post $current, Collection $candidates): int
    {
        return $this->chooseNext($current, $candidates, false);
    }

    /**
     * Elige el siguiente post de la ruta.
     *
     * @param  Collection<int, Post>  $candidates  Bolsa de posts restantes.
     * @param  bool  $isFirst  true para elegir el punto de partida.
     */
    private function chooseNext(?Post $current, Collection $candidates, bool $isFirst = false): int
    {
        $current?->loadMissing('aiMetadata');
        $candidates->loadMissing('aiMetadata');

        $prompt = $this->buildOrderPrompt($current, $candidates, $isFirst);
        $validIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();

        $data = $this->sendValidated(
            new NextPostSelectorAgent,
            $prompt,
            fn (array $data) => isset($data['selected_post_id']) && in_array((int) $data['selected_post_id'], $validIds, true),
        );

        return (int) $data['selected_post_id'];
    }

    /**
     * Redacta los ganchos de un post con sus vecinos.
     *
     * @return array{prev_hook_text: string|null, next_hook_text: string|null}
     */
    public function hooks(Post $current, ?Post $previous, ?Post $next, ?string $language = null): array
    {
        $language ??= $this->language($current);
        $prompt = $this->buildHookPrompt($current, $previous, $next, $language);

        $data = $this->sendValidated(
            new InterlinkHookWriterAgent,
            $prompt,
            fn (array $data) => array_key_exists('prev_hook_text', $data) && array_key_exists('next_hook_text', $data),
        );

        return [
            'prev_hook_text' => isset($data['prev_hook_text']) ? (string) $data['prev_hook_text'] : null,
            'next_hook_text' => isset($data['next_hook_text']) ? (string) $data['next_hook_text'] : null,
        ];
    }

    /**
     * Una llamada al agente. Devuelve siempre un array.
     *
     * @return array<string, mixed>
     */
    protected function send(Agent $agent, string $prompt): array
    {
        $response = $agent->prompt(
            $prompt,
            provider: $this->provider ?? (string) config('interlink.provider', 'ollama'),
            model: $this->model ?? (string) config('interlink.model', 'gemma3:12b'),
            timeout: $this->timeout ?? (int) config('interlink.timeout', 300),
        );

        if ($response instanceof StructuredAgentResponse) {
            return $response->toArray();
        }

        if (method_exists($response, 'toArray')) {
            $data = $response->toArray();

            return is_array($data) ? $data : [];
        }

        $data = json_decode((string) $response, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Reintenta hasta que el validador acepte la respuesta.
     *
     * @param  callable(array<string, mixed>): bool  $validator
     * @return array<string, mixed>
     */
    protected function sendValidated(Agent $agent, string $prompt, callable $validator, ?int $attempts = null): array
    {
        $attempts ??= max(1, (int) config('interlink.attempts', 3));
        $lastError = null;

        for ($i = 1; $i <= $attempts; $i++) {
            try {
                $data = $this->send($agent, $prompt);

                if ($validator($data)) {
                    return $data;
                }

                Log::warning('InterlinkAi: formato inválido, reintentando', [
                    'agent' => $agent::class,
                    'attempt' => $i,
                    'data' => $data,
                ]);
            } catch (\Throwable $e) {
                $lastError = $e;

                Log::warning('InterlinkAi: error del modelo, reintentando', [
                    'agent' => $agent::class,
                    'attempt' => $i,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($lastError instanceof \Throwable) {
            throw new RuntimeException('InterlinkAi no pudo obtener respuesta del modelo local.', 0, $lastError);
        }

        throw new RuntimeException('InterlinkAi: el modelo local no devolvió un formato válido tras '.$attempts.' intentos.');
    }

    protected function isValidMetadata(array $data): bool
    {
        return isset($data['difficulty_level'], $data['learning_objective'])
            && in_array($data['difficulty_level'], ['basico', 'intermedio', 'avanzado'], true)
            && is_array($data['prerequisites'] ?? null)
            && is_array($data['key_concepts'] ?? null);
    }

    protected function language(Post $post): string
    {
        return $post->language ?: 'es';
    }

    protected function excerpt(?string $content): string
    {
        $text = strip_tags((string) $content);
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        $max = (int) config('interlink.metadata.max_content_chars', 8000);

        return mb_substr(trim($text), 0, $max);
    }

    protected function buildMetadataPrompt(Post $post, string $language): string
    {
        $title = (string) $post->title;
        $slug = (string) $post->url_clean;
        $description = (string) $post->description;
        $tags = $post->tags->pluck('title')->filter()->implode(', ');
        $content = $this->excerpt($post->content);

        return <<<PROMPT
Analiza el siguiente artículo de un blog técnico de programación.

Idioma: {$language}
Título: {$title}
Slug: {$slug}
Descripción: {$description}
Etiquetas: {$tags}
Contenido (extracto sin HTML):
{$content}

Genera la ficha técnica siguiendo el esquema:
- difficulty_level: 'basico', 'intermedio' o 'avanzado'
- prerequisites: lista de conceptos o temas que el lector debería conocer antes (lista vacía si no aplica)
- key_concepts: lista de conceptos técnicos clave tratados en el artículo
- learning_objective: qué aprenderá el lector después de leerlo

Responde SOLO con el JSON del esquema.
PROMPT;
    }

    protected function buildOrderPrompt(Post $current, Collection $candidates, bool $isFirst): string
    {
        if ($isFirst) {
            $task = 'De los siguientes posts, elige el ID del más introductorio y fundamental para empezar la ruta desde cero.';
        } else {
            $task = "El lector acaba de terminar este post:\n".$this->formatPostLine($current, true)."\n\nDe los posts restantes, elige el ID del siguiente paso lógico y natural.";
        }

        $lines = $candidates->map(fn (Post $post) => $this->formatPostLine($post, false))->implode("\n");

        return <<<PROMPT
Planificas rutas de aprendizaje para un blog técnico.

{$task}

Candidatos:
{$lines}

Devuelve SOLO un JSON con el ID elegido y una razón breve:
{"selected_post_id": <id>, "reasoning": "<por qué es el siguiente paso>"}
El selected_post_id debe ser uno de los IDs de la lista.
PROMPT;
    }

    protected function formatPostLine(Post $post, bool $withObjective = false): string
    {
        $meta = $post->aiMetadata;
        $level = $meta?->difficulty_level ?? 'desconocido';
        $concepts = collect($meta?->key_concepts ?? [])->implode(', ');
        $prerequisites = collect($meta?->prerequisites ?? [])->implode(', ');

        $line = "- ID {$post->id} | {$post->title} | Nivel: {$level} | Conceptos: {$concepts} | Prerrequisitos: {$prerequisites}";

        if ($withObjective && $meta?->learning_objective) {
            $line .= " | Objetivo: {$meta->learning_objective}";
        }

        return $line;
    }

    protected function buildHookPrompt(Post $current, ?Post $previous, ?Post $next, string $language): string
    {
        $previousBlock = $previous
            ? "Post anterior:\n".$this->formatHookPost($previous)."\n\n"
            : "No hay post anterior.\n\n";

        $nextBlock = $next
            ? "Post siguiente:\n".$this->formatHookPost($next)."\n\n"
            : "No hay post siguiente.\n\n";

        $currentBlock = $this->formatHookPost($current);

        return <<<PROMPT
Redacta textos de enganche para conectar artículos de un blog técnico.

Post actual:
{$currentBlock}

{$previousBlock}{$nextBlock}Genera:
- prev_hook_text: frase natural que invite a leer el post anterior; debe mencionar su título. Devuelve null si no hay anterior.
- next_hook_text: frase natural que invite a leer el post siguiente; debe mencionar su título. Devuelve null si no hay siguiente.

Idioma: {$language}
Solo texto plano, sin HTML ni URLs.
PROMPT;
    }

    protected function formatHookPost(Post $post): string
    {
        return "- Título: {$post->title}\n- Descripción: ".((string) $post->description);
    }
}
