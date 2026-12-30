<?php

namespace App\Console\Commands;

use App\Jobs\BuildLandingJob;
use App\Models\Landing;
use App\Services\LandingBuilderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('landings:warm {--sync : Собрать синхронно вместо постановки в очередь}')]
#[Description('Прогревает скомпилированный кэш для всех лендингов')]
class WarmLandingsCommand extends Command
{
    public function handle(LandingBuilderService $builder): int
    {
        $processed = 0;

        Landing::query()->lazyById(50)->each(function (Landing $landing) use ($builder, &$processed): void {
            if ($this->option('sync')) {
                $builder->build($landing);
                $this->line("Собран: {$landing->slug}");
            } else {
                BuildLandingJob::dispatch($landing->id);
                $this->line("В очереди: {$landing->slug}");
            }

            $processed++;
        });

        if ($processed === 0) {
            $this->info('Нет лендингов для сборки.');

            return self::SUCCESS;
        }

        $this->info("Готово. Обработано лендингов: {$processed}");

        return self::SUCCESS;
    }
}
