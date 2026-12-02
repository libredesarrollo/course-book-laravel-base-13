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
 * Redacta los textos de enganche contextual entre post anterior, actual y siguiente.
 *
 * Schema devuelto:
 * - next_hook_text: string|null (párrafo corto de 2-3 líneas invitando a leer el siguiente artículo).
 * - prev_hook_text: string|null (párrafo corto de 1-2 líneas recomendando repasar el artículo anterior).
 *
 * Los textos usan los placeholders exactos [[LINK_NEXT]] y [[LINK_PREV]] donde
 * debe renderizarse el título enlazado del post destino. Nunca HTML ni URLs crudas.
 */
#[Temperature(0.2)]
#[Timeout(300)]
class InterlinkHookWriterAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): Stringable|string
    {
        return 'Eres un copywriter especializado en blogs técnicos de programación. Redactas textos de enganche breves, naturales y persuasivos que conectan artículos entre sí. Tono técnico, directo, cercano y didáctico, sin relleno comercial vacío. No escribas etiquetas HTML ni URLs crudas; utiliza los placeholders exactos [[LINK_NEXT]] y [[LINK_PREV]] donde deba renderizarse el título enlazado del post destino. Devuelve null cuando no haya post anterior o siguiente. Responde únicamente con el JSON del esquema.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'prev_hook_text' => $schema->string()->nullable(),
            'next_hook_text' => $schema->string()->nullable(),
        ];
    }
}
