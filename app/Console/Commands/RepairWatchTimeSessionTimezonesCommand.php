<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WatchTimeSessionTimezoneRepairService;
use Illuminate\Console\Command;

class RepairWatchTimeSessionTimezonesCommand extends Command
{
    protected $signature = 'watch-time:repair-admin-timezones
                            {--dry-run : Mostra quante righe verrebbero corrette senza scrivere}
                            {--force : Riesegue anche se la correzione risulta già applicata}';

    protected $description = 'Converte in UTC gli orari italiani salvati da creazione, modifica o import delle sessioni';

    public function handle(WatchTimeSessionTimezoneRepairService $repair): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $repair->repair($dryRun, (bool) $this->option('force'));

        if ($result['already_done']) {
            $this->warn('La correzione risulta già applicata. Usa --force per rieseguirla.');

            return self::SUCCESS;
        }

        $this->info(($dryRun ? 'Anteprima: ' : 'Corrette ').$result['sessions'].' sessioni, '
            .$result['enrollments'].' date di iscrizione al corso, '
            .$result['users'].' date di iscrizione in piattaforma.');

        return self::SUCCESS;
    }
}
