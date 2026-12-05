<?php
declare(strict_types=1);

namespace TuWhatsApp;

/** Error de la API v2 / MCP: lleva el código HTTP y un código corto para que el programa que la usa sepa qué pasó. */
final class ApiError extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly int $http = 422, public readonly string $codigo = 'error', public readonly array $extra = [])
    {
        // El texto sale en el idioma de quien llama la API (cabecera Accept-Language); sin traducción queda en español
        parent::__construct(function_exists('tukan_tr') && function_exists('idioma_api') ? tukan_tr($mensaje, idioma_api()) : $mensaje);
    }
}
