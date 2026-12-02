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
 * Elige el siguiente post de una ruta de aprendizaje (orden encadenado).
 *
 * El llamador controla la "bolsa" de candidatos en PHP y valida que el ID
 * devuelto exista en ella, por lo que el modelo no puede duplicar ni inventar
 * un post.
 *
 * Schema devuelto:
 * - selected_post_id: integer (el ID exacto del post elegido de la lista entregada).
 * - reasoning: string breve explicando por qué es el punto de partida o el siguiente paso lógico.
 */
#[Temperature(0.0)]
#[Timeout(300)]
class NextPostSelectorAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): Stringable|string
    {
        return 'Eres un planificador de rutas de aprendizaje para un blog técnico de programación. Tu tarea es elegir, entre varios artículos candidatos, cuál es el siguiente paso lógico y natural para un lector. Considera el nivel de dificultad, los prerrequisitos y los conceptos clave, priorizando una curva de aprendizaje de fundamentos básicos a implementación avanzada acorde al track. SOLO puedes devolver un ID que exista en el listado JSON proporcionado.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'selected_post_id' => $schema->integer()->required(),
            'reasoning' => $schema->string()->required(),
        ];
    }
}
