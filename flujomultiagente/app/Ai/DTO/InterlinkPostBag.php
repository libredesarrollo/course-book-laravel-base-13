<?php

namespace App\Ai\DTO;

use App\Models\Post;

/**
 * Entrada ligera de la bolsa de posts para el ordenamiento iterativo.
 *
 * Solo lleva lo necesario para que el LLM decida el siguiente paso sin saturar
 * el contexto con contenido completo.
 */
class InterlinkPostBag
{
    public function __construct(
        public int $id,
        public string $title,
        public string $difficultyLevel = 'desconocido',
        /** @var string[] */
        public array $prerequisites = [],
        /** @var string[] */
        public array $keyConcepts = [],
        public string $learningObjective = '',
    ) {}

    public static function fromPost(Post $post): self
    {
        $meta = $post->aiMetadata;

        return new self(
            id: (int) $post->id,
            title: (string) $post->title,
            difficultyLevel: $meta?->difficulty_level ?? 'desconocido',
            prerequisites: is_array($meta?->prerequisites) ? array_values($meta->prerequisites) : [],
            keyConcepts: is_array($meta?->key_concepts) ? array_values($meta->key_concepts) : [],
            learningObjective: (string) ($meta?->learning_objective ?? ''),
        );
    }

    public function toPromptLine(): string
    {
        $prereqs = implode(', ', $this->prerequisites);
        $concepts = implode(', ', $this->keyConcepts);

        return sprintf(
            '- ID %d | %s | Nivel: %s | Prerrequisitos: %s | Conceptos: %s%s',
            $this->id,
            $this->title,
            $this->difficultyLevel,
            $prereqs,
            $concepts,
            $this->learningObjective ? ' | Objetivo: '.$this->learningObjective : ''
        );
    }
}
