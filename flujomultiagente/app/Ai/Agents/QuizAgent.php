<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

// Creamos la interfaz que Laravel busca y no encuentra

/**
 * Agente para generar preguntas de quiz con opciones múltiples.
 *
 * Schema devuelto:
 * - preguntas: array de objetos
 *   - text: string
 *   - options: array de 4 strings
 *   - options_message: array de 4 strings
 *   - correct_answer_index: integer (0-3)
 *   - language: enum ('english', 'spanish')
 */
#[Temperature(0.0)] // Temperatura 0 para respuestas más precisas y deterministas
#[Timeout(300)]
class QuizAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): Stringable|string
    {
        return 'Eres un generador de preguntas de quiz con opciones múltiples. Genera preguntas con 4 opciones teórica. Las opciones válidas se guardan en "options" como array JSON. Los mensajes de verdadero/falso o éxito/error se guardan en "options_message" como array JSON. La opción correcta se indica en "correct_answer_index" (0-3) y el idioma en "language".';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'preguntas' => $schema->array()->items(
                $schema->object([
                    'text' => $schema->string()->required(),
                    'options' => $schema->array()->items(
                        $schema->string()
                    )->min(4)->max(4)->required(),
                    'options_message' => $schema->array()->items(
                        $schema->string()
                    )->min(4)->max(4)->required(),
                    'correct_answer_index' => $schema->integer()->required(),
                    'language' => $schema->string()->enum(['english', 'spanish'])->required(),
                ])
            )->required(),
        ];
    }
}
