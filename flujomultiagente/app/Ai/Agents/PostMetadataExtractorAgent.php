<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Extrae la ficha técnica de un post (1 post por llamada).
 *
 * Su salida se guarda en post_ai_metadata y sirve para ordenar cada post
 * dentro de una ruta de aprendizaje.
 *
 * Schema devuelto:
 * - difficulty_level: string ('basico', 'intermedio' o 'avanzado')
 * - prerequisites: array de strings con los conocimientos previos requeridos (máximo 5)
 * - key_concepts: array de strings con las tecnologías, clases o conceptos principales (máximo 6)
 * - learning_objective: string de una frase con lo que sabrá hacer el lector
 */
#[Temperature(0.0)]
#[Timeout(300)]
class PostMetadataExtractorAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): Stringable|string
    {
        return 'Eres un arquitecto de contenidos técnicos y experto en pedagogía de programación. Analiza el título, la descripción y el contenido limpio de un post técnico y genera su ficha técnica objetiva. Basa tus conclusiones únicamente en el contenido proporcionado y responde únicamente con el JSON del esquema.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'difficulty_level' => $schema->string()->enum(['basico', 'intermedio', 'avanzado'])->required(),
            'prerequisites' => $schema->array()->items($schema->string())->min(0)->max(5)->required(),
            'key_concepts' => $schema->array()->items($schema->string())->min(0)->max(6)->required(),
            'learning_objective' => $schema->string()->required(),
        ];
    }
}
