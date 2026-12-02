<?php

return [

    /*
    |----------------------------------------------------------------------
    | Proveedor y modelo de IA local
    |----------------------------------------------------------------------
    |
    | El pipeline de interlinking está pensado para ejecutarse con un LLM
    | local (Ollama). Se puede sobrescribir por variables de entorno.
    |
    */

    'provider' => env('INTERLINK_AI_PROVIDER', 'ollama'),

    'model' => env('INTERLINK_AI_MODEL', 'gemma3:12b'),

    'timeout' => (int) env('INTERLINK_AI_TIMEOUT', 300),

    // Reintentos cuando el modelo falla o devuelve un formato inválido.
    'attempts' => (int) env('INTERLINK_AI_ATTEMPTS', 3),

    /*
    |----------------------------------------------------------------------
    | Metadatos
    |----------------------------------------------------------------------
    */

    'metadata' => [
        // Caracteres máximos del campo `content` que se envían al LLM.
        'max_content_chars' => (int) env('INTERLINK_METADATA_MAX_CHARS', 8000),
    ],

];
