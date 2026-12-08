<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Throwable;

/**
 * Leave a fresh clone ready to work, one step after the other: .env, application key,
 * PostgreSQL roles and databases, migrations and demo data.
 *
 * Composer runs it after every `composer install`. Each step is skipped when it is
 * already done, so running it again never loses data.
 */
#[Signature('archivum:install {--superuser=postgres : PostgreSQL superuser that creates the roles and databases}')]
final class InstallCommand extends Command
{
    /** Describe the command for the command list. */
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('install.description'));
    }

    /** Run every step that is still missing, answering 0 when the environment is ready. */
    public function handle(): int
    {
        if ($this->runsOutsideDevelopment()) {
            $this->components->info(__('install.skipped_outside_development'));

            return self::SUCCESS;
        }

        if (! file_exists($this->laravel->environmentFilePath())) {
            copy($this->laravel->basePath('.env.example'), $this->laravel->environmentFilePath());
            $this->components->info(__('install.environment_file_created'));

            return $this->runAgainWithTheNewEnvironmentFile();
        }

        if (! $this->laravel->environment('local')) {
            $this->components->info(__('install.skipped_environment', ['environment' => $this->laravel->environment()]));

            return self::SUCCESS;
        }

        $migrationFiles = array_filter(glob(database_path('migrations/*.php')) ?: [], is_file(...));

        if ($migrationFiles === []) {
            $this->components->error(__('install.migrations_missing'));

            return self::FAILURE;
        }

        $this->generateApplicationKey();

        try {
            if (! $this->databasesAreReachable()) {
                $password = $this->superuserPassword();

                if ($password === null) {
                    $this->components->warn(__('install.superuser_needed', ['user' => $this->superuser()]));

                    return self::FAILURE;
                }

                $superuser = $this->superuserConnection($password);
                $this->ensureRequiredPostgresVersion($superuser);
                $this->createRolesAndDatabases($superuser);
            } else {
                $this->ensureRequiredPostgresVersion(DB::connection('pgsql_admin'));
            }

            $this->migrateAndSeed();
        } catch (Throwable $exception) {
            $this->components->error(__('install.database_failed', ['message' => $this->databaseFailureMessage($exception)]));
            $this->line(__('install.database_hint'));

            return self::FAILURE;
        }

        $this->components->info(__('install.ready'));

        return self::SUCCESS;
    }

    /** Keep SQL, bindings and driver details out of the diagnostic of a failed query. */
    private function databaseFailureMessage(Throwable $exception): string
    {
        if (! $exception instanceof QueryException) {
            return $exception->getMessage();
        }

        $sqlstate = $exception->errorInfo[0] ?? null;

        return is_string($sqlstate) && preg_match('/\A[0-9A-Z]{5}\z/', $sqlstate) === 1
            ? __('install.query_failed_with_state', ['sqlstate' => $sqlstate])
            : __('install.query_failed');
    }

    /**
     * Continuous integration prepares its own environment, `composer install --no-dev` is a
     * production install, and the tests or a server set APP_ENV before .env exists.
     */
    private function runsOutsideDevelopment(): bool
    {
        $environment = getenv('APP_ENV');

        return in_array(getenv('CI'), ['true', '1'], true)
            || getenv('COMPOSER_DEV_MODE') === '0'
            || ($environment !== false && $environment !== 'local');
    }

    /** The running process booted without .env, so a new one reads it from the start. */
    private function runAgainWithTheNewEnvironmentFile(): int
    {
        $arguments = [PHP_BINARY, 'artisan', 'archivum:install', '--ansi', '--superuser='.$this->superuser()];

        $result = Process::forever()
            ->path($this->laravel->basePath())
            ->tty(SymfonyProcess::isTtySupported())
            ->run($arguments, function (string $type, string $output): void {
                $this->output->write($output);
            });

        return $result->exitCode() ?? self::FAILURE;
    }

    private function generateApplicationKey(): void
    {
        if (filled(config('app.key'))) {
            return;
        }

        $this->call('key:generate', ['--force' => true]);
    }

    /** Stop before creating roles or migrating when the server is older than the PostgreSQL of the project. */
    private function ensureRequiredPostgresVersion(Connection $connection): void
    {
        $required = (int) config('archivum.installer.postgres_major_version');
        $found = intdiv((int) $connection->scalar('show server_version_num'), 10000);

        if ($found < $required) {
            throw new RuntimeException(__('install.postgres_version', ['required' => $required, 'found' => $found]));
        }
    }

    /** The three roles log in with the passwords of .env and the testing database exists. */
    private function databasesAreReachable(): bool
    {
        try {
            DB::connection('pgsql')->getPdo();

            // An installation from before the maintenance role keeps working: its sweep just does nothing (#160).
            if ($this->connectionSetting('pgsql_maintenance', 'password') !== '') {
                DB::connection('pgsql_maintenance')->getPdo();
            }

            return DB::connection('pgsql_admin')->scalar(
                'select count(*) from pg_database where datname = ?',
                [$this->testingDatabase()],
            ) === 1;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Reuse existing roles without changing their credentials. Generate a password
     * only for a new role, so another checkout keeps its access to the same server.
     */
    private function createRolesAndDatabases(Connection $superuser): void
    {
        $owner = $this->connectionSetting('pgsql_admin', 'username');
        $application = $this->connectionSetting('pgsql', 'username');
        $maintenance = $this->connectionSetting('pgsql_maintenance', 'username');

        foreach ([
            'pgsql_admin' => 'DB_ADMIN_PASSWORD',
            'pgsql' => 'DB_PASSWORD',
            'pgsql_maintenance' => 'DB_MAINTENANCE_PASSWORD',
        ] as $connection => $variable) {
            if ($this->roleExists($superuser, $this->connectionSetting($connection, 'username'))
                && $this->connectionSetting($connection, 'password') === '') {
                throw new RuntimeException(__('install.existing_role_password', ['variable' => $variable]));
            }
        }

        $ownerPassword = $this->passwordInEnvironmentFile('pgsql_admin', 'DB_ADMIN_PASSWORD');
        $applicationPassword = $this->passwordInEnvironmentFile('pgsql', 'DB_PASSWORD');
        $maintenancePassword = $this->passwordInEnvironmentFile('pgsql_maintenance', 'DB_MAINTENANCE_PASSWORD');

        $superuser->statement("SET password_encryption = 'scram-sha-256'");

        $this->createRole($superuser, $owner, 'LOGIN', $ownerPassword);
        $this->createRole($superuser, $application, 'LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS', $applicationPassword);
        $this->createRole($superuser, $maintenance, 'LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE BYPASSRLS', $maintenancePassword);

        foreach ([$this->connectionSetting('pgsql', 'database'), $this->testingDatabase()] as $database) {
            $exists = $superuser->scalar('select count(*) from pg_database where datname = ?', [$database]) === 1;

            if (! $exists) {
                $superuser->statement(sprintf('CREATE DATABASE %s OWNER %s', $this->quoted($database), $this->quoted($owner)));
            }

            $superuser->statement(sprintf('REVOKE ALL ON DATABASE %s FROM PUBLIC', $this->quoted($database)));
            $superuser->statement(sprintf('GRANT CONNECT ON DATABASE %s TO %s', $this->quoted($database), $this->quoted($application)));
            $superuser->statement(sprintf('GRANT CONNECT ON DATABASE %s TO %s', $this->quoted($database), $this->quoted($maintenance)));
        }

        foreach (['archivum_superuser', 'pgsql', 'pgsql_admin', 'pgsql_maintenance'] as $connection) {
            DB::purge($connection);
        }

        $this->components->info(__('install.roles_ready', ['owner' => $owner, 'application' => $application, 'maintenance' => $maintenance]));
    }

    private function roleExists(Connection $superuser, string $role): bool
    {
        return $superuser->scalar('select count(*) from pg_roles where rolname = ?', [$role]) === 1;
    }

    private function createRole(Connection $superuser, string $role, string $attributes, string $password): void
    {
        if ($this->roleExists($superuser, $role)) {
            return;
        }

        $superuser->statement(sprintf(
            'CREATE ROLE %s %s PASSWORD %s',
            $this->quoted($role),
            $attributes,
            $superuser->getPdo()->quote($password),
        ));
    }

    /**
     * The password of the PostgreSQL superuser, from the DB_SUPERUSER_PASSWORD variable of
     * the terminal or asked for. It is never saved. Null when it cannot be asked.
     */
    private function superuserPassword(): ?string
    {
        $password = getenv('DB_SUPERUSER_PASSWORD');

        if ($password !== false) {
            return $password;
        }

        if (! $this->canAskQuestions()) {
            return null;
        }

        $this->components->info(__('install.superuser_reason', ['user' => $this->superuser()]));

        return (string) $this->secret(__('install.superuser_password_prompt', ['user' => $this->superuser()]), false);
    }

    /** A connection to the postgres database as the superuser. */
    private function superuserConnection(string $password): Connection
    {
        config(['database.connections.archivum_superuser' => [
            ...(array) config('database.connections.pgsql_admin'),
            'database' => 'postgres',
            'username' => $this->superuser(),
            'password' => $password,
        ]]);

        return DB::connection('archivum_superuser');
    }

    /**
     * Composer on Windows gives its scripts no keyboard, so a question there would get an
     * empty answer.
     */
    private function canAskQuestions(): bool
    {
        return $this->input->isInteractive() && (! function_exists('stream_isatty') || stream_isatty(STDIN));
    }

    private function superuser(): string
    {
        $superuser = $this->option('superuser');

        return is_string($superuser) && $superuser !== '' ? $superuser : 'postgres';
    }

    /** The password of a role in .env, generated and written there when it is empty. */
    private function passwordInEnvironmentFile(string $connection, string $variable): string
    {
        $password = $this->connectionSetting($connection, 'password');

        if ($password !== '') {
            return $password;
        }

        $password = Str::password(32, symbols: false);
        $path = $this->laravel->environmentFilePath();
        $contents = (string) file_get_contents($path);
        $line = "{$variable}={$password}";

        file_put_contents($path, preg_match("/^{$variable}=.*$/m", $contents) === 1
            ? (string) preg_replace("/^{$variable}=.*$/m", $line, $contents)
            : rtrim($contents).PHP_EOL.$line.PHP_EOL);

        config(["database.connections.{$connection}.password" => $password]);

        return $password;
    }

    /** Retry pending migrations and seed an empty installation, rolling back a failed seed. */
    private function migrateAndSeed(): void
    {
        if ($this->call('migrate', ['--database' => 'pgsql_admin', '--force' => true]) !== self::SUCCESS) {
            throw new RuntimeException(__('install.migration_failed'));
        }

        DB::connection('pgsql')->transaction(function (): void {
            if (DB::table('users')->exists()) {
                return;
            }

            if ($this->call('db:seed', ['--force' => true]) !== self::SUCCESS) {
                throw new RuntimeException(__('install.seeding_failed'));
            }
        });
    }

    /** The database the tests use, as phpunit.xml sets it. */
    private function testingDatabase(): string
    {
        $phpunit = simplexml_load_file($this->laravel->basePath('phpunit.xml'));
        $database = $phpunit === false ? [] : $phpunit->xpath('//env[@name="DB_DATABASE"]/@value');

        return is_array($database) && isset($database[0]) ? (string) $database[0] : 'archivum_hexagonal_testing';
    }

    private function connectionSetting(string $connection, string $setting): string
    {
        $value = config("database.connections.{$connection}.{$setting}");

        return is_string($value) ? $value : '';
    }

    /** An identifier quoted for PostgreSQL, such as a role or a database name. */
    private function quoted(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
