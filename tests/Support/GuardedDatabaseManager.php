<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Arr;
use RuntimeException;
use UnitEnum;

use function Illuminate\Support\enum_value;

final class GuardedDatabaseManager extends DatabaseManager
{
    /**
     * Sta uitsluitend de beveiligde verbindingsfactory toe.
     */
    public function __construct(
        $app,
        ConnectionFactory $factory
    ) {
        if (! $factory instanceof GuardedConnectionFactory) {
            throw new RuntimeException(
                'Testbeveiliging: de databasemanager vereist '
                .'de beveiligde verbindingsfactory.'
            );
        }

        parent::__construct($app, $factory);
    }

    /**
     * Controleer iedere aanvraag van een databaseverbinding.
     */
    public function connection($name = null)
    {
        $name = $this->resolveSafeConnectionName($name);

        $this->assertNoCustomExtensions();

        if (isset($this->connections[$name])) {
            $connection = $this->connections[$name];

            self::assertSafeConfiguration(
                $connection->getConfig()
            );

            if ($connection->getName() !== $name) {
                throw new RuntimeException(
                    'Testbeveiliging: afwijkende naam '
                    .'van een bestaande databaseverbinding.'
                );
            }
        } else {
            $this->configuration($name);
        }

        $connection = parent::connection($name);

        GuardedConnectionFactory::assertSafeExistingConnection(
            $connection
        );

        return $connection;
    }

    /**
     * Controleer de oorspronkelijke configuratie voordat
     * Laravel deze met ConfigurationUrlParser verwerkt.
     */
    protected function configuration($name)
    {
        $name = self::assertSafeConnectionName($name);

        $config = $this->app->make('config');

        if (! $config instanceof Repository) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige configuratierepository.'
            );
        }

        $connections = $config->get('database.connections');

        if (! is_array($connections)) {
            throw new RuntimeException(
                'Testbeveiliging: databaseconfiguraties ontbreken.'
            );
        }

        $configuration =
            $this->dynamicConnectionConfigurations[$name]
            ?? Arr::get($connections, $name);

        if (! is_array($configuration)) {
            throw new RuntimeException(
                'Testbeveiliging: databaseverbinding '
                .'is niet veilig geconfigureerd.'
            );
        }

        self::assertSafeConfiguration($configuration);

        self::assertMatchingConfigurationName(
            $configuration,
            $name
        );

        $effectiveConfiguration = parent::configuration($name);

        self::assertSafeConfiguration($effectiveConfiguration);

        self::assertMatchingConfigurationName(
            $effectiveConfiguration,
            $name
        );

        return $effectiveConfiguration;
    }

    /**
     * Controleer dynamische configuraties voordat Laravel
     * deze intern opslaat.
     */
    public function build(array $config)
    {
        self::assertSafeConfiguration($config);

        $config['name'] ??=
            self::calculateDynamicConnectionName($config);

        self::assertSafeConnectionName($config['name']);

        self::assertSafeConfiguration($config);

        $this->assertNoCustomExtensions();

        return parent::build($config);
    }

    /**
     * Controleer rechtstreeks aangeleverde configuraties.
     */
    public function connectUsing(
        UnitEnum|string $name,
        array $config,
        bool $force = false
    ) {
        $name = self::assertSafeConnectionName(
            enum_value($name)
        );

        self::assertSafeConfiguration($config);

        self::assertMatchingConfigurationName(
            $config,
            $name
        );

        $this->assertNoCustomExtensions();

        $connection = parent::connectUsing(
            $name,
            $config,
            $force
        );

        GuardedConnectionFactory::assertSafeExistingConnection(
            $connection
        );

        return $connection;
    }

    /**
     * Blokkeer read-, write- en direct-verbindingsvarianten.
     */
    protected function parseConnectionName($name)
    {
        $name = self::assertSafeConnectionName($name);

        return parent::parseConnectionName($name);
    }

    /**
     * Voorkom dat aangepaste database-extensies de
     * beveiligde verbindingsfactory omzeilen.
     */
    protected function makeConnection($name)
    {
        self::assertSafeConnectionName($name);

        $this->assertNoCustomExtensions();

        return parent::makeConnection($name);
    }

    /**
     * Controleer de configuratie voordat Laravel een
     * bestaande verbinding opnieuw opbouwt.
     */
    public function reconnect($name = null)
    {
        $name = $this->resolveSafeConnectionName($name);

        $this->assertNoCustomExtensions();

        $this->configuration($name);

        if (isset($this->connections[$name])) {
            self::assertSafeConfiguration(
                $this->connections[$name]->getConfig()
            );
        }

        $connection = parent::reconnect($name);

        GuardedConnectionFactory::assertSafeExistingConnection(
            $connection
        );

        return $connection;
    }

    /**
     * Sta uitsluitend een veilige standaardverbinding toe.
     */
    public function setDefaultConnection($name)
    {
        $name = self::assertSafeConnectionName(
            enum_value($name)
        );

        $this->assertNoCustomExtensions();

        $this->configuration($name);

        parent::setDefaultConnection($name);
    }

    /**
     * Blokkeer aangepaste database-extensies.
     */
    public function extend($name, callable $resolver)
    {
        throw new RuntimeException(
            'Testbeveiliging: aangepaste database-extensies '
            .'zijn niet toegestaan.'
        );
    }

    /**
     * Blokkeer vervanging van de standaard reconnect-callback.
     */
    public function setReconnector(callable $reconnector)
    {
        throw new RuntimeException(
            'Testbeveiliging: aangepaste reconnect-callbacks '
            .'zijn niet toegestaan.'
        );
    }

    /**
     * Controleer de aangevraagde of standaardverbindingsnaam.
     */
    private function resolveSafeConnectionName(
        mixed $name
    ): string {
        $name = enum_value($name);

        if ($name === null) {
            $name = $this->getDefaultConnection();
        }

        return self::assertSafeConnectionName($name);
    }

    /**
     * Sta uitsluitend veilige technische verbindingsnamen toe.
     */
    private static function assertSafeConnectionName(
        mixed $name
    ): string {
        if (
            ! is_string($name)
            || preg_match(
                '/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/',
                $name
            ) !== 1
        ) {
            throw new RuntimeException(
                'Testbeveiliging: niet-toegestane '
                .'databaseverbindingsnaam.'
            );
        }

        return $name;
    }

    /**
     * Controleer dat een expliciete configuratienaam
     * overeenkomt met de aangevraagde verbindingsnaam.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertMatchingConfigurationName(
        array $configuration,
        string $name
    ): void {
        if (
            array_key_exists('name', $configuration)
            && $configuration['name'] !== $name
        ) {
            throw new RuntimeException(
                'Testbeveiliging: configuratienaam wijkt af '
                .'van de aangevraagde databaseverbinding.'
            );
        }
    }

    /**
     * Controleer de volledige databaseconfiguratie.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertSafeConfiguration(
        array $configuration
    ): void {
        TestDatabaseGuard::assertSafeConnectionConfiguration(
            $configuration,
            TestEnvironmentGuard::mariaDbTestsEnabled()
        );
    }

    /**
     * Controleer dat geen aangepaste extensies aanwezig zijn.
     */
    private function assertNoCustomExtensions(): void
    {
        if ($this->extensions !== []) {
            throw new RuntimeException(
                'Testbeveiliging: aangepaste database-extensies '
                .'aangetroffen.'
            );
        }
    }
}
