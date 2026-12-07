<?php

namespace App\Console\Commands;

use App\Support\BackupCrypto;
use Illuminate\Console\Command;

class BackupKey extends Command
{
    protected $signature = 'backups:key';

    protected $description = 'Make a new BACKUP_KEY for encrypting database backups';

    public function handle(): int
    {
        $this->line('BACKUP_KEY='.BackupCrypto::newKey());
        $this->warn('Put this in the server’s environment and keep a copy offline (e.g. a password manager). Without it, no backup can be restored.');

        return self::SUCCESS;
    }
}
