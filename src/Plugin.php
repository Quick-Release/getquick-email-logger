<?php

declare(strict_types=1);

namespace GetQuick\Email;

use GetQuick\Email\Admin\AdminManager;
use GetQuick\Email\Database\BounceRepository;
use GetQuick\Email\Database\LogRepository;
use GetQuick\Email\Database\Migration;
use GetQuick\Email\Database\Schema;
use GetQuick\Email\GraphQL\Schema as GraphQLSchema;
use GetQuick\Email\Integrations\DiscordService;
use GetQuick\Email\Mail\Capture;
use GetQuick\Email\Mail\Resender;
use GetQuick\Email\Mail\Suppression;

final class Plugin
{
    private static ?self $instance = null;

    private readonly LogRepository $repository;
    private readonly Migration $migration;
    private readonly Schema $schema;

    private function __construct()
    {
        $this->repository = new LogRepository();
        $this->migration = new Migration();
        $this->schema = new Schema($this->migration);
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
            self::$instance->registerHooks();
        }

        return self::$instance;
    }

    public function repository(): LogRepository
    {
        return $this->repository;
    }

    public function schema(): Schema
    {
        return $this->schema;
    }

    private function registerHooks(): void
    {
        if (! Config::bool('ENABLED', true)) {
            return;
        }

        $bounces = new BounceRepository();

        add_action('init', [$this, 'bootstrap'], 1);
        add_action('admin_init', [$this, 'migrateLegacyData']);
        add_action(Config::CRON_CLEANUP, [$this, 'runCleanup']);
        add_action(Config::ASYNC_ACTION, [$this, 'processAsyncEvent'], 10, 1);
        // Writes 1.x queued in Action Scheduler before the upgrade still land.
        add_action(Config::legacyName('ASYNC_ACTION', Config::LEGACY_ASYNC_ACTION), [$this, 'processAsyncEvent'], 10, 1);

        (new Capture($bounces))->registerHooks();
        (new Suppression($bounces))->registerHooks();
        (new Resender($this->repository))->registerHooks();
        (new DiscordService())->registerHooks();
        (new GraphQLSchema($this->repository))->registerHooks();
        (new AdminManager($this->repository))->registerHooks();
    }

    public function bootstrap(): void
    {
        $this->schema->maybeInstall();
        $this->scheduleCleanup();
    }

    /**
     * Picks up 1.x data that appeared after the upgrade (a rollback to 1.x and forward again).
     */
    public function migrateLegacyData(): void
    {
        if ($this->migration->pending()) {
            $this->schema->maybeInstall(true);
        }
    }

    public function scheduleCleanup(): void
    {
        if (wp_next_scheduled(Config::CRON_CLEANUP) !== false) {
            return;
        }

        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', Config::CRON_CLEANUP);
    }

    public function runCleanup(): void
    {
        $retentionDays = Config::int('RETENTION_DAYS', 90, 1, 3650);
        $batchSize = Config::int('CLEANUP_BATCH_SIZE', 1000, 1, 100000);
        $maxBatches = Config::int('CLEANUP_MAX_BATCHES', 3, 1, 1000);
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($retentionDays * DAY_IN_SECONDS));

        $deletedTotal = 0;
        for ($batch = 0; $batch < $maxBatches; $batch++) {
            $deleted = $this->repository->deleteBefore($cutoff, $batchSize);
            $deletedTotal += $deleted;

            if ($deleted < $batchSize) {
                break;
            }
        }

        Hooks::action('cleanup_completed', [$deletedTotal, $cutoff]);
    }

    public function processAsyncEvent(mixed $event): void
    {
        if (is_array($event)) {
            $this->repository->insert($event);
        }
    }

    /**
     * Activation: migrate 1.x data and create tables now rather than on the next request.
     */
    public static function activate(bool $networkWide = false): void
    {
        // Each site of a network migrates on its own next request; while 1.x is
        // active, migrating would move its tables from under it.
        if ((is_multisite() && $networkWide) || Lifecycle\LegacyGuard::legacyLoaded()) {
            return;
        }

        $plugin = self::getInstance();
        $plugin->schema()->maybeInstall(true);
        $plugin->scheduleCleanup();
    }

    /**
     * For tests only.
     */
    public static function reset(): void
    {
        self::$instance = null;
    }
}
