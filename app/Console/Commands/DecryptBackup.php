<?php

namespace App\Console\Commands;

use App\Support\BackupCrypto;
use Illuminate\Console\Command;
use Throwable;

/** Turns a downloaded {name}.sql.gz.enc back into {name}.sql.gz, ready to load: `gunzip < x.sql.gz | mysql db`. */
class DecryptBackup extends Command
{
    protected $signature = 'backups:decrypt {file : The .sql.gz.enc file} {--key= : BACKUP_KEY, if it isn\'t this server\'s}';

    protected $description = 'Decrypt a database backup so it can be restored';

    public function handle(): int
    {
        $from = (string) $this->argument('file');
        if (! is_file($from)) {
            $this->error("No file at {$from}.");

            return self::FAILURE;
        }
        if ($this->option('key')) {
            config(['backups.key' => $this->option('key')]);
        }
        try {
            $key = BackupCrypto::key() ?? throw new \RuntimeException('No BACKUP_KEY. Pass it with --key.');
            $to = preg_replace('/\.enc$/', '', $from) ?: $from.'.gz';
            BackupCrypto::decryptFile($from, $to, $key);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Decrypted to {$to}. Restore with: gunzip < {$to} | mysql <database>");

        return self::SUCCESS;
    }
}
