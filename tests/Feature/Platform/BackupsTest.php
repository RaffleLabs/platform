<?php

namespace Tests\Feature\Platform;

use App\Support\BackupCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class BackupsTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_every_operator_database_is_backed_up_encrypted_and_can_be_restored(): void
    {
        if (config('platform.operator_database.driver') !== 'sqlite') {
            $this->markTestSkipped('Checks the SQLite files; MySQL databases are covered by the rest of the suite.');
        }
        Storage::fake('local_backups');
        config(['backups.disk' => 'local_backups', 'backups.key' => BackupCrypto::newKey()]);
        $operator = $this->makeOperator();

        $this->artisan('backups:run', ['--only' => $operator->slug])->assertSuccessful();

        $files = Storage::disk('local_backups')->allFiles();
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('operator-'.$operator->slug.'.sql.gz.enc', $files[0]);

        $sealed = tempnam(sys_get_temp_dir(), 'bk').'.sql.gz.enc';
        file_put_contents($sealed, Storage::disk('local_backups')->get($files[0]));
        $this->assertStringStartsWith("RLBK1\n", (string) file_get_contents($sealed));
        $this->assertStringNotContainsString('SQLite format', (string) file_get_contents($sealed));

        $this->artisan('backups:decrypt', ['file' => $sealed])->assertSuccessful();
        $restored = gzdecode((string) file_get_contents(substr($sealed, 0, -4)));
        $this->assertStringStartsWith('SQLite format 3', (string) $restored);
    }

    public function test_a_changed_file_or_wrong_key_fails_to_decrypt(): void
    {
        $key = base64_decode(substr(BackupCrypto::newKey(), 7));
        $plain = tempnam(sys_get_temp_dir(), 'p');
        file_put_contents($plain, str_repeat('ticket ', 400000)); // > 1 MB: more than one chunk
        BackupCrypto::encryptFile($plain, $plain.'.enc', $key);
        BackupCrypto::decryptFile($plain.'.enc', $plain.'.out', $key);
        $this->assertFileEquals($plain, $plain.'.out');

        $other = base64_decode(substr(BackupCrypto::newKey(), 7));
        $this->expectExceptionMessage('could not be decrypted');
        BackupCrypto::decryptFile($plain.'.enc', $plain.'.bad', $other);
    }

    public function test_it_refuses_to_run_without_a_key(): void
    {
        config(['backups.key' => null]);
        $this->artisan('backups:run')->assertFailed();
    }

    public function test_old_backups_are_removed(): void
    {
        Storage::fake('local_backups');
        config(['backups.disk' => 'local_backups', 'backups.key' => BackupCrypto::newKey(), 'backups.keep_days' => 14]);
        Storage::disk('local_backups')->put('2020-01-01/central.sql.gz.enc', 'x');
        $operator = $this->makeOperator();
        $this->artisan('backups:run', ['--only' => $operator->slug])->assertSuccessful();
        $this->assertFalse(Storage::disk('local_backups')->exists('2020-01-01/central.sql.gz.enc'));
    }
}
