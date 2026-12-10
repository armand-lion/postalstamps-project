<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RuntimeException;
use Throwable;

final class TestStorageGuard
{
    private const DIRECTORY_PREFIX = 'postzegels-tests-';

    private const DIRECTORY_PERMISSIONS = 0700;

    private const REQUIRED_DIRECTORIES = [
        'app',
        'app/private',
        'app/private/personal-images',
        'app/private/catalog-edition-imports',
        'app/private/timestamp-correction',
        'app/public',
        'framework',
        'framework/cache',
        'framework/cache/data',
        'framework/cache/laravel-excel',
        'framework/sessions',
        'framework/testing',
        'framework/testing/disks',
        'framework/views',
        'logs',
        'tmp',
    ];

    private ?string $storageRoot = null;

    private ?int $storageDevice = null;

    private ?int $storageInode = null;

    private bool $shutdownCleanupRegistered = false;

    /**
     * Maak een unieke tijdelijke opslagomgeving aan.
     */
    public function createIsolatedStorage(): string
    {
        if ($this->storageRoot !== null) {
            throw new RuntimeException(
                'Testbeveiliging: tijdelijke testopslag '
                .'is al geïnitialiseerd.'
            );
        }

        $temporaryDirectory = realpath(sys_get_temp_dir());

        if (
            $temporaryDirectory === false
            || ! is_dir($temporaryDirectory)
            || ! is_writable($temporaryDirectory)
            || $temporaryDirectory === '/'
        ) {
            throw new RuntimeException(
                'Testbeveiliging: geen geldige tijdelijke '
                .'hoofdmap beschikbaar.'
            );
        }

        $root = rtrim($temporaryDirectory, '/')
            .'/'.self::DIRECTORY_PREFIX
            .bin2hex(random_bytes(16));

        if (! mkdir($root, self::DIRECTORY_PERMISSIONS)) {
            throw new RuntimeException(
                'Testbeveiliging: tijdelijke testopslag '
                .'kon niet worden aangemaakt.'
            );
        }

        $this->storageRoot = $root;

        clearstatcache(true, $root);

        $metadata = lstat($root);

        if ($metadata === false) {
            throw new RuntimeException(
                'Testbeveiliging: opslagidentiteit '
                .'kon niet worden vastgesteld.'
            );
        }

        $this->storageDevice = $metadata['dev'];

        $this->storageInode = $metadata['ino'];

        try {
            $this->assertSafeStorageRoot();

            foreach (self::REQUIRED_DIRECTORIES as $directory) {
                $this->createDirectory($directory);
            }
        } catch (Throwable $exception) {
            try {
                $this->cleanup();
            } catch (Throwable $cleanupException) {
                throw new RuntimeException(
                    'Testbeveiliging: initialisatie en opruiming '
                    .'van tijdelijke testopslag mislukt. '
                    .'Opruimfout: '.$cleanupException->getMessage(),
                    0,
                    $exception
                );
            }

            throw $exception;
        }

        return $this->storageRoot;
    }

    /**
     * Geef de gecontroleerde tijdelijke hoofdmap terug.
     */
    public function storageRoot(): string
    {
        $this->assertSafeStorageRoot();

        return $this->storageRoot
            ?? throw new RuntimeException(
                'Testbeveiliging: tijdelijke testopslag ontbreekt.'
            );
    }

    /**
     * Controleer de tijdelijke hoofdmap.
     */
    public function assertSafeStorageRoot(): void
    {
        $root = $this->storageRoot;

        if ($root === null) {
            throw new RuntimeException(
                'Testbeveiliging: tijdelijke testopslag '
                .'is niet geïnitialiseerd.'
            );
        }

        clearstatcache(true, $root);

        if (
            ! str_starts_with($root, '/')
            || is_link($root)
            || ! is_dir($root)
            || realpath($root) !== $root
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige tijdelijke opslagmap.'
            );
        }

        if (! preg_match(
            '/^'.self::DIRECTORY_PREFIX.'[a-f0-9]{32}$/D',
            basename($root)
        )) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige identificatie '
                .'van de tijdelijke opslagmap.'
            );
        }

        $metadata = lstat($root);

        if (
            $metadata === false
            || $this->storageDevice === null
            || $this->storageInode === null
            || $metadata['dev'] !== $this->storageDevice
            || $metadata['ino'] !== $this->storageInode
        ) {
            throw new RuntimeException(
                'Testbeveiliging: de oorspronkelijke '
                .'opslagidentiteit is gewijzigd.'
            );
        }

        $permissions = fileperms($root);

        if (
            $permissions === false
            || ($permissions & 0777) !== self::DIRECTORY_PERMISSIONS
        ) {
            throw new RuntimeException(
                'Testbeveiliging: onveilige toegangsrechten '
                .'op de tijdelijke opslagmap.'
            );
        }

        if (
            function_exists('posix_geteuid')
            && fileowner($root) !== posix_geteuid()
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige eigenaar '
                .'van de tijdelijke opslagmap.'
            );
        }
    }

    /**
     * Stel een gecontroleerd absoluut opslagpad samen.
     */
    public function path(string $relativePath): string
    {
        $this->assertValidRelativePath($relativePath);

        $path = $this->storageRoot().'/'.$relativePath;

        $this->assertPathWithinStorage($path);

        return $path;
    }

    /**
     * Controleer een relatief opslagpad.
     */
    private function assertValidRelativePath(
        string $relativePath
    ): void {
        if (
            $relativePath === ''
            || str_starts_with($relativePath, '/')
            || str_contains($relativePath, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $relativePath)
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldig relatief opslagpad.'
            );
        }

        foreach (explode('/', $relativePath) as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilig onderdeel '
                    .'in het opslagpad.'
                );
            }
        }
    }

    /**
     * Controleer of een absoluut pad volledig binnen
     * de toegewezen tijdelijke testopslag ligt.
     */
    public function assertPathWithinStorage(
        string $absolutePath
    ): void {
        $root = $this->storageRoot();

        if ($absolutePath === $root) {
            return;
        }

        if (! str_starts_with($absolutePath, $root.'/')) {
            throw new RuntimeException(
                'Testbeveiliging: bestandspad buiten '
                .'de tijdelijke testopslag.'
            );
        }

        $relativePath = substr(
            $absolutePath,
            strlen($root) + 1
        );

        $this->assertValidRelativePath($relativePath);

        $currentPath = $root;

        $segments = explode('/', $relativePath);

        $lastIndex = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            $currentPath .= '/'.$segment;

            clearstatcache(true, $currentPath);

            if (is_link($currentPath)) {
                throw new RuntimeException(
                    'Testbeveiliging: symbolische links '
                    .'zijn niet toegestaan in de testopslag.'
                );
            }

            if (! file_exists($currentPath)) {
                continue;
            }

            if (realpath($currentPath) !== $currentPath) {
                throw new RuntimeException(
                    'Testbeveiliging: afwijkend werkelijk '
                    .'bestandspad aangetroffen.'
                );
            }

            if (
                ! is_dir($currentPath)
                && ! is_file($currentPath)
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: onbekend bestandstype '
                    .'in de tijdelijke testopslag.'
                );
            }

            $metadata = lstat($currentPath);

            if (
                $metadata === false
                || $metadata['dev'] !== $this->storageDevice
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: afwijkend bestandssysteem '
                    .'in de tijdelijke testopslag.'
                );
            }

            if (
                function_exists('posix_geteuid')
                && $metadata['uid'] !== posix_geteuid()
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: onverwachte eigenaar '
                    .'in de tijdelijke testopslag.'
                );
            }

            if (($metadata['mode'] & 0022) !== 0) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilige schrijfrechten '
                    .'in de tijdelijke testopslag.'
                );
            }

            if (is_file($currentPath)) {
                if ($index !== $lastIndex) {
                    throw new RuntimeException(
                        'Testbeveiliging: regulier bestand '
                        .'als tussenliggende opslagmap.'
                    );
                }

                if ($metadata['nlink'] !== 1) {
                    throw new RuntimeException(
                        'Testbeveiliging: hardlinks zijn '
                        .'niet toegestaan in de testopslag.'
                    );
                }
            }
        }
    }

    /**
     * Maak een gecontroleerde opslagmap aan.
     */
    public function createDirectory(
        string $relativePath
    ): string {
        $this->assertValidRelativePath($relativePath);

        $currentPath = $this->storageRoot();

        foreach (explode('/', $relativePath) as $segment) {
            $currentPath .= '/'.$segment;

            $this->assertPathWithinStorage($currentPath);

            if (is_dir($currentPath)) {
                continue;
            }

            if (file_exists($currentPath)) {
                throw new RuntimeException(
                    'Testbeveiliging: opslagmap kan niet '
                    .'worden aangemaakt.'
                );
            }

            if (! mkdir(
                $currentPath,
                self::DIRECTORY_PERMISSIONS
            )) {
                throw new RuntimeException(
                    'Testbeveiliging: aanmaken van '
                    .'een tijdelijke opslagmap mislukt.'
                );
            }

            $this->assertPathWithinStorage($currentPath);
        }

        return $currentPath;
    }

    /**
     * Controleer de volledige tijdelijke opslagstructuur
     * voordat bestanden worden verwijderd.
     */
    private function assertSafeDirectoryTree(
        string $directory
    ): void {
        $this->assertPathWithinStorage($directory);

        if (! is_dir($directory)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige opslagstructuur.'
            );
        }

        $iterator = new FilesystemIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        );

        foreach ($iterator as $entry) {
            $path = $entry->getPathname();

            $this->assertPathWithinStorage($path);

            if ($entry->isDir()) {
                $this->assertSafeDirectoryTree($path);
            }
        }
    }

    /**
     * Verwijder uitsluitend een eerder gecontroleerde
     * tijdelijke opslagstructuur.
     */
    private function removeDirectoryTree(
        string $directory
    ): void {
        $this->assertPathWithinStorage($directory);

        $iterator = new FilesystemIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        );

        foreach ($iterator as $entry) {
            $path = $entry->getPathname();

            $this->assertPathWithinStorage($path);

            if ($entry->isDir()) {
                $this->removeDirectoryTree($path);

                continue;
            }

            if (! is_file($path) || ! unlink($path)) {
                throw new RuntimeException(
                    'Testbeveiliging: verwijderen van '
                    .'een tijdelijk bestand mislukt.'
                );
            }
        }

        $this->assertPathWithinStorage($directory);

        if (! rmdir($directory)) {
            throw new RuntimeException(
                'Testbeveiliging: verwijderen van '
                .'een tijdelijke opslagmap mislukt.'
            );
        }
    }

    /**
     * Registreer eenmalig automatische opruiming
     * voor deze opslaginstantie.
     */
    public function registerShutdownCleanup(): void
    {
        if ($this->shutdownCleanupRegistered) {
            return;
        }

        if (PHP_SAPI !== 'cli' || ! defined('STDERR')) {
            throw new RuntimeException(
                'Testbeveiliging: automatische opruiming '
                .'is uitsluitend toegestaan via PHP CLI.'
            );
        }

        register_shutdown_function(function (): void {
            try {
                $this->cleanup();
            } catch (Throwable $exception) {
                fwrite(
                    STDERR,
                    PHP_EOL
                    .'Testbeveiliging: automatische opruiming '
                    .'van tijdelijke testopslag mislukt.'
                    .PHP_EOL
                    .$exception->getMessage()
                    .PHP_EOL
                );

                exit(1);
            }
        });

        $this->shutdownCleanupRegistered = true;
    }

    /**
     * Ruim uitsluitend de door deze instantie aangemaakte
     * tijdelijke opslagomgeving op.
     */
    public function cleanup(): void
    {
        if ($this->storageRoot === null) {
            return;
        }

        $root = $this->storageRoot();

        $this->assertSafeDirectoryTree($root);

        $this->removeDirectoryTree($root);

        $this->storageRoot = null;

        $this->storageDevice = null;

        $this->storageInode = null;
    }
}
