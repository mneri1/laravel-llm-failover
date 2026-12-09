<?php

declare(strict_types=1);

namespace Mneri\LlmFailover;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

final class LlmFailoverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/llm-failover.php', 'llm-failover');

        $this->app->singleton(Failover::class, function ($app) {
            $cfg = $app['config']['llm-failover'];

            return new Failover(
                ProviderFactory::makeAll($cfg['providers'] ?? [], array_intersect_key($cfg, array_flip(['max_tokens', 'temperature', 'timeout']))),
                (int) ($cfg['retries'] ?? 1),
                (int) ($cfg['retry_delay_ms'] ?? 1200),
                $app->make(Dispatcher::class),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/llm-failover.php' => config_path('llm-failover.php')], 'llm-failover-config');
        }
    }
}
