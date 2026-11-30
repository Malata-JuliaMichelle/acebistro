<?php

declare(strict_types=1);

namespace Gfh\Core\Console;

use Gfh\Core\Database\Database;
use Gfh\Core\Database\SeedRunner;
use Gfh\Core\Repository\OrganizationRepository;
use Gfh\Core\Scms\ScmsDatabase;
use Gfh\Core\Scms\ScmsDemoSeeder;

/**
 * php bin/seed.php scms-demo [--force]   seeds Ace Bistro SCMS demo data (uses SCMS_DEMO_PASSWORD or "password123"; refuses production unless --force + custom SCMS_DEMO_PASSWORD)
 * php bin/seed.php --org=<slug>          loads orgs/<slug>/database/seeds/
 * php bin/seed.php --demo [--org=<slug>] loads database/seeds/demo/ into the "demo" organization (or the one named)
 */
final class SeedCommand extends Command
{
    public function run(array $argv): int
    {
        // Support explicit positional subcommand: php bin/seed.php scms-demo [--force]
        if (($argv[1] ?? null) === 'scms-demo') {
            $subArgv = array_values([$argv[0], ...array_slice($argv, 2)]);

            return $this->runScmsDemo($subArgv);
        }

        try {
            $options = Arguments::parse($argv, ['org', 'demo', 'scms-demo', 'force', 'help']);
        } catch (\InvalidArgumentException $exception) {
            $this->err($exception->getMessage());
            $this->usage();

            return 2;
        }

        if (isset($options['scms-demo'])) {
            return $this->executeScmsDemo(isset($options['force']), isset($options['help']));
        }

        if (isset($options['help']) || (!isset($options['org']) && !isset($options['demo'])) || (isset($options['org']) && !is_string($options['org']))) {
            $this->usage();

            return isset($options['help']) ? 0 : 2;
        }

        $slug = isset($options['org']) ? (string) $options['org'] : 'demo';

        if (preg_match('/^[a-z][a-z0-9-]{1,30}[a-z0-9]$/', $slug) !== 1) {
            $this->err('The organization slug is not valid.');

            return 2;
        }

        $directory = isset($options['demo'])
            ? $this->app->path('database/seeds/demo')
            : $this->app->path('orgs/' . $slug . '/database/seeds');

        try {
            $database = new Database($this->app->config());
            $core = $database->coreMigrator();
            $organization = (new OrganizationRepository($core))->findBySlug($slug);

            if ($organization === null) {
                $this->err(sprintf('No organization with the slug "%s" is registered.', $slug));

                return 1;
            }

            $this->out(sprintf('Seeding %s from %s', $slug, str_replace($this->app->path() . '/', '', $directory)));
            $count = (new SeedRunner())->run(
                $directory,
                $database->organizationMigrator($organization),
                $core,
                $this->app,
                fn (string $file) => $this->out('  ' . $file),
            );
        } catch (\Throwable $exception) {
            $this->err('Seeding stopped: ' . $exception->getMessage());

            return 1;
        }

        $this->out($count === 0 ? '  no seed files found' : sprintf('  %d seed file(s) run', $count));

        return 0;
    }

    /** @param list<string> $argv */
    private function runScmsDemo(array $argv): int
    {
        try {
            $options = Arguments::parse($argv, ['force', 'help']);
        } catch (\InvalidArgumentException $exception) {
            $this->err($exception->getMessage());
            $this->usage();

            return 2;
        }

        return $this->executeScmsDemo(isset($options['force']), isset($options['help']));
    }

    private function executeScmsDemo(bool $force, bool $help): int
    {
        if ($help) {
            $this->usage();

            return 0;
        }

        if ($this->app->config()->isProduction()) {
            if (!$force) {
                $this->err('Refusing to run scms-demo seed in production without --force.');

                return 1;
            }

            $configuredPassword = $this->app->config()->get('SCMS_DEMO_PASSWORD');
            if ($configuredPassword === null || $configuredPassword === '' || $configuredPassword === ScmsDemoSeeder::DEFAULT_DEMO_PASSWORD) {
                $this->err('Refusing to run scms-demo seed in production with the default "password123" password. Set SCMS_DEMO_PASSWORD to something else.');

                return 1;
            }
        }

        try {
            $scmsDb = new ScmsDatabase($this->app);
            (new ScmsDemoSeeder($this->app))->seed($scmsDb->migratorPdo());
        } catch (\Throwable $exception) {
            $this->err('SCMS demo seed failed: ' . $exception->getMessage());

            return 1;
        }

        $this->out('Demo users seeded with the shared demo password. Do not use in production.');

        return 0;
    }

    private function usage(): void
    {
        $this->out('Usage:');
        $this->out('  php bin/seed.php scms-demo [--force]   seed Ace Bistro SCMS demo data (refuses production unless --force)');
        $this->out('  php bin/seed.php --org=<slug>          run orgs/<slug>/database/seeds/ against that organization');
        $this->out('  php bin/seed.php --demo [--org=<slug>] run database/seeds/demo/ against the "demo" organization (or --org)');
    }
}
