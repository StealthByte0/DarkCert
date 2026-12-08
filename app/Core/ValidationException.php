<?php

declare(strict_types=1);

namespace DarkCert\Core;

/** Errores de validación de formulario: se muestran junto a cada campo. */
final class ValidationException extends \RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('Datos inválidos');
    }

    public static function field(string $field, string $message): self
    {
        return new self([$field => $message]);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
