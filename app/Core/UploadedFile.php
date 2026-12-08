<?php

declare(strict_types=1);

namespace DarkCert\Core;

/**
 * Archivo subido. Nunca se mueve a una carpeta pública: solo se lee su contenido
 * después de validar origen, tamaño y extensión.
 */
final class UploadedFile
{
    /** @param array<string, mixed> $file */
    public function __construct(
        private readonly string $field,
        private readonly array $file,
    ) {
    }

    public function originalName(): string
    {
        return basename((string) ($this->file['name'] ?? ''));
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->originalName(), PATHINFO_EXTENSION));
    }

    /**
     * Devuelve el contenido del archivo validado.
     *
     * @param list<string> $allowedExtensions
     * @throws ValidationException
     */
    public function contents(int $maxBytes, array $allowedExtensions): string
    {
        $error = (int) ($this->file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw ValidationException::field($this->field, 'El archivo es demasiado grande.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw ValidationException::field($this->field, 'No se pudo recibir el archivo. Intenta de nuevo.');
        }

        $tmp = (string) ($this->file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw ValidationException::field($this->field, 'Archivo inválido.');
        }

        if (!in_array($this->extension(), $allowedExtensions, true)) {
            throw ValidationException::field(
                $this->field,
                'Extensión no permitida. Usa: .' . implode(', .', $allowedExtensions)
            );
        }

        $size = filesize($tmp);
        if ($size === false || $size === 0) {
            throw ValidationException::field($this->field, 'El archivo está vacío.');
        }
        if ($size > $maxBytes) {
            throw ValidationException::field(
                $this->field,
                sprintf('El archivo es demasiado grande (máximo %d KB).', intdiv($maxBytes, 1024))
            );
        }

        $data = file_get_contents($tmp);
        if ($data === false) {
            throw ValidationException::field($this->field, 'No se pudo leer el archivo.');
        }
        return $data;
    }
}
