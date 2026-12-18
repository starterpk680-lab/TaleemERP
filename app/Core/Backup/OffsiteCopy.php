<?php

namespace App\Core\Backup;

use App\Core\Settings\PlatformSettings;
use App\Notifications\BackupCopy;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Off-server copy of the nightly backup: the .sql.gz is put in a password-protected
 * zip (AES-256) and emailed to an address of the super admin's choice, so a copy
 * survives even if the hosting account is lost. Open it with 7-Zip or WinRAR.
 *
 * The zip password is stored encrypted with APP_KEY (never in plain text) and is
 * never written to logs, the audit log or the email itself.
 */
class OffsiteCopy
{
    public const MIN_PASSWORD = 10;

    private const EMAIL = 'backup.offsite_email';

    private const PASSWORD = 'backup.offsite_password';

    private const LAST = 'backup.offsite_last';

    public function __construct(private PlatformSettings $settings, private BackupService $backups) {}

    public function email(): ?string
    {
        return $this->settings->get(self::EMAIL) ?: null;
    }

    public function password(): ?string
    {
        $stored = $this->settings->get(self::PASSWORD);
        if (! is_string($stored) || $stored === '') {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null; // APP_KEY changed: ask for a new password
        }
    }

    public function configured(): bool
    {
        return $this->email() !== null && $this->password() !== null;
    }

    /** Saves the address; a null password keeps the current one. */
    public function configure(string $email, ?string $password): void
    {
        $this->settings->set(self::EMAIL, $email);
        if ($password !== null) {
            $this->settings->set(self::PASSWORD, Crypt::encryptString($password));
        }
    }

    public function disable(): void
    {
        $this->settings->set(self::EMAIL, null);
        $this->settings->set(self::PASSWORD, null);
    }

    /** @return array{at: string, ok: bool, file: string|null, bytes: int|null, message: string}|null */
    public function last(): ?array
    {
        $last = $this->settings->get(self::LAST);

        return is_array($last) ? $last : null;
    }

    public function maxBytes(): int
    {
        return max(1024, (int) round((float) config('taleem.backup_email_max_mb', 15) * 1048576));
    }

    /**
     * Emails this backup as an encrypted zip. Never throws: the result is recorded
     * and shown on System status.
     *
     * @return array{at: string, ok: bool, file: string|null, bytes: int|null, message: string}
     */
    public function send(string $file): array
    {
        $zip = null;
        try {
            $email = $this->email();
            $password = $this->password();
            if ($email === null || $password === null) {
                throw new RuntimeException('Off-server copy is not set up.');
            }
            $source = $this->backups->path($file);
            $zip = $this->zip($source, $password);
            $bytes = (int) filesize($zip);

            if ($bytes > $this->maxBytes()) {
                // Too big for email: say so in an email (no attachment) and on System status.
                Notification::route('mail', $email)->notifyNow(new BackupCopy($file, $bytes, null));
                $result = $this->record(false, $file, $bytes, sprintf('Backup is %s MB, over the %s MB email limit. Download it from System status instead.', number_format($bytes / 1048576, 1), (float) config('taleem.backup_email_max_mb', 15)));
            } else {
                Notification::route('mail', $email)->notifyNow(new BackupCopy($file, $bytes, $zip));
                $result = $this->record(true, $file, $bytes, 'Sent to '.$email.'.');
            }
        } catch (Throwable $e) {
            Log::warning('Off-server backup copy failed: '.$e->getMessage());
            $result = $this->record(false, $file, null, 'Not sent: '.$e->getMessage());
        } finally {
            if ($zip !== null && is_file($zip)) {
                @unlink($zip);
            }
        }

        return $result;
    }

    /** Builds storage/app/backups/tmp/<name>.zip, AES-256 encrypted. */
    private function zip(string $source, string $password): string
    {
        if (! class_exists(ZipArchive::class) || ! defined(ZipArchive::class.'::EM_AES_256')) {
            throw new RuntimeException('The PHP "zip" extension with AES support is missing. Turn on "zip" in hPanel → PHP configuration.');
        }
        $dir = $this->backups->directory().'/tmp';
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $inner = basename($source);
        $path = $dir.'/'.preg_replace('/\.sql\.gz$/', '', $inner).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the zip file.');
        }
        $zip->addFile($source, $inner);
        // The .gz is already compressed: store it, only encrypt.
        $zip->setCompressionName($inner, ZipArchive::CM_STORE);
        if (! $zip->setEncryptionName($inner, ZipArchive::EM_AES_256, $password)) {
            $zip->close();
            throw new RuntimeException('Cannot encrypt the zip file.');
        }
        if (! $zip->close()) {
            throw new RuntimeException('Cannot write the zip file.');
        }

        return $path;
    }

    /** @return array{at: string, ok: bool, file: string|null, bytes: int|null, message: string} */
    private function record(bool $ok, ?string $file, ?int $bytes, string $message): array
    {
        $result = ['at' => now()->toIso8601String(), 'ok' => $ok, 'file' => $file, 'bytes' => $bytes, 'message' => $message];
        $this->settings->set(self::LAST, $result);

        return $result;
    }
}
