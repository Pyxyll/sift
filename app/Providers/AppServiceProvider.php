<?php

namespace App\Providers;

use App\Triage\Llm\AnthropicLlmClient;
use App\Triage\Llm\LlmClient;
use App\Triage\Prompts\Prompts;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LlmClient::class, fn () => new AnthropicLlmClient(config('services.anthropic.key')));
        $this->app->singleton(Prompts::class);
    }

    public function boot(): void
    {
        //
    }
}
