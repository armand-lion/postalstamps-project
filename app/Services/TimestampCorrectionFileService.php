<?php

namespace App\Services;

class TimestampCorrectionFileService
{
    private const HASH_ALGORITHM = 'sha256';

    private const DIRECTORY_PERMISSIONS = 0700;

    private const FILE_PERMISSIONS = 0600;

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function encodeJson(array $data, bool $prettyPrint = false): string
    {
        $flags = JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION;

        if ($prettyPrint) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($data, $flags);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function calculateDataHash(array $data): string
    {
        return hash(
            self::HASH_ALGORITHM,
            $this->encodeJson($data),
        );
    }

    public function getStoragePath(): string
    {
        $path = config('timestamp-correction.storage_path');

        if (! is_string($path) || trim($path) === '') {
            throw new \RuntimeException(
                __('Er is geen geldige rapportageopslaglocatie geconfigureerd.')
            );
        }

        if (! str_starts_with($path, '/') || str_contains($path, "\0")) {
            throw new \RuntimeException(
                __('De rapportageopslaglocatie moet een geldig absoluut pad zijn.')
            );
        }

        $path = rtrim($path, '/');

        if ($path === '') {
            throw new \RuntimeException(
                __('De hoofdmap van het bestandssysteem is geen toegestane opslaglocatie.')
            );
        }

        $components = explode('/', ltrim($path, '/'));

        foreach ($components as $component) {
            if (in_array($component, ['', '.', '..'], true)) {
                throw new \RuntimeException(
                    __('De rapportageopslaglocatie bevat een ongeldige padcomponent.')
                );
            }
        }

        $this->ensurePathHasNoSymlinks($path);
        $this->ensurePathIsOutsidePublicDirectory($path);

        return $path;
    }

    public function ensurePathHasNoSymlinks(string $path): void
    {
        $components = explode('/', ltrim($path, '/'));
        $currentPath = '';

        foreach ($components as $component) {
            $currentPath .= '/'.$component;

            clearstatcache(true, $currentPath);

            if (is_link($currentPath)) {
                throw new \RuntimeException(
                    __('Symbolische koppelingen zijn niet toegestaan in de rapportageopslaglocatie.')
                );
            }
        }
    }

    public function ensurePathIsOutsidePublicDirectory(string $path): void
    {
        $publicPath = realpath(public_path());

        if ($publicPath === false) {
            throw new \RuntimeException(
                __('De publieke webmap kon niet worden vastgesteld.')
            );
        }

        $publicPath = rtrim($publicPath, '/');

        if (
            $path === $publicPath
            || str_starts_with($path, $publicPath.'/')
        ) {
            throw new \RuntimeException(
                __('Rapportageopslag binnen de publieke webmap is niet toegestaan.')
            );
        }
    }

    public function ensureSecureDirectoryPermissions(string $path): void
    {
        clearstatcache(true, $path);

        if (is_link($path) || ! is_dir($path)) {
            throw new \RuntimeException(
                __('De rapportagemap is geen geldige directory.')
            );
        }

        $permissions = fileperms($path);

        if (
            $permissions === false
            || ($permissions & 07777) !== self::DIRECTORY_PERMISSIONS
        ) {
            throw new \RuntimeException(
                __('De rapportagemap heeft niet de vereiste toegangsrechten 0700.')
            );
        }
    }

    public function createSecureDirectory(string $path): void
    {
        $this->ensurePathHasNoSymlinks($path);
        $this->ensurePathIsOutsidePublicDirectory($path);

        if (! is_dir($path)) {
            if (file_exists($path)) {
                throw new \RuntimeException(
                    __('De rapportagemap kan niet worden aangemaakt omdat het pad al bestaat.')
                );
            }

            if (! mkdir($path, self::DIRECTORY_PERMISSIONS)) {
                throw new \RuntimeException(
                    __('De beveiligde rapportagemap kon niet worden aangemaakt.')
                );
            }
        }

        $this->ensurePathHasNoSymlinks($path);
        $this->ensureSecureDirectoryPermissions($path);
    }

    public function ensureSecureFilePermissions(string $path): void
    {
        $this->ensurePathHasNoSymlinks($path);

        clearstatcache(true, $path);

        if (! is_file($path)) {
            throw new \RuntimeException(
                __('Het rapportagebestand is geen geldig regulier bestand.')
            );
        }

        $permissions = fileperms($path);

        if (
            $permissions === false
            || ($permissions & 07777) !== self::FILE_PERMISSIONS
        ) {
            throw new \RuntimeException(
                __('Het rapportagebestand heeft niet de vereiste toegangsrechten 0600.')
            );
        }
    }

    /**
     * @return resource
     */
    public function openSecureFile(string $path)
    {
        $this->ensurePathHasNoSymlinks($path);
        $this->ensurePathIsOutsidePublicDirectory($path);
        $this->ensureSecureDirectoryPermissions(dirname($path));

        $previousUmask = umask(0077);

        try {
            $handle = @fopen($path, 'xb');
        } finally {
            umask($previousUmask);
        }

        if ($handle === false) {
            throw new \RuntimeException(
                __('Het beveiligde rapportagebestand kon niet worden aangemaakt.')
            );
        }

        try {
            $this->ensureSecureFilePermissions($path);
        } catch (\Throwable $exception) {
            fclose($handle);

            throw $exception;
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    public function writeFileContent($handle, string $content): void
    {
        $length = strlen($content);
        $offset = 0;

        while ($offset < $length) {
            $written = @fwrite($handle, substr($content, $offset));

            if ($written === false || $written === 0) {
                throw new \RuntimeException(
                    __('De rapportagegegevens konden niet volledig worden geschreven.')
                );
            }

            $offset += $written;
        }
    }

    /**
     * @param  resource  $handle
     */
    public function flushFileContent($handle): void
    {
        if (! @fflush($handle)) {
            throw new \RuntimeException(
                __('De gebufferde rapportagegegevens konden niet worden weggeschreven.')
            );
        }

        if (! @fsync($handle)) {
            throw new \RuntimeException(
                __('De rapportagegegevens konden niet met het opslagmedium worden gesynchroniseerd.')
            );
        }
    }

    /**
     * @param  resource  $handle
     */
    public function finalizeFile($handle): void
    {
        try {
            $this->flushFileContent($handle);
        } catch (\Throwable $exception) {
            @fclose($handle);

            throw $exception;
        }

        if (! @fclose($handle)) {
            throw new \RuntimeException(
                __('Het rapportagebestand kon niet correct worden gesloten.')
            );
        }
    }

    /**
     * @return array{size_bytes: int, sha256: string}
     */
    public function calculateFileMetadata(string $path): array
    {
        $this->ensureSecureFilePermissions($path);

        clearstatcache(true, $path);

        $size = @filesize($path);

        if ($size === false) {
            throw new \RuntimeException(
                __('De bestandsgrootte kon niet worden vastgesteld: :path', [
                    'path' => $path,
                ]),
            );
        }

        $hash = @hash_file(self::HASH_ALGORITHM, $path);

        if ($hash === false) {
            throw new \RuntimeException(
                __('De bestandshash kon niet worden berekend: :path', [
                    'path' => $path,
                ]),
            );
        }

        return [
            'size_bytes' => $size,
            'sha256' => $hash,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $metadata
     */
    public function validateFileMetadata(array $metadata): void
    {
        if (
            ! isset($metadata['size_bytes'])
            || ! is_int($metadata['size_bytes'])
            || $metadata['size_bytes'] < 0
        ) {
            throw new \RuntimeException(
                __('Ongeldige bestandsgrootte in de integriteitsmetadata.'),
            );
        }

        if (
            ! isset($metadata['sha256'])
            || ! is_string($metadata['sha256'])
            || preg_match('/\A[a-f0-9]{64}\z/', $metadata['sha256']) !== 1
        ) {
            throw new \RuntimeException(
                __('Ongeldige SHA256-hash in de integriteitsmetadata.'),
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $expectedMetadata
     */
    public function verifyFileIntegrity(
        string $path,
        array $expectedMetadata,
    ): void {
        $this->validateFileMetadata($expectedMetadata);

        $actualMetadata = $this->calculateFileMetadata($path);

        if ($actualMetadata['size_bytes'] !== $expectedMetadata['size_bytes']) {
            throw new \RuntimeException(
                __('De bestandsgrootte komt niet overeen: :path', [
                    'path' => $path,
                ]),
            );
        }

        if (! hash_equals(
            $expectedMetadata['sha256'],
            $actualMetadata['sha256'],
        )) {
            throw new \RuntimeException(
                __('De SHA256-hash komt niet overeen: :path', [
                    'path' => $path,
                ]),
            );
        }
    }
}
